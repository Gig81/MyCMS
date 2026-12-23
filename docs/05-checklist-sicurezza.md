# Checklist di sicurezza (§9.1)

Verifica dei requisiti di sicurezza delle specifiche ([01-specifiche.md §9.1](01-specifiche.md#91-sicurezza)).
Per ogni voce: come è verificata e dove. Le verifiche automatiche girano a ogni
push nella CI; quelle sull'installazione reale con lo smoke test (`e2e/smoke`) e con la prova
d'installazione da zero (`tools/staging/prova-installazione.sh`), che usa un PHP con i default
"insicuri" dell'hosting (`display_errors=On`, `expose_php=On`, OPcache spento) dietro un proxy HTTPS.

Legenda: **T** test automatico (PHPUnit / Vitest / Playwright), **S** smoke test o prova
d'installazione, **C** revisione del codice.

## Sessione

| Requisito | Verifica |
|---|---|
| Sessione gestita dall'app e salvata su DB, nel DB solo l'hash SHA-256 del cookie | T `SessionTest::nelDbCeSoloLHashDelCookie` |
| Id sconosciuti o scaduti mai adottati (strict mode) | T `SessionTest::unIdDiSessioneSconosciutoNonVieneAdottato` |
| Visitatori anonimi: nessuna riga e nessun cookie | T `SessionTest::unVisitatoreAnonimoNonCreaSessioni` |
| Cookie `HttpOnly`, `SameSite=Lax`, nome personalizzato | T `SessionTest::ilCookieHaGliAttributiDiSicurezza` |
| `Secure` secondo lo schema rilevato dal proxy fidato, mai da header di client non fidati | T `SessionTest::dietroIlProxyHttpsIlCookieESecure`, `…xForwardedProtoDaUnClientNonFidato…`; S cookie `Secure` dietro il proxy HTTPS (`primo-avvio.mjs`) |
| `Path` uguale alla cartella di installazione | T `SessionTest::inSottocartellaIlCookieValeSoloPerLaCartella` |
| Nuovo id e nuovo token CSRF al login e al cambio password | T `LoginTest::loginRiuscitoRestituisceUtenteENuovoTokenCsrf`, `…cambioPasswordChiudeLeAltreSessioni…` |
| Scadenza per inattività 2 h, assoluta 7 giorni | T `SessionTest::laSessioneScadeDopoDueOreDiInattivita`, `…ComunqueDopoSetteGiorni` |
| Utente bloccato: sessioni chiuse | T `LoginTest::seLUtenteVieneBloccatoLaSessioneSiChiude`, `UserAdminTest::modificaBloccaEChiudeLeSessioniDellUtente` |

## CSRF

| Requisito | Verifica |
|---|---|
| Token per sessione su ogni metodo non-GET delle API (`X-CSRF-Token`) | T `CsrfTest::ogniMetodoNonGetDelleApiRichiedeIlToken` (tutte le rotte registrate) |
| Login con token da `GET /api/auth/csrf`; token di un'altra sessione rifiutato | T `CsrfTest::ilLoginSenzaTokenVieneRifiutato`, `…ilTokenDiUnAltraSessioneNonVale` |
| Eccezione `POST /api/setup`, protetto da `SETUP_TOKEN`, monouso e con rate limit | T `SetupTest` (7 test); S setup dal form e `/api/setup` → 404 dopo |
| Eccezione `POST /api/visits` (P22): niente sessione né cookie, solo token firmati dal server, conta solo richieste dallo stesso sito, mai da bot o admin | T `VisitTest::nessunCookieNeTokenCsrf`, `…tokenNonValido`, `…botPrefetchAltriSitiEAmministratoriNonContano` |

## Password e accessi

| Requisito | Verifica |
|---|---|
| Argon2id se disponibile, altrimenti bcrypt | C `Infrastructure\Security\PasswordHasher` |
| Minimo 12 caratteri e lista di password comuni | T `PasswordPolicyTest`; `LoginTest`, `PasswordResetTest`, `SetupTest` sulla politica |
| Rate limit login: 5 / 15 min per IP+username, 20 per IP | T `RateLimitTest` (6 test) |
| IP reale solo dal Trusted Proxy | T `RateLimitTest::dietroIlProxyFidatoContaLIpRealeDelClient`, `…xForwardedForDaUnClientNonFidatoVieneIgnorato` |
| Stessa risposta per password errata e utente inesistente | T `LoginTest::passwordErrataEUtenteInesistenteDannoLoStessoErrore` |
| Token di reset: 32 byte, solo hash, 1 h, monouso, invalida gli altri, chiude le sessioni, max 3 in sospeso, nessuna rivelazione dell'email | T `PasswordResetTest` (11 test) |
| Recupero password: 5 richieste / 15 min per IP, tempo di risposta uniforme (almeno 1,5 s, email inviata dopo la risposta dove possibile) | T `PasswordResetTest::leRichiesteSonoLimitatePerIp…`, `…ilTempoDiRispostaEUniforme` |
| Pannello solo per gli admin; 403 `password-change-required` finché la password non è cambiata | T `AdminAccessTest` (tutte le rotte `/api/admin/*`) |

## HTML e upload

| Requisito | Verifica |
|---|---|
| HTMLPurifier su ogni campo `*_html` al salvataggio | T `HtmlSanitizerTest::rimuoveIPayloadXss` (set di payload XSS); C `ContentChanges`, servizi di articoli, blocchi, impostazioni, album |
| `<iframe>` solo https verso `content.iframe_hosts`; immagini esterne solo da `content.image_hosts` | T `HtmlSanitizerTest::senzaHostAmmessiNessunIframe`, `…ancheLeImmaginiDelSitoSonoAmmesse` |
| `<audio>`/`<video>` e widget audio/video/iframe solo dalla media library o da host in allowlist, con errore esplicito | T `HtmlSanitizerTest::conservaAudioEVideo`, `…audioDaHostNonAmmessoDaUnErroreParlante`; `WidgetsTest::audioEsternoSoloDaHostAmmessi`, `…audioNelTestoDegliArticoli` |
| Vietati `<script>`, `<object>`, `<embed>`, `on*`, `javascript:` | T `HtmlSanitizerTest::xssPayloads` |
| Upload: tipo riconosciuto dal contenuto, ricodifica senza metadati, dimensioni limitate, codice in coda rimosso | T `MediaLibraryTest::fileNonValidiRifiutati`, `…unaGifConCodiceInCodaVieneRipulita`, `…jpegConExif…SenzaMetadati` |
| Upload di audio e video (M7): tipo da `fileinfo` ed estensione coerente, 30 MB, mai negli album | T `WidgetsTest::caricamentoDiAudioEFiltroPerTipo` |
| Contatore visite: nessun IP salvato (solo hash giornaliero di 16 byte), righe eliminate dopo 2 giorni | T `VisitTest::nessunCookieNeTokenCsrf`, `…laManutenzioneEliminaLeVisiteDeiGiorniPrecedenti` |
| `media/` non esegue script | C `.htaccess` scritto da `MediaStorage`; S `.htaccess` di `media/` negato e immagine servita come `image/jpeg` |
| Input JSON senza caratteri di controllo | T `InputTest::rifiutaICaratteriDiControlloSalvoIlTestoMultiriga` |

## Header HTTP

| Requisito | Verifica |
|---|---|
| CSP: script solo `'self'`, `frame-src`/`img-src`/`media-src` dalle allowlist, `frame-ancestors 'none'`, `object-src 'none'` | T `HttpBehaviourTest::headerDiSicurezzaSulleRisposteApiESullaShell`, `ShellTest`; S header sulla home |
| `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `X-Frame-Options: DENY` | T come sopra; S `smoke.spec.ts` |
| HSTS **senza** `includeSubDomains`, solo in HTTPS | T come sopra; S in HTTPS (`SMOKE_URL=https://…`) |
| `Permissions-Policy` e `Cross-Origin-Opener-Policy` | T `HttpCacheTest` (header di sicurezza su API e shell) |
| Header impostati da PHP (niente `mod_headers`) | C `SecurityHeadersMiddleware`; l'immagine Docker ha `mod_headers` disattivato |
| Risposte admin e di autenticazione `no-store`, mai in cache condivise | T `AdminAccessTest::leRisposteAdminNonVannoInCache`, `HttpCacheTest` |

## Configurazione PHP e file

| Requisito | Verifica |
|---|---|
| `display_errors=0`, `log_errors=1`, errore su file | C `public/index.php` e `.user.ini`; T `HttpBehaviourTest::inProduzioneIl…` (nessun dettaglio nelle risposte 500); S prova con `display_errors=On` nel php.ini |
| `expose_php=0` (non modificabile da `.user.ini`: `X-Powered-By` rimosso da `index.php`) | S `smoke.spec.ts` (nessun `X-Powered-By` con `expose_php=On`) |
| `session.use_strict_mode=1`, `session.cookie_httponly=1` | C `.user.ini` (le sessioni dell'app non usano comunque `ext/session`) |
| `app/`, `storage/`, `.env`, `.htaccess`, `.user.ini`, `composer.*`, `index.html` non serviti | S `smoke.spec.ts` (403/404 su ciascun percorso); E2E `fondamenta.spec.ts` (file nascosti) |
| Pacchetto senza file di sviluppo (`composer.json`, test, dipendenze dev) | C `tools/package/build.sh`; S prova d'installazione |

## Database, segreti e dipendenze

| Requisito | Verifica |
|---|---|
| PDO con `ATTR_EMULATE_PREPARES=false`, `ERRMODE_EXCEPTION`, solo query parametrizzate | C `ConnectionFactory`, `Database`; PHPStan livello 8 |
| Retry su deadlock/lock timeout (fino a 3 volte) | C `Database::transaction`; E2E due foto caricate insieme in un album (`admin.spec.ts`, 2 upload in parallelo) |
| Utente DB con privilegi solo sul proprio schema | Guida d'installazione §4.1; S prova d'installazione con un utente limitato a un solo schema |
| Segreti solo in `.env`, `APP_KEY` di 32 byte obbligatoria | C `Config`; `.env` mai servito (S) e mai nel repository (`.gitignore`) |
| Nessun dato reale nel repository | C dati di sviluppo solo dal seed; `.env` e `build/` ignorati |
| `composer audit` e `npm audit` in CI, Dependabot attivo | CI job `audit`; `.github/dependabot.yml` |

## Esito della verifica al rilascio dell'MVP

Tutte le voci risultano verificate. Le prove manuali da ripetere sull'**hosting reale** al primo
deploy (non riproducibili in locale):

1. `SMOKE_URL=https://<dominio>/<cartella> npm run smoke` in `e2e/`: verde, compreso l'HSTS;
2. un errore 500 provocato (es. DB momentaneamente irraggiungibile) mostra solo il codice, e la riga
   del log in `storage/logs/` contiene il dettaglio;
3. il cookie `mycms_sid` nel browser ha `Secure`, `HttpOnly`, `SameSite=Lax` e `Path=/<cartella>`.
