# MyCms

CMS per un sito personale di contenuti: applicazione React (sito pubblico + pannello di amministrazione), backend PHP solo API e database MySQL.

> **Stato:** MVP completo e in produzione: backend, media, sito pubblico, pannello di amministrazione (`/admin`), grafica definitiva, pacchetto di deploy con prova d'installazione automatica. Le specifiche tecniche (requisiti, modello dati, API, URL) sono in [docs/01-specifiche.md](docs/01-specifiche.md).

## Funzionalità dell'MVP

- Articoli organizzati in categorie ad albero, con tag
- Menu di navigazione ad albero con voci di tipo diverso
- Album fotografici con lightbox e media library
- Blocchi laterali configurabili
- Area riservata agli utenti registrati
- Pagina contatti con form anti-spam e link ai profili pubblici
- Ricerca full-text
- Redirect 301 e SEO di base (meta tag lato server, sitemap, canonical)
- Pannello di amministrazione per tutto quanto sopra

## Stack

| Livello | Tecnologia |
|---|---|
| Frontend | React 19, TypeScript, Vite, React Router, TanStack Query, TipTap |
| Backend | PHP 8.4, Slim 4, PHP-DI, PDO, Phinx, HTMLPurifier, Monolog |
| Database | MySQL 8.0 (InnoDB, `utf8mb4`) |
| Test | PHPUnit, Vitest + Testing Library, Playwright |
| Qualità | PHPStan (livello 8), PHP-CS-Fixer, ESLint, Prettier |
| CI | GitHub Actions |

## Struttura del repository

```
api/        backend PHP (Slim), migrazioni, CLI bin/mycms
web/        applicazione React (site/, admin/, shared/)
e2e/        test end-to-end Playwright
docker/     ambiente di sviluppo
docs/       specifiche e documentazione
tools/      pacchetto (package/), deploy via SFTP (deploy/), prova d'installazione (staging/)
```

## Sviluppo locale

Requisiti: Docker e Docker Compose.

```bash
cp .env.example .env      # i valori di esempio funzionano già in locale
docker compose run --rm --no-deps -w /var/www/html/api php composer install
docker compose up
```

| Servizio | URL | Note |
|---|---|---|
| Sito (dev server Vite) | http://localhost:5173 | Hot reload; inoltra `/api` a PHP aggiungendo `X-Forwarded-*` come il proxy di produzione |
| PHP + Apache | http://localhost:8080 | Serve le API e la build in `api/public/` (come in produzione) |
| PHP + Apache in sottocartella | http://localhost:8081/sottocartella/cms/ | La stessa app installata sotto un prefisso, come sull'hosting |
| Mailpit | http://localhost:8025 | Email inviate dall'applicazione |
| MySQL | localhost:3306 | Database `mycms` e `mycms_test` (per i test di integrazione) |

PHP e Composer non servono sulla macchina: si usano dal container.

```bash
# Backend
docker compose exec -w /var/www/html/api php composer lint      # PHP-CS-Fixer (PER-CS)
docker compose exec -w /var/www/html/api php composer analyse   # PHPStan livello 8
docker compose exec -w /var/www/html/api php composer test      # PHPUnit

# Frontend
docker compose exec node npm run lint        # ESLint + Prettier
docker compose exec node npm run typecheck   # tsc strict
docker compose exec node npm test            # Vitest
docker compose exec node npm run build       # build in api/public/ (index.html + assets/)

# E2E sulla build servita da Apache (dopo npm run build)
docker run --rm --network mycms_default \
  -e E2E_BASE_URL=http://php -e E2E_SUBDIR_URL=http://php:8081/sottocartella/cms \
  -v "$PWD/e2e:/src:ro" mcr.microsoft.com/playwright:v1.65.0-noble \
  sh -c "cp -r /src /e2e && cd /e2e && npm ci && npx playwright test"
```

Il primo amministratore in locale:

```bash
docker compose exec -w /var/www/html/api php php bin/mycms migrate
docker compose exec -w /var/www/html/api php php bin/mycms admin:create
```

In produzione, senza SSH, si usa il setup web: si imposta `SETUP_TOKEN` nel `.env` e si chiama `POST /api/setup`, che applica le migrazioni su un DB vuoto e crea il primo admin (la pagina `/setup` arriva con il pannello di amministrazione).

I dati di esempio (categorie, articoli, tag, menu, blocchi, impostazioni, redirect, 3 album con 20 foto generate, un file audio di prova per il player) si generano con:

```bash
docker compose exec -u www-data -w /var/www/html/api php php bin/mycms seed:demo           # su un DB senza contenuti
docker compose exec -u www-data -w /var/www/html/api php php bin/mycms seed:demo --fresh   # elimina e ricrea i contenuti (non gli utenti)
```

Il seed va lanciato come `www-data` (l'utente di Apache), altrimenti le cartelle create in `media/` diventano di root e gli upload dal pannello falliscono. Il pannello è su http://localhost:8080/admin. Il seed crea anche l'utente registrato `socio` (password `Password-socio-di-prova`, solo per lo sviluppo) per provare l'area riservata. Il form dei contatti richiede `APP_KEY` nel `.env`: generala con `bin/mycms key:generate`. Le email inviate in sviluppo si leggono in Mailpit.

Il contatore visite mostra i paesi solo se è presente il database DB-IP Lite (non è nel repository): `bash tools/geoip/download.sh` lo scarica in `api/resources/geoip/`. La CI lo include nel pacchetto di rilascio.

I tipi TypeScript delle API si rigenerano da `api/openapi.yaml` con `docker compose exec node npm run api:types`.

## Verifica dell'hosting

Prima del primo deploy si esegue lo script di verifica dei vincoli di produzione: vedi [docs/02-verifica-hosting.md](docs/02-verifica-hosting.md).

## Deploy

La CI, a ogni tag `v*`, produce un pacchetto `mycms-<versione>.zip` pronto per l'upload via SFTP/FTPS su un hosting condiviso Apache + PHP, dopo averlo installato da zero in un hosting simulato. Documentazione:

- [docs/01-specifiche.md](docs/01-specifiche.md): specifiche tecniche (vincoli dell'hosting, architettura, modello dati, requisiti, API, URL, sicurezza, prestazioni, SEO);
- [docs/03-installazione.md](docs/03-installazione.md): installazione, aggiornamento, smoke test (inclusa nello zip come `INSTALLAZIONE.md`);
- [docs/04-operativita.md](docs/04-operativita.md): backup, log, manutenzione, cache, controlli periodici;
- [docs/05-checklist-sicurezza.md](docs/05-checklist-sicurezza.md): requisiti di sicurezza e come sono verificati.

```bash
# In locale: pacchetto, prova d'installazione da zero (Docker), deploy con lftp
docker compose exec -w /var/www/html php bash tools/package/build.sh 1.0.0   # dopo npm run build in web/
tools/staging/prova-installazione.sh build/mycms-1.0.0.zip
DEPLOY_URL=sftp://utente@host DEPLOY_PATH=/htdocs/cartella/cms tools/deploy/deploy.sh build/mycms-1.0.0.zip
```

## Sicurezza

Il repository è pubblico: non contiene credenziali né dati reali. Per segnalare una vulnerabilità vedi [SECURITY.md](SECURITY.md).

## Contribuire

Vedi [CONTRIBUTING.md](CONTRIBUTING.md).

## Licenza

Distribuito con licenza [MIT](LICENSE).
