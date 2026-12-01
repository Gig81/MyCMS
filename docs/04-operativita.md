# Operatività di MyCms

Gestione quotidiana di un'installazione in produzione: backup, log, manutenzione, cache,
aggiornamenti e controlli periodici. Per l'installazione vedi [03-installazione.md](03-installazione.md).
Sull'hosting non ci sono SSH né cron: tutto si fa dal pannello, via SFTP o da un computer che
raggiunge il database.

## 1. Cosa c'è sul server

| Percorso (layout A) | Contenuto | Nei backup? |
|---|---|---|
| `.env` | Configurazione e segreti (`APP_KEY`, password del DB) | **Sì**, in un posto sicuro |
| `media/` | Immagini caricate e varianti (`AAAA/MM/<uuid>/`) | **Sì** |
| database | Contenuti, utenti, sessioni, messaggi, registri | **Sì** |
| `storage/logs/` | Log dell'applicazione, uno al giorno, 14 giorni | No |
| `storage/cache/` | Cache di menu, impostazioni, blocchi e HTMLPurifier: si rigenera da sola | No |
| `app/`, `assets/`, `index.*` | Codice: si ricarica dallo zip della versione | No |

`APP_KEY` firma i dati del form dei contatti: perderla non danneggia i contenuti, ma va conservata
insieme al resto del `.env`.

## 2. Backup

- **Database.** Dal pannello dell'hosting (esportazione SQL), oppure da un computer che raggiunge il
  DB, con il codice di MyCms e un `.env` che punta al DB di produzione:
  `php bin/mycms backup:db` (dump in `storage/backups/mycms-<data>.sql`, oppure `--output <file>`).
- **Media.** Scarica `media/` via SFTP. I file non cambiano mai dopo l'upload: basta un mirror
  incrementale, es. `lftp -e 'mirror --only-newer media ./backup-media; bye' sftp://utente@host/<cartella>`.
- **Frequenza consigliata:** database ogni settimana e prima di ogni aggiornamento; media ogni mese
  o dopo un caricamento importante.
- **Ripristino:** importa il dump in un DB vuoto, ricarica `media/` e il `.env`, poi i file della
  versione in uso (§4).

## 3. Log ed errori

- `storage/logs/app-AAAA-MM-GG.log`, rotazione giornaliera, 14 giorni di conservazione.
- Ogni errore 500 mostra all'utente solo un **codice** (`trace_id`); nel log la riga con lo stesso
  codice contiene messaggio, stack trace, metodo, path e IP.
- Livelli: `INFO` per gli eventi normali (login riusciti, manutenzione), `WARNING` per le
  configurazioni incomplete (es. email dei contatti non impostata), `ERROR` e oltre per i guasti da
  guardare.
- I log non sono raggiungibili dal web (`storage/` risponde 403): si leggono via SFTP.

## 4. Manutenzione automatica

Non c'è cron: la manutenzione gira **al massimo una volta l'ora**, in coda a una richiesta qualsiasi.
Pulisce:

- sessioni scadute (2 ore di inattività, 7 giorni in assoluto);
- tentativi di login e token di reset scaduti;
- voci del registro dei 404 non viste da 90 giorni;
- visite già contate dei giorni precedenti (contatore visite: servono solo a non contare due volte lo
  stesso visitatore nello stesso giorno);
- messaggi dei contatti oltre il periodo di conservazione (impostazione, default 12 mesi);
- file di cache più vecchi di un giorno.

Esito nel log (`Manutenzione eseguita` con i conteggi). Su un sito senza visite non gira: non è un
problema, perché nessuno sta creando dati da pulire. Da un computer che raggiunge il DB si può
forzare con `php bin/mycms maintenance:run`.

## 5. Cache

