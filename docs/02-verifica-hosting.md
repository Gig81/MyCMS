# Verifica dell'hosting di produzione

Lo script [tools/verifica-hosting/](../tools/verifica-hosting/) controlla sull'hosting reale i vincoli di [§3 delle specifiche](01-specifiche.md#3-ambiente-di-produzione-vincoli). I risultati decidono il layout di deploy (§12).

## Cosa verifica

| Area | Controlli |
|---|---|
| PHP | Versione ≥ 8.4, SAPI, OPcache, estensioni richieste, codifica reale JPEG/PNG/GIF/WebP/AVIF con GD, Argon2id |
| Configurazione | `.user.ini` applicato, limiti di memoria e upload, `display_errors`, opzioni di sessione, `open_basedir`, `disable_functions` |
| Apache | `.htaccess` letto e `mod_rewrite` attivo (`AllowOverride`), riscrittura di un URL, `mod_headers`, `mod_expires`, `Require all denied` (403) |
| Reverse proxy | `REMOTE_ADDR`, `HTTPS`, `X-Forwarded-For/Proto/Host`. L'IP del client viene mascherato nel report |
| Filesystem | **Cartella sopra `htdocs` scrivibile** (crea e cancella una cartella di prova), `htdocs` scrivibile, cartella temporanea, spazio libero |
| Posta | `mail()` disponibile, `sendmail_path`, invio di prova facoltativo |
| Database (facoltativo) | Connessione e latenza, versione, `sql_mode`, charset, fuso orario, privilegi, prova DDL/DML su una tabella temporanea (FULLTEXT, JSON, emoji, `ALTER`, `DROP`) |

Lo script non lascia modifiche: la cartella e la tabella di prova vengono rimosse subito. La password del database non viene salvata né mostrata.

## Procedura

1. In [verifica.php](../tools/verifica-hosting/verifica.php) sostituisci il segnaposto della costante `TOKEN` con una stringa casuale di almeno 16 caratteri tra lettere, cifre, `-` e `_` (il segnaposto, con gli spazi, viene sempre rifiutato). **Non committare** il file con il token reale.
2. Carica via SFTP l'intera cartella `verifica-hosting/`, file nascosti compresi (`.htaccess`, `.user.ini`), dentro `htdocs/`.
3. Attendi qualche minuto: PHP in CGI rilegge `.user.ini` ogni `user_ini.cache_ttl` secondi, di solito 300.
4. Apri `https://<dominio>/verifica-hosting/`, inserisci il token e, se vuoi, le credenziali del DB e un indirizzo per l'email di prova.
5. Copia il report testuale in fondo alla pagina e riportalo qui sotto (o passalo a chi sviluppa).
6. Premi **Elimina la cartella di verifica dal server** e poi controlla via SFTP che sia sparita.

## Come leggere gli esiti

- **Cartella sopra htdocs**: se è scrivibile si usa il layout preferito (`mycms/` fuori dalla docroot), altrimenti il layout alternativo, con tutto in `htdocs/` e `app/` e `storage/` protetti da `.htaccess`. Nel secondo caso `Require all denied` **deve** rispondere 403.
- **`.user.ini` non applicato**: riprova dopo `user_ini.cache_ttl`. Se resta non applicato, i valori sicuri vengono comunque impostati dal bootstrap di `index.php`, tranne `memory_limit` e i limiti di upload.
- **`mod_headers` assente**: gli header di sicurezza (§9.1) vengono impostati da PHP; per i file statici (`assets/`, `media/`) si perde il `Cache-Control` impostato da Apache.
- **`X-Forwarded-For` assente**: il middleware Trusted Proxy non può ricavare l'IP reale. Va chiarito con il provider, perché ne dipende il rate limit (sull'hosting attuale è presente).
- **Invio di posta rifiutato**: si passa a `MAIL_TRANSPORT=smtp`.

## Risultati

Esecuzione del 2026-11-12: **46 OK · 3 attenzione · 0 errori**; riesecuzione del 2026-11-13 con il controllo di `mod_expires`: **47 OK · 3 attenzione · 0 errori**, stessi esiti per il resto. Lo script è stato eseguito da una sottocartella di `htdocs`. Dominio, account e utente DB sono omessi di proposito: il repository è pubblico.

| Area | Esito | Conseguenza |
|---|---|---|
| PHP | 8.4.27, SAPI `cgi-fcgi`, tutte le estensioni richieste; GD codifica JPEG/PNG/GIF/WebP/AVIF; Argon2id disponibile | Nessuna |
| OPcache | **Non attivo** (non attivabile: il provider non accetta richieste) | Vincolo accettato: TTFB da misurare in staging, bootstrap leggero |
| `.user.ini` | Applicato (`display_errors` Off, sessione strict e HttpOnly, 256M, upload 32M) | Nessuna |
| `.htaccess` | `mod_rewrite` e `Require all denied` (403) funzionano | Nessuna |
| `mod_headers` | **Assente** | Header di sicurezza impostati da PHP (§9.1) |
| `mod_expires` | **Presente** | Cache di `assets/` (1 anno) e `media/` (30 giorni) con `ExpiresByType` (§9.2) |
| Reverse proxy | `REMOTE_ADDR` 127.0.0.x, `HTTPS=on`, `X-Forwarded-Proto: https`, `X-Forwarded-For` presente; `X-Forwarded-Host` assente; `X-Forwarded-Port` con una porta interna | Trusted Proxy su `127.0.0.0/8`; `X-Forwarded-Port` ignorato |
| HSTS | Non impostato dal proxy | Impostato da PHP, senza `includeSubDomains` |
| Cartella sopra `htdocs` | **Non scrivibile** | **Layout alternativo**: tutto nella cartella di installazione (§12) |
| `htdocs`, `/tmp` | Scrivibili | Nessuna |
| Posta | `mail()` tramite sendmail wrapper; invio di prova accettato | `MAIL_TRANSPORT=mail` in produzione |
| Database | MySQL 8.0.46, connessione 16 ms, query 0,3 ms; `sql_mode` strict; server `utf8mb4_0900_ai_ci` e `time_zone=SYSTEM` (CET); ALL PRIVILEGES su un solo schema; DDL, FULLTEXT, JSON ed emoji funzionano | Sessione DB in UTC; collation esplicita nelle migrazioni |

**Decisioni conseguenti** (riportate nelle [specifiche](01-specifiche.md)): installazione in **sottocartella** con prefisso ricavato a runtime (§8); layout alternativo (§12); header HTTP da PHP (§9.1); `robots.txt` sostituito da `noindex` (§9.3).
