# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Regole di lavoro

- **Mai fare commit, push, tag o altre operazioni che scrivono la storia git.** Prepara le modifiche, poi chiedi all'utente: è lui a decidere quando e cosa committare.
- Lingua del progetto: italiano (documentazione, testi dell'interfaccia, messaggi di commit).

## Stato del progetto

**F0 (fondamenta) completata**: ambiente Docker, CI, linter, `GET /api/health` e una pagina React provvisoria. La prossima fase è F1. La fonte di verità è [docs/01-piano-sviluppo.md](docs/01-piano-sviluppo.md) (modello dati §5, requisiti P*/A*/M*/S* §6, API §7, URL §8, requisiti non funzionali §9). Le fasi vanno eseguite in ordine F0 → F1 → F2 → F3 → (F4 ∥ F5) → F6 (§13). Se un'implementazione cambia il comportamento specificato, va aggiornato anche il documento.

## Comandi

PHP e Composer **non** sono installati sulla macchina di sviluppo: si eseguono nel container `php` (Node invece nel container `node`).

```bash
cp .env.example .env && docker compose up          # php:8.4-apache :8080, mysql:8.0 :3306, Vite :5173, mailpit :8025
docker compose run --rm --no-deps -w /var/www/html/api php composer install
docker compose exec php api/bin/mycms seed:demo     # dati di esempio (da F2)
api/bin/mycms migrate | admin:create | backup:db    # CLI backend (da F1)

# api/  (prefisso: docker compose exec -w /var/www/html/api php ...)
composer lint | composer analyse | composer test    # PHP-CS-Fixer (PER-CS), PHPStan liv. 8, PHPUnit
vendor/bin/phpunit --filter NomeTest                 # singolo test

# web/  (prefisso: docker compose exec node ...)
npm run lint | npm run typecheck | npm test          # ESLint/Prettier, tsc strict, Vitest
npx vitest run percorso/del/file.test.tsx            # singolo test
npm run build                                        # scrive index.html + assets/ in api/public/
```

- In sviluppo si naviga su Vite (`:5173`), che inoltra `/api` a PHP con gli header `X-Forwarded-*`; perciò in `.env` `TRUSTED_PROXIES` include la rete Docker `172.16.0.0/12`.
- `.env` sta nella cartella **sopra** la root dell'app: la radice del repo in sviluppo, `mycms/` in produzione. `api/public/index.php` cerca la root dell'app tra i layout di §12.
- Gli E2E girano sulla build servita da Apache (`:8080`) con l'immagine `mcr.microsoft.com/playwright` (vedi README).
- Fino a F4 il path non-API viene servito da `SpaFallbackAction` (`index.html` così com'è); in F4 lo sostituisce lo ShellRenderer.

I test di integrazione PHP girano su un MySQL reale ricreato dalle migrazioni, non su SQLite né su mock del DB.

## Architettura

- **Monorepo:** `api/` (PHP 8.4, Slim 4, PHP-DI, PDO senza ORM, Phinx), `web/` (React 19 + TS strict + Vite; `site/`, `admin/`, `shared/`), `e2e/` (Playwright), `docker/`.
- **Un solo front controller** `api/public/index.php` serve sia le API JSON (`/api/*`) sia la shell HTML della SPA. Per ogni path non-API lo `ShellRenderer` (`api/src/Seo/`) controlla i redirect, risolve il path e restituisce `index.html` con title/meta/canonical/OG, contenuto in `<noscript>` e stato iniziale in `<script id="__INITIAL__">`, oppure la shell con status 404/401. Il SEO dipende da questo: non spostare la logica di risoluzione solo lato client.
- **Backend a livelli:** `Domain/` → `Application/` (casi d'uso) → `Http/` (controller, middleware) e `Infrastructure/` (repository PDO, storage media, sanitizer, mailer, session handler).
- **Risoluzione degli URL:** `GET /api/resolve?path=` restituisce `{ type, data }` o `{ redirect }`. Categorie e voci di menu memorizzano un `path` materializzato (va ricalcolato sui discendenti quando si sposta un nodo). Ogni contenuto ha un solo URL canonico, quello della voce di menu più specifica; le altre forme fanno 301 (§8). Massimo 4 query per risolvere un path.
- **Contratto API:** `api/openapi.yaml` (OpenAPI 3.1) è la fonte dei tipi TypeScript generati in `web/src/shared/`. I test di integrazione verificano che le risposte rispettino lo schema. Errori in `application/problem+json`, paginazione `{ data, meta: { page, per_page, total } }`.
- **Admin:** stessa API sotto `/api/admin/*`, header `X-CSRF-Token` su ogni metodo non-GET. La SPA admin è un chunk lazy sotto `/admin`.

## Vincoli dell'hosting di produzione (§3), che condizionano il codice

- **Installazione in sottocartella** (§8): mai URL assoluti scritti a mano come `/api/...` o `/assets/...`. Backend: `MyCms\Http\BasePath` (ricavato da `SCRIPT_NAME`, impostato con `$app->setBasePath()`); i path nel DB sono senza prefisso. Frontend: `withBase()` da `web/src/shared/basePath.ts` (legge `<meta name="mycms-base">`). In locale la porta 8081 serve l'app sotto `/sottocartella/cms` e gli E2E girano su entrambe le porte, con path relativi (`api/health`, non `/api/health`).
- Layout alternativo (§12): tutto nella cartella di installazione, `app/`, `storage/` e `.env` protetti da `.htaccess`. `mod_headers` assente: gli header HTTP si impostano da PHP.

- Hosting condiviso Apache + PHP-FPM/CGI, **senza** Node, Composer, SSH, cron, Imagick, APCu o Redis. Si fa il deploy di uno zip costruito dalla CI e caricato via SFTP.
- HTTPS terminato da un reverse proxy: PHP vede `REMOTE_ADDR=127.0.0.x`. IP reale e schema vanno ricavati da `X-Forwarded-*` **solo** tramite il middleware Trusted Proxy (`TRUSTED_PROXIES`). Servono per rate limit, log, URL assoluti e cookie `Secure`.
- Limiti di 256M di memoria e 120 s, e limiti di CPU: niente lavori lunghi in una richiesta. Le immagini arrivano già ridimensionate dal client (≤ 2560 px), una per richiesta; le varianti sono generate con GD una alla volta.
- Niente cron: la manutenzione (pulizia di sessioni, token, cache, messaggi scaduti) gira al massimo una volta l'ora in coda a una richiesta. Le migrazioni si applicano anche via `POST /api/admin/system/migrate`.
- Sessioni su DB (tabella `sessions`), non su file. Cache applicativa su file in `storage/cache`.
- DB in UTC, visualizzazione in `Europe/Rome`.
- Le migrazioni devono essere **solo additive** all'interno della stessa major: il rollback consiste nel ricaricare lo zip precedente.

## Sicurezza (vincoli trasversali, §9.1)

- Ogni campo `*_html` passa da HTMLPurifier al salvataggio. Gli iframe sono ammessi solo da `content.iframe_hosts`, le immagini esterne solo da `content.image_hosts`, e la CSP usa le stesse allowlist.
- PDO con `ATTR_EMULATE_PREPARES=false` e solo query parametrizzate.
- Il repository è pubblico: niente dati reali, i dati di sviluppo vengono solo dal seed.