| Livello | Dove | Quando si svuota |
|---|---|---|
| Applicativa | `storage/cache/` | Dopo ogni modifica dal pannello (menu, categorie, impostazioni, blocchi), e comunque ogni giorno |
| API pubbliche | Browser | `ETag` + 60 s: dopo una modifica i visitatori vedono la nuova versione entro un minuto |
| `assets/` | Browser | Mai: i nomi cambiano a ogni versione (cache di un anno) |
| `media/` | Browser | 30 giorni: per sostituire un'immagine caricane una nuova |

Se qualcosa sembra "vecchio" dopo una modifica fatta **fuori dal pannello** (es. un import SQL), si
può cancellare il contenuto di `storage/cache/` via SFTP: si rigenera alla prima richiesta.

## 6. Aggiornamenti

Procedura completa in [03-installazione.md §5](03-installazione.md#5-aggiornamento). In breve:

1. backup del database;
2. caricamento dei file della nuova versione (`tools/deploy/deploy.sh`, oppure a mano);
3. Pannello → **Sistema** → **Applica le migrazioni**;
4. smoke test (`SMOKE_URL=<APP_URL> npm run smoke` in `e2e/`).

Le versioni sono quelle delle release del repository (tag `v*`); ogni release ha lo zip, il suo
`.sha256` e le note generate dai commit. Prima di pubblicare, la CI installa il pacchetto da zero in
un hosting simulato (`tools/staging/prova-installazione.sh`).

**Rollback:** ricarica i file della versione precedente; il database resta compatibile perché le
migrazioni sono solo additive all'interno della stessa versione principale.

## 7. Controlli periodici

| Ogni | Cosa | Dove |
|---|---|---|
| Settimana | Messaggi dei contatti non letti o con email non consegnata («Reinvia l'email») | Pannello → Messaggi |
| Settimana | Errori nel log (`ERROR`, `CRITICAL`) | `storage/logs/` |
| Mese | Registro dei 404: link rotti interni o vecchi URL da reindirizzare (pulsante «Crea redirect») | Pannello → Redirect → 404 |
| Mese | Media non usati da eliminare | Pannello → Media → «Solo non usati» |
| Mese | Utenti registrati non più attivi da bloccare | Pannello → Utenti |
| Trimestre | Registro delle attività degli amministratori | Pannello → Registro |
| Trimestre | Database dei paesi aggiornato (arriva con ogni release; vedi §9) | Pannello → Visite |
| A ogni release | Dipendenze con vulnerabilità note | CI (`composer audit`, `npm audit`) e Dependabot |

## 8. Accesso di emergenza

- **Password dell'amministratore dimenticata:** link «Password dimenticata?» sotto il login
  dell'amministrazione (serve un'email funzionante).
- **Nessun amministratore utilizzabile:** da un computer che raggiunge il DB,
  `php bin/mycms admin:create --username ... --email ...` crea un nuovo amministratore (password
  chiesta dal terminale o letta con `--password-stdin`).
- **Account bloccato dal rate limit:** il blocco scade da solo dopo 15 minuti.
- **Sospetto di compromissione:** cambia le password degli amministratori (chiude le loro sessioni),
  cambia la password del DB nel `.env` e nel pannello dell'hosting, controlla il Registro e i log.
  `APP_KEY` si può rigenerare: si perde solo la validità dei form dei contatti già aperti.

## 9. Contatore visite e database dei paesi

Il contatore (Pannello → **Visite**) conta una visita al giorno per visitatore e pagina; non salva
gli indirizzi IP. Si azzera da quella pagina (singola pagina, paesi, totale o tutto) o dal form
dell'articolo/della voce di menu; si nasconde spegnendo il blocco «Contatore visite» (Blocchi) o,
su una singola pagina, togliendo «Mostra il contatore visite del sito» nella colonna destra.

I paesi vengono dal file `app/resources/geoip/dbip-country-lite.mmdb` (DB-IP Lite, CC BY 4.0), che la
CI scarica e mette nel pacchetto a ogni release. Per aggiornarlo senza una nuova release: in locale
`bash tools/geoip/download.sh`, poi carica via SFTP il file in `app/resources/geoip/`. Se manca, il
pannello Visite lo segnala e il contatore funziona senza i paesi.
