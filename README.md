# MyCms

CMS per un sito personale di contenuti: applicazione React (sito pubblico + pannello di amministrazione), backend PHP solo API e database MySQL.

> **Stato:** in progettazione. Le specifiche e il piano di sviluppo dell'MVP sono in [docs/01-piano-sviluppo.md](docs/01-piano-sviluppo.md).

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
```

## Sviluppo locale

Requisiti: Docker e Docker Compose.

```bash
cp .env.example .env      # completare i valori
docker compose up
```

L'ambiente comprende PHP 8.4 + Apache, MySQL 8.0, il dev server Vite (Node 22) e Mailpit per le email. I dati di esempio si generano con:

```bash
docker compose exec php api/bin/mycms seed:demo
```

> I comandi qui sopra diventeranno operativi con la fase F0 del piano di sviluppo.

## Deploy

La CI, a ogni tag `v*`, produce un pacchetto `mycms-<versione>.zip` pronto per l'upload via SFTP/FTPS su un hosting condiviso Apache + PHP. Dettagli in [docs/01-piano-sviluppo.md §12](docs/01-piano-sviluppo.md).

## Sicurezza

Il repository è pubblico: non contiene credenziali né dati reali. Per segnalare una vulnerabilità vedi [SECURITY.md](SECURITY.md).

## Contribuire

Vedi [CONTRIBUTING.md](CONTRIBUTING.md).

## Licenza

Distribuito con licenza [MIT](LICENSE).
