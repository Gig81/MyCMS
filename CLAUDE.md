# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Regole di lavoro

- **Mai fare commit, push, tag o altre operazioni che scrivono la storia git.** Prepara le modifiche, poi chiedi all'utente: è lui a decidere quando e cosa committare.
- Lingua del progetto: italiano (documentazione, testi dell'interfaccia, messaggi di commit).

## Stato del progetto

**F0–F6 completate** (MVP): ambiente Docker, CI, linter, pagina React provvisoria; nucleo backend (schema v1, sessioni su DB, CSRF, login con rate limit, reset password, setup del primo admin, gestione utenti, migrazioni via CLI e API); contenuti (categorie, articoli, tag, menu, blocchi, impostazioni, redirect, registro dei 404, `/api/resolve`, ricerca, sanitizer, audit log, seed); media library e album; sito pubblico React (P1–P18), shell server-side, contatti, sitemap e robots; pannello di amministrazione (A1–A17) e pagina di setup; grafica definitiva (token in `shared/global.css`, font Inter self-hosted), cache HTTP (`HttpCacheMiddleware`: ETag/304), pacchetto di deploy, smoke test, prova d'installazione da zero, documentazione di installazione (docs/03), operatività (docs/04) e checklist di sicurezza (docs/05). La fonte di verità è [docs/01-piano-sviluppo.md](docs/01-piano-sviluppo.md) (modello dati §5, requisiti P*/A*/M*/S* §6, API §7, URL §8, requisiti non funzionali §9). Le fasi vanno eseguite in ordine F0 → F1 → F2 → F3 → (F4 ∥ F5) → F6 (§13). Se un'implementazione cambia il comportamento specificato, va aggiornato anche il documento.

## Comandi

PHP e Composer **non** sono installati sulla macchina di sviluppo: si eseguono nel container `php` (Node invece nel container `node`).

```bash
cp .env.example .env && docker compose up          # php:8.4-apache :8080, mysql:8.0 :3306, Vite :5173, mailpit :8025
docker compose run --rm --no-deps -w /var/www/html/api php composer install
docker compose exec -u www-data -w /var/www/html/api php php bin/mycms seed:demo [--fresh]   # dati di esempio; come www-data, sennò media/ diventa di root
# CLI backend (prefisso: docker compose exec -w /var/www/html/api php ...)
php bin/mycms migrate [--status] | admin:create | key:generate | backup:db | maintenance:run

# api/  (prefisso: docker compose exec -w /var/www/html/api php ...)
composer lint | composer analyse | composer test    # PHP-CS-Fixer (PER-CS), PHPStan liv. 8, PHPUnit
vendor/bin/phpunit --filter NomeTest                 # singolo test

# web/  (prefisso: docker compose exec node ...)
npm run lint | npm run typecheck | npm test          # ESLint/Prettier, tsc strict, Vitest
npx vitest run percorso/del/file.test.tsx            # singolo test
npm run build                                        # scrive index.html + assets/ in api/public/
npm run api:types                                    # rigenera src/shared/api-types.ts da api/openapi.yaml

# rilascio (dalla radice; la build di web/ deve essere già in api/public)
docker compose exec -w /var/www/html php bash tools/package/build.sh 1.0.0   # → build/mycms-1.0.0.zip (+ .sha256)
tools/staging/prova-installazione.sh [zip] [--pulisci]   # installa lo zip da zero (layout A, sottocartella, HTTPS) + smoke
SMOKE_URL=https://... npm run smoke                      # in e2e/: smoke test non distruttivo post-deploy
tools/deploy/deploy.sh build/mycms-1.0.0.zip             # lftp, variabili DEPLOY_URL/DEPLOY_PATH/DEPLOY_APP_PATH
```

La CI (`ci.yml`) esegue anche il job della prova d'installazione; `release.yml` sui tag `v*` pubblica lo zip dopo la stessa prova. La prova d'installazione gira su un DB **vuoto**: è l'unico test che copre il percorso "prima del setup" (la shell su `/setup` non può leggere settings né sessioni).

- In sviluppo si naviga su Vite (`:5173`), che inoltra `/api` a PHP con gli header `X-Forwarded-*`; perciò in `.env` `TRUSTED_PROXIES` include la rete Docker `172.16.0.0/12`.
- `.env` sta nella cartella **sopra** la root dell'app: la radice del repo in sviluppo, `mycms/` in produzione. `api/public/index.php` cerca la root dell'app tra i layout di §12.
- Gli E2E girano sulla build servita da Apache (`:8080`) con l'immagine `mcr.microsoft.com/playwright` (vedi README).
- In sviluppo il dev server Vite serve il suo index.html senza shell: la SPA funziona anche senza stato iniziale (chiama `/api/site` e `/api/resolve`). Redirect, meta e status HTTP si vedono solo su Apache (`:8080`, `:8081`), dopo `npm run build`.
- `APP_KEY` deve essere impostata anche in sviluppo (form dei contatti): `bin/mycms key:generate`. Il seed crea l'utente registrato `socio` / `Password-socio-di-prova`.
- Il bind mount di Docker su Windows è lento (TTFB di secondi): tempi e Lighthouse vanno misurati con i file copiati in un container (vedi §11 del piano).

I test di integrazione PHP girano su un MySQL reale ricreato dalle migrazioni (`<DB_NAME>_test`, creato dal container MySQL), non su SQLite né su mock del DB. Base: `tests/Support/IntegrationTestCase.php`, che passa ogni richiesta dall'intera app Slim con cookie jar, token CSRF automatico, `FrozenClock` (`$this->clock->advance()`) e `InMemoryMailer`. Rotte aggiunte in un test vanno registrate prima della prima richiesta (Slim mette in cache il dispatcher); le closure delle rotte non possono essere `static`.

## Architettura

- **Monorepo:** `api/` (PHP 8.4, Slim 4, PHP-DI, PDO senza ORM, Phinx), `web/` (React 19 + TS strict + Vite; `site/`, `admin/`, `shared/`), `e2e/` (Playwright), `docker/`.
- **Un solo front controller** `api/public/index.php` serve sia le API JSON (`/api/*`) sia la shell HTML della SPA. Per ogni path non-API lo ShellRenderer (`Http\Action\ShellAction`, con `Seo\ShellDocument` e `Seo\NoscriptContent`) controlla i redirect, risolve il path e restituisce `index.html` con title/meta/canonical/OG, contenuto in `<noscript>` e stato iniziale in `<script id="__INITIAL__">`, oppure la shell con status 404/401. Il SEO dipende da questo: non spostare la logica di risoluzione solo lato client.
- **Backend a livelli:** `Domain/` → `Application/` (casi d'uso) → `Http/` (controller, middleware) e `Infrastructure/` (repository PDO, storage media, sanitizer, mailer, session handler).
- **Risoluzione degli URL:** `GET /api/resolve?path=` restituisce `{ type, data, meta }` o `{ redirect }` (`Seo\PathResolver`, usato anche dallo ShellRenderer). Categorie e voci di menu memorizzano un `path` materializzato senza slash iniziale (ricalcolato sui discendenti quando si sposta un nodo). Ogni contenuto ha un solo URL canonico, quello della voce di menu più specifica; le altre forme fanno 301 (§8). Gli URL canonici si calcolano solo in `Application\Site\ContentIndex`. Massimo 4 query per risolvere un path (c'è un test con `Database::queryCount()`).
- **Contenuti:** ogni modifica admin passa da `Application\Content\ContentChanges::apply()` (transazione + `audit_log` + svuotamento di `ContentCache` dopo il commit). Menu, categorie, impostazioni e blocchi si leggono dalla cache (`ContentIndex`, `Settings`, `SiteData`). Ogni campo `*_html` passa da `Infrastructure\Html\HtmlSanitizer`; se si cambiano gli elementi ammessi va incrementata `HTML.DefinitionRev`.
- **Media:** upload di un file per richiesta, elaborato in `Infrastructure\Media\ImageProcessor` (GD: verifica con fileinfo, limite 2560 × 2560, stima della memoria, ricodifica senza metadati, varianti) e salvato da `MediaStorage` in `<public>/media/YYYY/MM/<uuid>/` (`MEDIA_PATH` per cambiarla; nei test una cartella temporanea svuotata a ogni test). `media_usage` si aggiorna con `Application\Media\MediaUsageTracker` dentro le transazioni di articoli, blocchi e impostazioni. Nei campi HTML gli URL delle immagini sono relativi (`media/...`) e la shell emette `<base href>`. MySQL riordina le chiavi delle colonne JSON: non contare sull'ordine salvato.
- **Pannello** (`web/src/admin/`): `AdminApp` (login, cambio password obbligatorio, rotte `/admin/...`, `/setup`), `pages/` una per sezione, `components/` per editor TipTap (`RichEditor`, nodi in `editorNodes.ts`), albero riordinabile (`TreeEditor`, operazioni pure testate), media library e coda di upload (`upload.ts`: resize nel browser ≤ 2560 px, 2 upload in parallelo). Helper in `ui.tsx` (`useApi`, `useAction` con invalidazione delle query, `Modal`, `Notice`).
- **Frontend del sito** (`web/src/site/`): React Router (basename = prefisso) e TanStack Query; `data.ts` legge `/api/site` e `/api/resolve` usando come dati iniziali lo stato della shell. Le viste stanno in `views/`, i componenti in `components/` (CSS Modules, classi composte con `shared/cx.ts`). Con `<base href>` un'ancora `#...` punterebbe alla home: i link `#` dei contenuti e lo skip link sono gestiti in JS. Gli URL delle API (`/moto`) passano dal router; quelli dei file (`/media/...`) da `withBase()`. L'admin (`/admin`, `/setup`) è un chunk lazy separato.
- **Contratto API:** `api/openapi.yaml` (OpenAPI 3.1) è la fonte dei tipi TypeScript generati in `web/src/shared/api-types.ts` (`npm run api:types`, file da non modificare a mano). Ogni richiesta dei test di integrazione valida la risposta contro lo schema (`tests/Support/OpenApiContract.php`): un endpoint nuovo va documentato prima che i test passino. Il validatore ignora `const`: usare `enum` a un valore. Errori in `application/problem+json`, paginazione `{ data, meta: { page, per_page, total } }`.
- **Admin:** stessa API sotto `/api/admin/*` (`RequireAdminMiddleware`: 401/403, 403 `password-change-required` se l'admin deve cambiare password), header `X-CSRF-Token` su ogni metodo non-GET. La SPA admin è un chunk lazy sotto `/admin`.
- **Catena dei middleware** (vedi `api/src/Kernel.php`): errori → Trusted Proxy → header di sicurezza → manutenzione → sessione → errori problem+json → autenticazione → routing → CSRF → body. Gli errori previsti si lanciano come `Application\Exception\ApiException` (o `ValidationException` con `errors` per campo) e diventano problem+json con `type` `urn:mycms:problem:<codice>`.
- **Sessioni:** gestite dall'app (`Http/Session/SessionMiddleware` + `Application/Auth/Session`), non da `ext/session`. Il tempo viene sempre da `Domain\Clock`, mai da `time()`/`new DateTime()`, così i test possono spostarlo.
- **Input:** `Http\Input` legge e valida il corpo JSON (rifiuta i caratteri di controllo, CR/LF compresi, salvo `multiline`); i servizi applicativi verificano unicità e regole di dominio.

## Vincoli dell'hosting di produzione (§3), che condizionano il codice

- **Installazione in sottocartella** (§8): mai URL assoluti scritti a mano come `/api/...` o `/assets/...`. Backend: `MyCms\Http\BasePath` (ricavato da `SCRIPT_NAME`, impostato con `$app->setBasePath()`); i path nel DB sono senza prefisso. Frontend: `withBase()` da `web/src/shared/basePath.ts` (legge `<meta name="mycms-base">`). In locale la porta 8081 serve l'app sotto `/sottocartella/cms` e gli E2E girano su entrambe le porte, con path relativi (`api/health`, non `/api/health`).
- Layout alternativo (§12): tutto nella cartella di installazione, `app/`, `storage/` e `.env` protetti da `.htaccess`. `mod_headers` assente: gli header HTTP si impostano da PHP.

- Hosting condiviso Apache + PHP-FPM/CGI, **senza** Node, Composer, SSH, cron, Imagick, APCu o Redis. Si fa il deploy di uno zip costruito dalla CI e caricato via SFTP.
- HTTPS terminato da un reverse proxy: PHP vede `REMOTE_ADDR=127.0.0.x`. IP reale e schema vanno ricavati da `X-Forwarded-*` **solo** tramite il middleware Trusted Proxy (`TRUSTED_PROXIES`). Servono per rate limit, log, URL assoluti e cookie `Secure`.
- Limiti di 256M di memoria e 120 s, e limiti di CPU: niente lavori lunghi in una richiesta. Le immagini arrivano già ridimensionate dal client (≤ 2560 px), una per richiesta; le varianti sono generate con GD una alla volta.
- Niente cron: la manutenzione (pulizia di sessioni, token, cache, messaggi scaduti) gira al massimo una volta l'ora in coda a una richiesta. Le migrazioni si applicano anche via `POST /api/admin/system/migrate`.
- Sessioni su DB (tabella `sessions`), non su file. Cache applicativa su file in `storage/cache`. `storage/` (log, cache, backup) sta accanto ad `app/` e a `.env`.
- Primo deploy senza SSH: `POST /api/setup` (con `SETUP_TOKEN`) applica le migrazioni su DB vuoto e crea il primo admin; poi le migrazioni passano da `POST /api/admin/system/migrate`.
- Nel `.env` i commenti vanno su righe proprie: Docker Compose prende `CHIAVE=   # commento` come valore.
- DB in UTC, visualizzazione in `Europe/Rome`.
- Le migrazioni devono essere **solo additive** all'interno della stessa major: il rollback consiste nel ricaricare lo zip precedente.

## Sicurezza (vincoli trasversali, §9.1)

- Ogni campo `*_html` passa da HTMLPurifier al salvataggio. Gli iframe sono ammessi solo da `content.iframe_hosts`, le immagini esterne solo da `content.image_hosts`, e la CSP usa le stesse allowlist.
- PDO con `ATTR_EMULATE_PREPARES=false` e solo query parametrizzate (`Infrastructure\Database\Database`). Con i prepared statement nativi un segnaposto con nome non si può ripetere nella stessa query: usare nomi distinti (`:q1`, `:q2`).
- Il repository è pubblico: niente dati reali, i dati di sviluppo vengono solo dal seed.
