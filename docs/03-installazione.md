# Installazione e aggiornamento di MyCms

Guida per installare MyCms da zero su un hosting condiviso Apache + PHP **senza SSH**, e per
aggiornarlo. Basta un client SFTP/FTPS e l'accesso al database dal pannello dell'hosting.
I dettagli tecnici sono nelle specifiche ([01-specifiche.md](01-specifiche.md), §3, §10, §12).

## 1. Requisiti

| Componente | Requisito |
|---|---|
| PHP | 8.4, con `pdo_mysql`, `gd` (JPEG, PNG, GIF, WebP), `intl`, `mbstring`, `fileinfo`, `exif`, `sodium`, `zip`. `memory_limit` ≥ 256M, upload ≥ 16M |
| Database | MySQL 8.0 (o compatibile), utente con privilegi completi su un solo schema |
| Web server | Apache con `.htaccess` abilitato e `mod_rewrite`; `mod_expires` consigliato (cache dei file statici) |
| HTTPS | Davanti all'hosting (reverse proxy). MyCms riconosce lo schema da `X-Forwarded-Proto` |
| Posta | `mail()` dell'hosting oppure un server SMTP |

Prima del primo deploy conviene eseguire lo script di verifica dell'hosting
([02-verifica-hosting.md](02-verifica-hosting.md)).

## 2. Contenuto del pacchetto

Il pacchetto `mycms-<versione>.zip` si scarica dalle *release* del repository (lo produce la CI a
ogni tag `v*`) oppure si costruisce con `tools/package/build.sh`. Contiene la cartella
`mycms-<versione>/` con:

| Percorso | Contenuto |
|---|---|
| `public/` | `index.php`, `.htaccess`, `.user.ini`, `index.html`, `favicon.svg`, `assets/` |
| `app/` | Codice PHP e dipendenze (`vendor/`), protetto da `.htaccess` |
| `storage/` | Vuota: log, cache e backup. Protetta da `.htaccess` |
| `env.example` | Modello della configurazione |
| `INSTALLAZIONE.md` | Questa guida |
| `VERSION` | Numero di versione |

Il file `.zip.sha256` accanto al pacchetto permette di verificarne l'integrità
(`sha256sum -c mycms-<versione>.zip.sha256`).

## 3. Dove mettere i file

MyCms funziona alla radice del dominio o in una sottocartella (es. `https://www.example.com/cartella/cms`):
il prefisso si ricava da solo dalla posizione di `index.php`.

