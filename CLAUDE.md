# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Regole di lavoro

- **Mai fare commit, push, tag o altre operazioni che scrivono la storia git.** Prepara le modifiche, poi chiedi all'utente: è lui a decidere quando e cosa committare.
- Lingua del progetto: italiano (documentazione, testi dell'interfaccia, messaggi di commit).

## Stato del progetto

**MVP completo e in produzione** (rilasci con tag `v*`). Il piano di sviluppo per fasi è concluso ed è stato sostituito dalle specifiche tecniche: la fonte di verità è [docs/01-specifiche.md](docs/01-specifiche.md) (vincoli dell'hosting §3, modello dati §5, requisiti P*/A*/M*/S* §6, API §7, URL §8, requisiti non funzionali §9, build e deploy §12, sviluppi futuri §13). Il codice cita quel documento per sezione (`§9.1`) e per ID di requisito (`P4`): numerazione e ID vanno mantenuti stabili, e se un'implementazione cambia il comportamento specificato va aggiornato anche il documento. Altri documenti: verifica dell'hosting (docs/02), installazione e aggiornamento (docs/03), operatività (docs/04), checklist di sicurezza (docs/05). I riferimenti "Guida §4.x" in `tools/staging/prova-installazione.sh` puntano a docs/03.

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

bash tools/geoip/download.sh                         # database dei paesi del contatore visite (non versionato)
```

Pacchetto, prova d'installazione, smoke test e deploy: skill `rilascio` (`.claude/skills/rilascio/`). Convenzioni specifiche di `web/` e dei test PHP stanno in `web/CLAUDE.md` e `api/CLAUDE.md`.

- In sviluppo si naviga su Vite (`:5173`), che inoltra `/api` a PHP con gli header `X-Forwarded-*`; perciò in `.env` `TRUSTED_PROXIES` include la rete Docker `172.16.0.0/12`.
- `.env` sta nella cartella **sopra** la root dell'app: la radice del repo in sviluppo, `mycms/` in produzione. `api/public/index.php` cerca la root dell'app tra i layout di §12.
- Gli E2E girano sulla build servita da Apache (`:8080`) con l'immagine `mcr.microsoft.com/playwright` (vedi README).
- In sviluppo il dev server Vite serve il suo index.html senza shell: la SPA funziona anche senza stato iniziale (chiama `/api/site` e `/api/resolve`). Redirect, meta e status HTTP si vedono solo su Apache (`:8080`, `:8081`), dopo `npm run build`.
- `APP_KEY` deve essere impostata anche in sviluppo (form dei contatti): `bin/mycms key:generate`. Il seed crea l'utente registrato `socio` / `Password-socio-di-prova`.
- Il bind mount di Docker su Windows è lento (TTFB di secondi): tempi e Lighthouse vanno misurati con i file copiati in un container (vedi §9.2 di docs/01-specifiche.md).

## Architettura

- **Un solo front controller** `api/public/index.php` serve sia le API JSON (`/api/*`) sia la shell HTML della SPA. Per ogni path non-API lo ShellRenderer (`Http\Action\ShellAction`, con `Seo\ShellDocument` e `Seo\NoscriptContent`) controlla i redirect, risolve il path e restituisce `index.html` con title/meta/canonical/OG, contenuto in `<noscript>` e stato iniziale in `<script id="__INITIAL__">`, oppure la shell con status 404/401. Il SEO dipende da questo: non spostare la logica di risoluzione solo lato client.
- **Risoluzione degli URL:** `GET /api/resolve?path=` restituisce `{ type, data, meta }` o `{ redirect }` (`Seo\PathResolver`, usato anche dallo ShellRenderer). Categorie e voci di menu memorizzano un `path` materializzato senza slash iniziale (ricalcolato sui discendenti quando si sposta un nodo). Ogni contenuto ha un solo URL canonico, quello della voce di menu più specifica; le altre forme fanno 301 (§8). Gli URL canonici si calcolano solo in `Application\Site\ContentIndex`. Massimo 4 query per risolvere un path (c'è un test con `Database::queryCount()`).
- **Contenuti:** ogni modifica admin passa da `Application\Content\ContentChanges::apply()` (transazione + `audit_log` + svuotamento di `ContentCache` dopo il commit). Menu, categorie, impostazioni e blocchi si leggono dalla cache (`ContentIndex`, `Settings`, `SiteData`); se cambia la forma di un valore in cache va incrementato `ContentCache::FORMAT` (dopo un aggiornamento in `storage/cache` restano i file della versione precedente). Ogni campo `*_html` passa da `Infrastructure\Html\HtmlSanitizer`; se si cambiano gli elementi ammessi va incrementata `HTML.DefinitionRev`.
- **Media:** upload di un file per richiesta, elaborato in `Infrastructure\Media\ImageProcessor` (GD: verifica con fileinfo, limite 2560 × 2560, stima della memoria, ricodifica senza metadati, varianti) e salvato da `MediaStorage` in `<public>/media/YYYY/MM/<uuid>/` (`MEDIA_PATH` per cambiarla; nei test una cartella temporanea svuotata a ogni test). `media_usage` si aggiorna con `Application\Media\MediaUsageTracker` dentro le transazioni di articoli, blocchi e impostazioni. Nei campi HTML gli URL delle immagini sono relativi (`media/...`) e la shell emette `<base href>`. MySQL riordina le chiavi delle colonne JSON: non contare sull'ordine salvato.
- **Contratto API:** `api/openapi.yaml` (OpenAPI 3.1) è la fonte dei tipi TypeScript generati in `web/src/shared/api-types.ts` (`npm run api:types`, file da non modificare a mano). Ogni richiesta dei test di integrazione valida la risposta contro lo schema (`tests/Support/OpenApiContract.php`): un endpoint nuovo va documentato prima che i test passino. Il validatore ignora `const`: usare `enum` a un valore. Errori in `application/problem+json`, paginazione `{ data, meta: { page, per_page, total } }`.
- **Admin:** stessa API sotto `/api/admin/*` (`RequireAdminMiddleware`: 401/403, 403 `password-change-required` se l'admin deve cambiare password), header `X-CSRF-Token` su ogni metodo non-GET.
- **Errori:** gli errori previsti si lanciano come `Application\Exception\ApiException` (o `ValidationException` con `errors` per campo) e diventano problem+json con `type` `urn:mycms:problem:<codice>`.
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
- Tra il caricamento di uno zip e l'applicazione delle migrazioni il codice nuovo gira sullo schema vecchio: il pannello deve aprirsi comunque (è da lì che si migra), il sito risponde 503 `migrations-pending`. Lo copre `UpgradeTest` e, sul pacchetto, `prova-installazione.sh --da <zip precedente>`.

## Sicurezza (vincoli trasversali, §9.1)

- Ogni campo `*_html` passa da HTMLPurifier al salvataggio. Gli iframe sono ammessi solo da `content.iframe_hosts`, le immagini esterne solo da `content.image_hosts`, e la CSP usa le stesse allowlist.
- PDO con `ATTR_EMULATE_PREPARES=false` e solo query parametrizzate (`Infrastructure\Database\Database`). Con i prepared statement nativi un segnaposto con nome non si può ripetere nella stessa query: usare nomi distinti (`:q1`, `:q2`).
- Il repository è pubblico: niente dati reali, i dati di sviluppo vengono solo dal seed.
