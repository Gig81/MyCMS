# Verifica dell'hosting di produzione (fase F0)

Lo script [tools/verifica-hosting/](../tools/verifica-hosting/) controlla sull'hosting reale i vincoli di [§3 del piano](01-piano-sviluppo.md#3-ambiente-di-produzione-vincoli). I risultati decidono il layout di deploy (§12).

## Cosa verifica

| Area | Controlli |
|---|---|
| PHP | Versione ≥ 8.4, SAPI, OPcache, estensioni richieste, codifica reale JPEG/PNG/GIF/WebP/AVIF con GD, Argon2id |
| Configurazione | `.user.ini` applicato, limiti di memoria e upload, `display_errors`, opzioni di sessione, `open_basedir`, `disable_functions` |
| Apache | `.htaccess` letto e `mod_rewrite` attivo (`AllowOverride`), riscrittura di un URL, `mod_headers`, `Require all denied` (403) |
| Reverse proxy | `REMOTE_ADDR`, `HTTPS`, `X-Forwarded-For/Proto/Host`. L'IP del client viene mascherato nel report |
| Filesystem | **Cartella sopra `htdocs` scrivibile** (crea e cancella una cartella di prova), `htdocs` scrivibile, cartella temporanea, spazio libero |
| Posta | `mail()` disponibile, `sendmail_path`, invio di prova facoltativo |
| Database (facoltativo) | Connessione e latenza, versione, `sql_mode`, charset, fuso orario, privilegi, prova DDL/DML su una tabella temporanea (FULLTEXT, JSON, emoji, `ALTER`, `DROP`) |

Lo script non lascia modifiche: la cartella e la tabella di prova vengono rimosse subito. La password del database non viene salvata né mostrata.

## Procedura

1. In [verifica.php](../tools/verifica-hosting/verifica.php) sostituisci `CAMBIAMI` nella costante `TOKEN` con una stringa casuale di almeno 16 caratteri. **Non committare** il file modificato.
2. Carica via SFTP l'intera cartella `verifica-hosting/`, file nascosti compresi (`.htaccess`, `.user.ini`), dentro `htdocs/`.
3. Attendi qualche minuto: PHP in CGI rilegge `.user.ini` ogni `user_ini.cache_ttl` secondi, di solito 300.
4. Apri `https://<dominio>/verifica-hosting/`, inserisci il token e, se vuoi, le credenziali del DB e un indirizzo per l'email di prova.
5. Copia il report testuale in fondo alla pagina e riportalo qui sotto (o passalo a chi sviluppa).
6. Premi **Elimina la cartella di verifica dal server** e poi controlla via SFTP che sia sparita.

## Come leggere gli esiti

- **Cartella sopra htdocs**: se è scrivibile si usa il layout preferito (`mycms/` fuori dalla docroot), altrimenti il layout alternativo, con tutto in `htdocs/` e `app/` e `storage/` protetti da `.htaccess`. Nel secondo caso `Require all denied` **deve** rispondere 403.
- **`.user.ini` non applicato**: riprova dopo `user_ini.cache_ttl`. Se resta non applicato, i valori sicuri vengono comunque impostati dal bootstrap di `index.php`, tranne `memory_limit` e i limiti di upload.
- **`mod_headers` assente**: gli header di sicurezza (§9.1) vengono impostati da PHP; per i file statici (`assets/`, `media/`) si perde il `Cache-Control` impostato da Apache.
- **`X-Forwarded-For` assente**: il middleware Trusted Proxy non può ricavare l'IP reale. Va chiarito con il provider prima di F1, perché ne dipende il rate limit.
- **Invio di posta rifiutato**: si passa a `MAIL_TRANSPORT=smtp`.

## Risultati

> Da compilare dopo l'esecuzione sull'hosting.

| Data | Esito | Layout scelto | Note |
|---|---|---|---|
| — | — | — | — |