**Layout A, tutto nella cartella di installazione** (obbligatorio se la cartella sopra `htdocs`
non è scrivibile, come sull'hosting attuale):

```
htdocs/cartella/cms/          ← cartella di installazione (URL pubblico)
├── index.php, .htaccess, .user.ini, index.html, favicon.svg, assets/   ← contenuto di public/
├── app/                      ← negata da app/.htaccess
├── storage/                  ← negata da storage/.htaccess
├── media/                    ← creata da MyCms al primo upload
└── .env                      ← mai servito (regola sui file nascosti)
```

**Layout B, codice fuori da `htdocs`** (preferibile, se l'hosting lo permette):

```
/home/<account>/<dominio>/mycms/   ← app/, storage/, .env
/home/<account>/<dominio>/htdocs/  ← contenuto di public/ (+ media/ creata al primo upload)
```

`index.php` trova `app/` accanto a sé (layout A) o in `../mycms/app` (layout B). In entrambi i casi
`.env` e `storage/` stanno nella cartella che contiene `app/`.

## 4. Prima installazione

1. **Database.** Dal pannello dell'hosting crea un database vuoto (`utf8mb4`) e un utente con tutti
   i privilegi su di esso. Annota host, nome, utente e password.
2. **File.** Estrai lo zip sul tuo computer. Con il client SFTP/FTPS:
   - carica il **contenuto** di `public/` (compresi i file nascosti `.htaccess` e `.user.ini`) nella
     cartella di installazione;
   - carica `app/` e `storage/` nella cartella di installazione (layout A) o in `mycms/` (layout B).
3. **Configurazione.** Copia `env.example` come `.env` nella cartella che contiene `app/` e compila:
   - `APP_URL`: l'indirizzo pubblico con `https://` e l'eventuale sottocartella, senza slash finale;
   - `APP_KEY`: 32 byte casuali in base64, con il prefisso `base64:`. Si generano sul tuo computer
     (PHP non serve) con uno di questi comandi. **Non va mai cambiata dopo l'installazione**:
     - PowerShell (Windows):
       `$b = New-Object byte[] 32; [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b); "base64:" + [Convert]::ToBase64String($b)`
     - Git Bash, Linux o macOS: `echo "base64:$(openssl rand -base64 32)"`
     - con PHP: `php -r 'echo "base64:", base64_encode(random_bytes(32)), PHP_EOL;'`;
   - `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`;
   - `MAIL_FROM` (mittente delle email) e `MAIL_TRANSPORT` (`mail` o `smtp` con i parametri `SMTP_*`);
   - `SETUP_TOKEN`: almeno 16 caratteri casuali, **senza spazi** (serve solo per il passo 5).

   Sintassi del file: un valore con spazi va tra virgolette (`"..."`); una password con `$`, `"`, `\`
   o `#` va tra apici singoli (`'...'`); i commenti vanno su righe proprie. Un errore di sintassi
   blocca tutto il sito con un errore 500.
4. **Permessi.** `storage/` e la cartella di installazione devono essere scrivibili dall'utente di PHP
   (su hosting CGI/FastCGI di solito lo sono già: è il tuo stesso utente). MyCms crea da solo
   `storage/logs`, `storage/cache` e `media/`.
5. **Setup.** Apri `<APP_URL>/setup`, inserisci il `SETUP_TOKEN`, username, email e password
   (almeno 12 caratteri) del primo amministratore. Il setup crea le tabelle e l'amministratore; da
   quel momento `/setup` non è più disponibile. Finché il setup non è fatto, ogni altra pagina
   rimanda a `/setup`.
6. **Chiudi il setup.** Svuota `SETUP_TOKEN` nel file `.env`.
7. **Verifica.**
   - `<APP_URL>/api/health` deve rispondere `{"status":"ok","checks":{"database":"ok"}}`;
   - `<APP_URL>/admin` deve mostrare il login dell'amministrazione;
   - `<APP_URL>/app/`, `<APP_URL>/storage/` e `<APP_URL>/.env` devono rispondere 403;
   - lo smoke test (§7) automatizza questi controlli e quelli sugli header di sicurezza.
8. **Primi contenuti.** Dal pannello: Impostazioni (titolo, email dei contatti, profili), poi
   categorie, articoli, menu e blocchi.

## 5. Aggiornamento

1. **Backup.** Esporta il database dal pannello dell'hosting (o con `bin/mycms backup:db` da un
   computer che raggiunge il DB) e scarica `media/` se non hai già una copia.
2. **Carica la nuova versione** come al passo 2 dell'installazione, sovrascrivendo i file. Non toccare
   `.env`, `media/` e `storage/`. È consigliato cancellare prima la vecchia `assets/` (i nomi dei file
   cambiano a ogni versione) e la vecchia `app/vendor/`.
   Lo script `tools/deploy/deploy.sh` fa tutto questo con `lftp` (vedi l'intestazione dello script).
3. **Migrazioni.** Pannello → *Sistema* → **Applica le migrazioni** (oppure
   `POST <APP_URL>/api/admin/system/migrate`). Le migrazioni sono solo additive all'interno della
   stessa versione principale. Se la nuova versione ne porta, tra il caricamento e questo passo il sito
   mostra «Sito in aggiornamento» (503) e il pannello un avviso con il link a *Sistema*: è normale, non
   un guasto. La cache in `storage/cache` si svuota da sola quando le migrazioni vengono applicate.
4. **Immagini.** Pannello → *Sistema* → genera le varianti mancanti: completa a lotti le versioni delle
   immagini caricate con versioni precedenti di MyCms (si può ripetere senza danni). Il file
   `media/.htaccess` si aggiorna da solo.
5. **Verifica** con lo smoke test (§7).

**Rollback:** ricarica i file della versione precedente. Grazie alle migrazioni solo additive il
database resta compatibile; non serve ripristinarlo salvo problemi sui dati. Eccezione: tornando a una
versione precedente ai blocchi multimediali, elimina prima dal pannello i blocchi di tipo iframe, audio,
video, immagine, galleria e contatore visite (la versione vecchia non li riconosce).

## 6. Configurazione dopo l'installazione

| Cosa | Dove |
|---|---|
| Titolo, sottotitolo, footer, slide della home | Pannello → Impostazioni |
| Email che riceve i messaggi, testi dei contatti, profili social | Pannello → Impostazioni |
| Host ammessi per video/mappe incorporati, immagini esterne e audio/video esterni | Pannello → Impostazioni → Contenuti |
| Contatore visite in sidebar | Pannello → Blocchi → nuovo blocco «Contatore visite» |
| Sitemap | Registra `<APP_URL>/sitemap.xml` in Google Search Console |
| Utenti registrati (area riservata) | Pannello → Utenti |

## 7. Smoke test dopo il deploy

Da un computer con Node.js (non serve sul server):

```bash
cd e2e && npm ci && npx playwright install chromium
SMOKE_URL=https://www.example.com/cartella/cms npm run smoke
```

Lo smoke test non modifica nulla. Controlla home, un articolo, un album (se ce ne sono), la pagina di
login, il 404, gli header di sicurezza, la protezione di `app/`, `storage/` e `.env`, sitemap e
robots. Con `SMOKE_REDIRECT_FROM=/vecchio-indirizzo` verifica anche un redirect configurato.

## 8. Problemi comuni

| Sintomo | Causa probabile |
|---|---|
| Pagina bianca o «Installazione incompleta» | `app/` non è accanto a `index.php` (layout A) né in `../mycms/app` (layout B) |
| Errore 500 con un codice `trace_id` | Dettagli in `storage/logs/app-AAAA-MM-GG.log` (cerca il codice) |
| «Database non raggiungibile» (503) | `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` o `DB_PASSWORD` sbagliati; il dettaglio è nel log, con il codice mostrato |
| «Errore di sintassi nel file .env alla riga N» | Il valore di quella riga ha spazi o caratteri speciali senza virgolette (§4, passo 3) |
| `SQLSTATE[HY000] [2002]` nel log | `DB_HOST=localhost` ma il database non è sul socket locale: usa l'host del pannello dell'hosting, oppure `127.0.0.1` |
| `api/health` risponde `"database":"skipped"` | `.env` non trovato (nome sbagliato, es. `env` o `.env.txt`, o cartella diversa da quella di `app/`) oppure `DB_HOST`/`DB_NAME` vuoti |
| «Sito in aggiornamento» (503) dopo aver caricato una nuova versione | Migrazioni non ancora applicate: Pannello → *Sistema* → **Applica le migrazioni** (§5, passo 3) |
| Solo con la 1.2.0: «Errore interno» su sito e pannello dopo l'aggiornamento | Difetto corretto nella 1.2.1: carica la 1.2.1. Altrimenti applica le migrazioni con `POST api/admin/system/migrate` (da admin, con l'header `X-CSRF-Token`) e cancella i file di `storage/cache` |
| Ogni pagina rimanda a `/setup` | Il database è ancora vuoto: completa il setup (§4, passo 5) |
| `/setup` risponde 404 | `SETUP_TOKEN` vuoto o più corto di 16 caratteri, oppure esiste già un amministratore |
| Errore «APP_KEY mancante o non valida» | `APP_KEY` vuota o non di 32 byte: rigenerala (solo alla prima installazione) |
| Tutte le pagine tranne la home danno 404 di Apache | `.htaccess` non caricato o `mod_rewrite` non attivo |
| Upload rifiutati | Immagine oltre 2560 × 2560 px o 15 MB, formato non ammesso, oppure `media/` non scrivibile |
| Le email non arrivano | `MAIL_FROM` vuoto o non accettato dall'hosting; prova `MAIL_TRANSPORT=smtp`. I messaggi restano comunque nel pannello (Messaggi, «Reinvia l'email») |
| Link senza `https` o cookie non sicuri | `TRUSTED_PROXIES` non include l'indirizzo del proxy (`127.0.0.0/8` di default) |
