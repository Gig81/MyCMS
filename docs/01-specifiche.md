# MyCms: specifiche tecniche

Riferimento tecnico di MyCms: vincoli dell'hosting, architettura, modello dati, requisiti, API, URL e
requisiti non funzionali. Il codice cita questo documento per sezione (`§9.1`) e per ID dei requisiti
(`P4`, `A11`, `M2`, `S2`): se un'implementazione cambia il comportamento descritto, va aggiornato anche
il documento, mantenendo numerazione e ID.

Altri documenti: verifica dell'hosting in [02-verifica-hosting.md](02-verifica-hosting.md),
installazione e aggiornamento in [03-installazione.md](03-installazione.md), operatività in
[04-operativita.md](04-operativita.md), checklist di sicurezza in
[05-checklist-sicurezza.md](05-checklist-sicurezza.md).

## 1. Scopo e perimetro

MyCms è un CMS per un sito personale di contenuti. È composto da:
- un'applicazione React (sito pubblico + pannello di amministrazione);
- un backend PHP che espone solo API;
- un database MySQL.

Funzionalità:
- articoli organizzati in categorie ad albero, con tag;
- menu di navigazione ad albero con voci di tipo diverso;
- album fotografici con lightbox;
- media library per immagini, audio e video, con player audio/video integrato;
- blocchi laterali configurabili e colonna destra personalizzabile per ogni pagina e articolo;
- contatore visite con i paesi dei visitatori;
- area riservata agli utenti registrati;
- pagina contatti con form e link ai profili pubblici;
- ricerca full-text;
- gestione dei redirect 301;
- SEO di base (meta tag lato server, sitemap, canonical);
- pannello di amministrazione per tutto quanto sopra.

Sviluppi possibili non ancora previsti: §13.

## 2. Stack tecnologico

| Livello | Tecnologia |
|---|---|
| Frontend | React 19, TypeScript (`strict`), Vite, React Router, TanStack Query, TipTap (editor), CSS Modules, Video.js 10 (`@videojs/react`, player audio/video, P19) |
| Backend | PHP 8.4, Slim 4, PHP-DI, PDO (senza ORM), Phinx (migrazioni), HTMLPurifier, Monolog, PHPMailer (`mail()`/SMTP), symfony/console (CLI), phpdotenv, maxmind-db/reader (paesi dei visitatori, P22) |
| Database | MySQL 8.0, InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`, `sql_mode` strict |
| Immagini | Estensione GD (JPEG, PNG, GIF, WebP, AVIF) |
| Test | PHPUnit, Vitest + Testing Library, Playwright |
| Qualità | PHPStan livello 8, PHP-CS-Fixer (PER-CS), ESLint, Prettier |
| CI | GitHub Actions |

## 3. Ambiente di produzione (vincoli)

Valori verificati sull'hosting reale con lo script di [02-verifica-hosting.md](02-verifica-hosting.md).

| Elemento | Valore | Conseguenza per MyCms |
|---|---|---|
| Server | Hosting condiviso, Debian 12, **Apache** | Routing tramite `.htaccess` (`mod_rewrite` e `Require all denied` funzionano). **`mod_headers` non disponibile**: gli header si impostano da PHP (§9.1) |
| PHP | **8.4**, SAPI **CGI/FastCGI**, OPcache **non attivo** e non attivabile dal provider | `.user.ini` applicato. Senza OPcache ogni richiesta ricompila il codice: il bootstrap va tenuto leggero. Il container PHP-DI non è compilato; se il TTFB (§9.2) lo richiedesse, si può compilarlo in `storage/cache` |
| Estensioni disponibili | `pdo_mysql`, `gd` (con WebP/AVIF), `intl`, `mbstring`, `fileinfo`, `exif`, `sodium`, `curl`, `zip`, `openssl`, `pdo_sqlite` | Nessuna estensione aggiuntiva richiesta. **Niente** Imagick, APCu o Redis |
| Limiti PHP | `memory_limit` 256M, `upload_max_filesize`/`post_max_size` 32M, `max_file_uploads` 20, `max_execution_time` 120 s | Upload di una foto per richiesta. Ridimensionamento lato client prima dell'upload (§6.3) |
| Limiti di CPU dell'hosting | Variabili `MAX_CPS`, `SEC_CPS`, `LOCK_CPS`, `AVG_LIMIT` | Niente elaborazioni lunghe in una singola richiesta. Varianti delle immagini generate a una a una |
| HTTPS | Terminato da un **reverse proxy**. PHP vede `REMOTE_ADDR=127.0.0.x`, `SERVER_PORT=80`, `HTTPS=on`, `X-Forwarded-Proto: https`, `X-Forwarded-For: <ip client>`. `X-Forwarded-Host` assente; `X-Forwarded-Port` presente ma con una porta interna del proxy | Middleware **Trusted Proxy**: fidarsi degli header `X-Forwarded-*` solo da `127.0.0.0/8`. Usare l'IP reale per log e rate limit, e lo schema reale per URL e cookie `Secure`. Host da `Host`; **ignorare `X-Forwarded-Port`** (gli URL assoluti vengono da `APP_URL`) |
| Default PHP da correggere | `display_errors=On`, `session.cookie_httponly=Off`, `session.cookie_secure=Off`, `session.use_strict_mode=Off`, `expose_php=On` | Il bootstrap dell'app e `.user.ini` impostano valori sicuri (§9.1) |
| Sessioni PHP di default | Su file in `/var/lib/php/sessions` (condiviso), `gc_maxlifetime` 1440 | Sessioni salvate **su DB** (tabella `sessions`) |
| Posta | `mail()` tramite sendmail wrapper | Email via `mail()`, con un'interfaccia che permette di passare a SMTP |
| Fuso orario | `Europe/Rome` | DB in **UTC**, visualizzazione in `Europe/Rome` |
| Docroot | `/home/<account>/<dominio>/htdocs` | Cartella superiore a `htdocs` **non scrivibile**: si usa il layout alternativo, con tutto dentro la cartella di installazione e `app/`, `storage/`, `.env` protetti da `.htaccess` (§12) |
| Percorso di installazione | **Sottocartella** del dominio (es. `/<cartella>/<sottocartella>`), non la radice | Prefisso URL ricavato a runtime (§8). `robots.txt` alla radice del dominio non è gestito da MyCms (§9.3) |
| Database | MySQL 8.0 su host separato. Server con `time_zone=SYSTEM` (CET) e collation `utf8mb4_0900_ai_ci`; privilegi completi su un solo schema | Configurazione tramite `DB_HOST`/`DB_PORT`. La connessione imposta `time_zone='+00:00'`; le migrazioni dichiarano esplicitamente `utf8mb4_unicode_ci` su ogni tabella. Un solo schema: i test di integrazione non girano mai sul DB di produzione |
| Strumenti sul server | Niente Node, niente Composer, accesso via FTP/SFTP | Il deploy carica un pacchetto già costruito dalla CI (§12) |

## 4. Architettura

```
Browser ──HTTPS──► Proxy ──HTTP──► Apache ──► htdocs/.htaccess
                                                 │
                     ┌───────────────────────────┼─────────────────────────────┐
                     │ file esistente             │ /api/*                      │ ogni altro path
                     ▼ (assets/, media/)          ▼                             ▼
               servito da Apache          index.php → Slim (API JSON)   index.php → ShellRenderer:
                                                                         redirect 301? → 301
                                                                         path risolto? → index.html
                                                                           + <title>/meta/canonical/OG
                                                                           + contenuto in <noscript>
                                                                           + JSON iniziale
                                                                         altrimenti → shell + status 404
```

- **Un solo front controller** `index.php` serve sia le API sia la shell HTML della SPA.
- La SPA usa la stessa API (`/api/...`) per il sito pubblico e per l'admin. Il pannello admin è un chunk caricato in lazy-load sotto `/admin`.
- Lo stato iniziale della pagina viene iniettato nella shell (`<script type="application/json" id="__INITIAL__">`) per evitare una chiamata API al primo caricamento.

### 4.1 Struttura del repository

```
MyCms/
├── api/
│   ├── public/                 # contenuto pubblicato in htdocs (index.php, .htaccess)
│   ├── src/
│   │   ├── Domain/             # entità, value object, regole
│   │   ├── Application/        # servizi applicativi / casi d'uso
│   │   ├── Http/               # controller, middleware, mapping richiesta/risposta
│   │   ├── Infrastructure/     # repository PDO, storage media, sanitizer, mailer, session handler
│   │   └── Seo/                # ShellRenderer, sitemap
│   ├── bin/mycms               # CLI (migrazioni, creazione admin, seed, manutenzione, backup)
│   ├── migrations/             # Phinx
│   ├── config/
│   ├── resources/
│   ├── tests/
│   ├── openapi.yaml            # contratto delle API (§7)
│   └── composer.json
├── web/
│   ├── src/
│   │   ├── site/               # sito pubblico
│   │   ├── admin/              # pannello amministrazione
│   │   └── shared/             # client API, tipi generati, componenti comuni
│   ├── tests/
│   └── package.json
├── e2e/                        # Playwright (test E2E e smoke test post-deploy)
├── docker/                     # ambiente di sviluppo
├── tools/                      # verifica dell'hosting, pacchetto, prova d'installazione, deploy
├── .github/workflows/
├── .env.example                # solo segnaposto
├── LICENSE
└── README.md
```

**Regole del repository pubblico:**
- nessuna credenziale né dato reale;
- `.env` è in `.gitignore`;
- i dati di sviluppo sono generati da un seed.

## 5. Modello dati (schema v1)

Convenzioni:
- PK `id` BIGINT UNSIGNED AUTO_INCREMENT;
- date `DATETIME` in UTC;
- `created_at`/`updated_at` su tutte le tabelle di contenuto;
- FK con `ON DELETE` esplicito.

| Tabella | Colonne | Vincoli e indici |
|---|---|---|
| `users` | `username`, `email`, `display_name`, `password_hash`, `role` ENUM(`admin`,`registered`), `is_blocked`, `must_change_password`, `last_login_at` | UNIQUE(`username`), UNIQUE(`email`) |
| `sessions` | `id` (VARCHAR 128), `user_id` NULL, `data` BLOB, `ip`, `user_agent`, `last_activity` | INDEX(`last_activity`) |
| `login_attempts` | `ip`, `username`, `attempted_at`, `success` | INDEX(`ip`,`attempted_at`), INDEX(`username`,`attempted_at`) |
| `password_resets` | `user_id`, `token_hash`, `expires_at`, `used_at` | — |
| `categories` | `parent_id` NULL, `title`, `slug`, `path`, `description_html`, `access` ENUM(`public`,`registered`), `is_published`, `ordering`, `meta_description` | UNIQUE(`path`), UNIQUE(`parent_id`,`slug`) |
| `articles` | `category_id`, `title`, `slug`, `intro_html`, `body_html`, `status` ENUM(`draft`,`published`,`trashed`), `is_featured`, `access`, `author_id`, `published_at`, `hits` (visite, P22), `meta_description`, `sidebar` JSON NULL (colonna destra, P21) | UNIQUE(`category_id`,`slug`), FULLTEXT(`title`,`intro_html`,`body_html`), INDEX(`status`,`published_at`) |
| `tags` | `title`, `slug` | UNIQUE(`slug`) |
| `article_tag` | `article_id`, `tag_id` | PK composta |
| `menu_items` | `parent_id` NULL, `title`, `slug`, `path`, `type` ENUM(`home`,`article`,`category_blog`,`category_list`,`album_index`,`album`,`tag`,`contact`,`external_url`), `target_id` NULL, `url` NULL, `is_published`, `access`, `ordering`, `show_in_nav`, `sidebar` JSON NULL (colonna destra, P21) | UNIQUE(`path`) |
| `albums` | `title`, `slug`, `description_html`, `event_date` NULL, `cover_media_id` NULL, `access`, `is_published`, `ordering` | UNIQUE(`slug`) |
| `album_photos` | `album_id`, `media_id`, `caption`, `ordering` | UNIQUE(`album_id`,`media_id`) |
| `media` | `storage_path`, `original_name`, `mime`, `width`, `height`, `bytes`, `variants` JSON, `alt`, `uploaded_by` | Il tipo (immagine, audio, video) si ricava da `mime`; per audio e video `width`/`height` valgono 0 e c'è solo la variante `original` (M7) |
| `media_usage` | `media_id`, `entity_type`, `entity_id` | Serve a bloccare l'eliminazione di media in uso. Aggiornata a ogni salvataggio di articoli (media in `intro_html`/`body_html` e nella colonna destra), voci di menu (colonna destra, `entity_type` `menu_item`), blocchi (testo html e media scelti per id) e impostazioni (campi html e `home.slides`, `entity_id` 0). Foto e copertine degli album si ricavano direttamente da `album_photos` e `albums` |
| `blocks` | `title`, `show_title`, `type` ENUM(`html`,`latest_articles`,`login`,`social_links`,`iframe`,`audio`,`video`,`image`,`gallery`,`visit_counter`), `position` ENUM(`sidebar`,`footer`), `config` JSON, `content_html`, `is_published`, `ordering` | — |
| `contact_messages` | `name`, `email`, `subject`, `message`, `ip`, `user_agent`, `status` ENUM(`new`,`read`,`archived`,`spam`), `mail_sent`, `created_at` | INDEX(`status`,`created_at`) |
| `settings` | `key` (PK), `value` JSON | — |
| `redirects` | `source_path`, `target_path`, `status_code` (301/302/410), `hits`, `last_hit_at` | UNIQUE(`source_path`) |
| `not_found_log` | `path`, `referer`, `hits`, `first_seen_at`, `last_seen_at` | UNIQUE(`path`) |
| `audit_log` | `user_id`, `action`, `entity_type`, `entity_id`, `created_at` | — |
| `visit_counters` | `subject` (PK: `category:<id>`, `album:<id>`, `tag:<id>`, `home`, `album_index`, `contact`, `site` = totale), `hits`, `reset_at`, `updated_at` | Visite delle pagine diverse dagli articoli (che usano `articles.hits`) e del sito (P22) |
| `visit_log` | `day` DATE, `visitor` BINARY(16), `subject` | PK(`day`,`visitor`,`subject`). Visite già contate oggi; `visitor` è un HMAC di IP e user agent con il giorno come sale (mai l'IP). Righe eliminate dopo 2 giorni (§9.5) |
| `visit_countries` | `country` CHAR(2) (PK), `hits` | Visitatori unici giornalieri per paese (P22) |

**Regole delle voci di menu:** `path` = path del genitore + slug; la home ha path vuoto (una sola, al primo livello, con `target_id` facoltativo: l'articolo mostrato in home); i link esterni non hanno path. Al massimo 3 livelli. Un path non può iniziare con un segmento riservato (`api`, `admin`, `assets`, `media`, `setup`, `articolo`, `categoria`, `tag`, `album`, `cerca`, `accedi`, `contatti`, ...), salvo le voci `album_index` su `/album` e `contact` su `/contatti`. Eliminare una voce con sottovoci, o un contenuto usato da una voce (categoria, articolo, tag), dà 409.

**Chiavi di `settings`:**
- `site.title`, `site.tagline`, `site.footer_html`;
- `home.slides` (array di {media_id, title, link});
- `content.iframe_hosts` (allowlist dei domini iframe);
- `content.image_hosts` (allowlist dei domini https da cui i contenuti HTML e i blocchi possono caricare immagini esterne; vuota di default);
- `content.media_hosts` (allowlist dei domini https da cui il sito può riprodurre audio e video esterni, P19; vuota di default);
- `seo.default_description`;
- `social.links`: array ordinato di {network, url, label}. Network previsti: `qrz`, `eqsl`, `facebook`, `instagram`, `linkedin`, `github`, `telegram`, `other`;
- `contact.recipient_email`, `contact.intro_html`, `contact.privacy_html`, `contact.retention_months` (default 12).

**Migrazioni:** solo additive all'interno della stessa versione principale, così il rollback consiste nel ricaricare i file della versione precedente (§12).

## 6. Requisiti funzionali

### 6.1 Sito pubblico

| ID | Requisito |
|---|---|
| P1 | Layout responsive: header (titolo, tagline, menu principale, campo di ricerca), contenuto, sidebar (blocchi `sidebar`), footer (blocchi `footer` + menu). Il contenuto non è mai più largo dello schermo: gli elementi larghi (tabelle, codice) scorrono orizzontalmente al loro interno. Da 56rem di larghezza in su l'header resta visibile in alto e, scorrendo, si compatta (meno spazio, senza tagline; torna normale in cima alla pagina); il footer sta in fondo alla pagina. Scorre solo la finestra, con un'unica barra: contenuto e sidebar si muovono insieme. I profili social hanno un'icona SVG inclusa nel codice accanto all'etichetta. Nel footer il visitatore può scegliere il tema (Automatico, Chiaro, Scuro), ricordato nel browser e applicato prima del primo disegno |
| P2 | Menu principale fino a 3 livelli: a tendina su desktop, drawer su mobile. Le tendine si chiudono con ESC, con un clic o tocco fuori e quando il focus esce. Mostra solo le voci pubblicate e accessibili all'utente corrente |
| P3 | **Home**: slideshow da `home.slides` (autoplay disattivabile, controlli accessibili; il riquadro prende il rapporto d'aspetto della prima immagine, con un'altezza minima e massima; nel DOM ci sono solo le immagini della slide corrente, della successiva e di quella appena lasciata, la prima con priorità alta) + contenuto dell'articolo collegato alla voce `home`, usato come pagina (`as_page`, P6) |
| P4 | **Blog di categoria**: articoli pubblicati della categoria e delle sottocategorie, paginati (`?page=`), con introduzione e "Leggi tutto" se `body_html` non è vuoto. In evidenza in cima, poi per `published_at` decrescente |
| P5 | **Elenco di categoria**: tabella paginata con titolo, data e visite |
| P6 | **Articolo**: titolo, data, categoria (link), tag (link), `intro_html` + `body_html`. Le visite si contano come in P22. Un articolo raggiunto da una voce di menu `article` (o mostrato in home) è usato come pagina: la risoluzione lo segnala con `as_page: true` e il sito non ne mostra data, categoria e tag |
| P7 | **Pagina tag**: articoli con quel tag, paginati |
| P8 | **Indice album**: griglia di copertine con titolo e data |
| P9 | **Album**: griglia di miniature (immagini responsive con `srcset` e lazy-loading). Lightbox con frecce, tastiera, swipe, didascalia, contatore e chiusura con ESC |
| P10 | **Ricerca**: `/cerca?q=`, FULLTEXT in boolean mode, risultati paginati con estratto. Esclude ciò che l'utente non può vedere |
| P11 | **Login/logout** per i registrati (blocco `login` + pagina `/accedi`). Un contenuto `registered` visto da un ospite mostra il form di login con status 401 nella shell |
| P12 | **Link esterni** (voci `external_url`): aperti in una nuova scheda con `rel="noopener"` |
| P13 | **404**: pagina dedicata con status HTTP 404. Il path viene registrato in `not_found_log` |
| P14 | **Redirect**: prima della risoluzione si consulta `redirects`. Se la regola contiene una query string, il match avviene su path + parametri indicati (in qualsiasi ordine, ignorando quelli in più). Altrimenti il match è esatto sul solo path normalizzato |
| P15 | **Contatti** (voce di menu `contact`): testo introduttivo, elenco dei profili pubblici da `social.links` (icona + etichetta, `rel="me noopener"`) e form con nome, email, oggetto, messaggio e consenso privacy obbligatorio (testo da `contact.privacy_html`). Validazione lato client e server, messaggio di conferma o di errore accessibile |
| P16 | **Anti-spam del form** (senza servizi esterni): campo honeypot, tempo minimo di compilazione (≥ 3 s, con timestamp firmato da `APP_KEY`), rate limit di 3 invii/ora e 10/giorno per IP, limite di 5.000 caratteri, blocco dei messaggi con più di 3 URL. Un messaggio scartato riceve comunque una risposta di successo generica (nessun indizio ai bot) e viene salvato con `status=spam` |
| P17 | **Invio**: il messaggio viene salvato in `contact_messages` e inviato via mailer a `contact.recipient_email`, con `Reply-To` uguale all'email del mittente e oggetto prefissato `[MyCms]`. Il fallimento dell'email non perde il messaggio (`mail_sent=0`, visibile in admin). Gli header sono protetti da injection (niente CR/LF nei campi) |
| P18 | **Blocco `social_links`**: mostra i profili di `social.links` in sidebar o footer |
| P19 | **Player audio e video**: gli elementi `<audio>` e `<video>` dei contenuti HTML e i blocchi/widget `audio` e `video` diventano un player Video.js 10 (`@videojs/react`, Apache-2.0, caricato in un chunk separato solo dove serve) con una skin propria: play/pausa, **stop** (pausa e ritorno all'inizio), **ripeti** (pulsante a due stati, `aria-pressed`), barra di avanzamento, tempo, volume e, per i video, schermo intero; scorciatoie da tastiera e annunci per gli screen reader. Comandi sempre visibili, etichette in italiano dal pacchetto di lingua di Video.js (scelto dal `lang` della pagina). Sorgente: file della media library (M7) oppure URL https da un host di `content.media_hosts`; un host non ammesso dà 422 con un messaggio che indica dove aggiungerlo. Nessuna risorsa esterna e nessuno stile inline nel markup (CSP); mentre il player si carica, o senza JavaScript, resta il player nativo |
| P20 | **Blocchi multimediali**: `iframe` (URL https da `content.iframe_hosts`, altezza), `audio`, `video` (con locandina facoltativa), `image` (con didascalia e link), `gallery` (fino a 30 immagini con la lightbox di P9) e `visit_counter` (P22), sia come blocchi globali (A18) sia come widget della colonna destra (P21). Un media eliminato o mancante fa sparire il blocco |
| P21 | **Colonna destra per contenuto**: ogni articolo e ogni pagina (voce di menu) può avere fino a 10 widget (testo, iframe, audio, video, immagine, galleria, contatore, ultimi articoli), mostrati sopra i blocchi globali della sidebar oppure al loro posto, e può nascondere il contatore visite globale. Un articolo senza colonna propria usa quella della voce di menu che lo punta; le sottocategorie quella della voce di categoria. Il dato arriva con la risoluzione della pagina (`sidebar`), senza query in più per gli articoli |
| P22 | **Contatore visite**: si contano home, pagine di categoria, tag, album, indice degli album, contatti e articoli, più il totale del sito (visitatori unici giornalieri) e i paesi. Una visita vale **una volta al giorno** (Europe/Rome) per visitatore e pagina: refresh e accessi ripetuti non contano. Il visitatore è un hash HMAC di IP e user agent con il giorno come sale; l'IP non viene salvato. Non contano bot e crawler (user agent), prefetch/prerender, richieste da altri siti (`Sec-Fetch-Site`/`Origin`) e amministratori. La SPA invia la visita con il token firmato `visit` della risoluzione (`POST /api/visits`, senza cookie né sessione). Paesi dal database locale DB-IP Lite (CC BY 4.0, attribuzione nel pannello), senza servizi esterni. Il blocco `visit_counter` mostra in modo discreto visite della pagina, totale e primi 5 paesi |

### 6.2 Pannello di amministrazione (`/admin`, solo ruolo `admin`)

| ID | Requisito |
|---|---|
| A1 | Login con rate limit, logout, cambio password, reset via email. Se `must_change_password` è attivo, il cambio password è obbligatorio al login |
| A2 | Dashboard: ultimi articoli modificati, ultimi 404 registrati, scorciatoie |
| A3 | **Articoli**: elenco con filtri (categoria, stato, testo, tag) e ordinamento. Azioni: crea, modifica, duplica, cestina, ripristina, elimina definitivamente |
| A4 | **Editor**: TipTap con paragrafi, H2–H4, grassetto/corsivo, liste, citazione, tabelle, link, immagine dalla media library (con allineamento e didascalia), iframe (solo host in allowlist), separatore "Leggi tutto" (divide `intro_html` e `body_html`). Include una **modalità sorgente HTML** e un'anteprima. L'editor non inietta CSS inline (CSP); il separatore esiste solo nell'editor. L'editor segnala, senza bloccare il salvataggio, le immagini senza testo alternativo e permette di aggiungerlo; dalla media library arriva già l'alt del media. Da 56rem di larghezza in su la sidebar del pannello e la barra in alto restano fisse e la toolbar dell'editor si ferma sotto la barra, così resta usabile anche con testi lunghi |
| A5 | Campi dell'articolo: titolo, slug (generato e modificabile, con controllo di unicità), categoria, tag (autocomplete con creazione al volo), stato, in evidenza, accesso, data di pubblicazione, meta description. L'articolo non salvato viene conservato come bozza locale nel browser, con proposta di ripristino alla riapertura. Da 56rem in su i pulsanti del form (Salva, Vedi sul sito) restano fissi in fondo alla finestra |
| A6 | **Categorie**: albero con creazione, modifica, riordino e spostamento. Il `path` viene ricalcolato insieme a quello dei discendenti. L'eliminazione è bloccata se la categoria contiene articoli |
| A7 | **Tag**: CRUD e unione di due tag |
| A8 | **Menu**: albero con drag & drop. Il tipo di voce determina il selettore di destinazione (articolo, categoria, album, tag, URL). `path` generato da slug e genitori, modificabile |
| A9 | **Media library**: griglia con ricerca e filtro per tipo (immagini, audio, video), upload multiplo (coda sequenziale), modifica dell'alt text, dettaglio con anteprima e utilizzi, eliminazione bloccata se il media è in uso |
| A10 | **Album**: CRUD, upload multiplo delle foto direttamente nell'album, riordino con drag & drop, didascalie, copertina, data dell'evento, accesso |
| A11 | **Blocchi**: CRUD per i tipi `html` (editor come A4), `latest_articles` (config: numero, categorie), `login` e `social_links` (P18). Con posizione e ordinamento |
| A18 | **Blocchi multimediali** (P20): editor della configurazione per tipo, condiviso con i widget di A19, con scelta dei media dalla media library filtrata per tipo |
| A19 | **Colonna destra** nel form dell'articolo e della voce di menu (P21): modalità, contatore visite, elenco ordinabile di widget. Assente nella richiesta = invariata; `null` = default |
| A20 | **Visite** (P22): pagina con totale del sito, paesi, contatori di pagine e articoli; azzeramento singolo, dei paesi, del totale o di tutto (in `audit_log`). Visite della pagina e azzeramento anche nei form di articolo e voce di menu. Il contatore si nasconde spegnendo il blocco `visit_counter` o, su una pagina, con l'opzione di A19 |
| A12 | **Utenti**: CRUD, ruolo, blocco, forzatura del cambio password. Un admin non può eliminare o declassare se stesso, e deve sempre restare almeno un admin |
| A13 | **Redirect**: CRUD, importazione CSV (`source,target,status`), elenco dei 404 con un'azione "crea redirect" |
| A14 | **Impostazioni**: le chiavi di §5, con editor per le slide della home e le allowlist di iframe, immagini e audio/video |
| A15 | Ogni modifica a contenuti, utenti e impostazioni viene scritta in `audit_log` |
| A16 | **Messaggi di contatto**: elenco con filtri per stato, dettaglio, segna come letto/archiviato/spam, eliminazione, reinvio dell'email se `mail_sent=0`, badge dei nuovi messaggi nella dashboard. I messaggi più vecchi di `contact.retention_months` vengono eliminati dalla manutenzione automatica (§9.5) |
| A17 | **Profili social e contatti** nelle Impostazioni: editor ordinabile di `social.links`, email destinataria, testi introduttivo e privacy |

**Modifiche non salvate e tastiera:** i form di articolo, categoria, voce di menu, blocco, album e impostazioni avvisano prima di perdere modifiche (chiusura della scheda, navigazione nel pannello, uscita, chiusura della finestra modale) e si salvano con Ctrl+S / Cmd+S. Le finestre modali sono `<dialog>` aperte con `showModal()`: il focus resta al loro interno e alla chiusura torna all'elemento che le ha aperte.

### 6.3 Gestione delle immagini

| ID | Requisito |
|---|---|
| M1 | Formati accettati: JPEG, PNG, GIF, WebP. Il tipo è verificato con `fileinfo` (MIME reale) e l'estensione deve essere coerente. Al massimo 15 MB e 2560 × 2560 pixel (lato massimo 4096): oltre, 422 con l'invito a ridimensionare |
| M2 | Il client ridimensiona prima dell'upload a **lato lungo ≤ 2560 px** (canvas). Upload **un file per richiesta**, con una coda di massimo 2 upload in parallelo |
| M3 | Il server **ricodifica** sempre l'immagine con GD: rimuove i metadati, compresi gli EXIF GPS, e applica l'orientamento EXIF prima di eliminarlo |
| M4 | Varianti generate: `thumb` 400 px, `medium` 1024 px, `large` 2048 px sul lato lungo, ognuna in formato originale + **WebP**, più l'originale ricodificato. Nessun ingrandimento: `medium` e `large` esistono solo se il lato lungo supera 1024 px (`thumb` sempre), e `large` è larga al più quanto l'originale. Per le immagini caricate con regole precedenti, `POST /api/admin/system/media-variants` completa le varianti mancanti a lotti (una immagine alla volta, pochi secondi per richiesta, da ripetere finché `remaining` è 0). Di una GIF animata resta il primo fotogramma. Prima di caricare l'immagine la memoria necessaria viene stimata: se non basta, 422 `insufficient-memory` (gestito, il client lo mostra). Picco misurato: circa 70 MB per una foto 2560 × 2560 |
| M5 | Percorso: `media/YYYY/MM/<uuid>/<variante>.<ext>`. Nome file generato; nome originale salvato solo in DB |
| M6 | Nella cartella `media/` non è possibile eseguire script: l'applicazione vi scrive un `.htaccess` (se manca) che nega i file eseguibili e i file nascosti, risponde 404 ai file mancanti senza passare da `index.php` e imposta la cache di un anno con `mod_expires`. La prima riga del file ne indica la versione: un file di una versione precedente viene riscritto (al caricamento di un media, nella manutenzione e dopo le migrazioni); un file senza quell'intestazione (modificato a mano) non si tocca |
| M7 | **Audio e video**: audio MP3, WAV, OGG, M4A, AAC, FLAC; video MP4, WebM. Tipo verificato con `fileinfo` ed estensione coerente, al massimo 30 MB (sotto i 32 MB di upload dell'hosting, §3). Senza ffmpeg sull'hosting il file non viene ricodificato: si salva così com'è come `original.<ext>` (i metadati, es. tag ID3, restano). Non si possono aggiungere agli album né usare come slide o immagini dei widget |

### 6.4 Inizializzazione: creazione del primo admin

| ID | Requisito |
|---|---|
| S1 | Comando CLI `bin/mycms admin:create` (uso locale e in CI) |
| S2 | **Setup web** `/setup`, attivo solo se non esiste alcun utente `admin` **e** se è definita la variabile `SETUP_TOKEN` in `.env` (almeno 16 caratteri). Chiede token, username, email e password. Dopo la creazione `/setup` risponde 404 per sempre, anche se il token resta nel file. Al primo deploy il DB è vuoto: verificato il token, il setup applica le migrazioni prima di creare l'admin. I tentativi con token errato hanno lo stesso rate limit del login. La pagina invia `POST /api/setup` senza token CSRF |
| S3 | `bin/mycms migrate` e un endpoint protetto equivalente (`POST /api/admin/system/migrate`, solo admin) per applicare le migrazioni senza SSH. Con migrazioni in sospeso (nuova versione caricata, schema non ancora aggiornato) il pannello si apre comunque e mostra un avviso con il link a Sistema; il resto del sito risponde 503 `migrations-pending` («Sito in aggiornamento», `Retry-After`), registrato nel log come avviso e non come errore |

## 7. API

Formato JSON, errori `application/problem+json` (RFC 9457), paginazione `?page=&per_page=` con risposta `{ data, meta: { page, per_page, total } }`.

**Pubbliche** (filtrate per accesso e stato di pubblicazione):

| Metodo | Endpoint | Descrizione |
|---|---|---|
| GET | `/api/site` | Impostazioni pubbliche, menu, blocchi, utente corrente |
| GET | `/api/resolve?path=` | `{ type, data, meta, sidebar, visit }` per qualunque path pubblico (`sidebar`: colonna destra della pagina, P21; `visit`: token per P22), oppure `{ redirect: { location, status } }` (forma non canonica o regola di `redirects`), oppure problem+json 404, 401 (`login-required`) o 410. Gli altri parametri (`page`, `q`) sono quelli della pagina. `meta` contiene title, description, canonical e robots per la shell (§9.3) |
| GET | `/api/articles` | Filtri `category` (id, sottocategorie comprese), `tag` (slug), `featured`, `page` |
| GET | `/api/articles/{id}` | — |
| GET | `/api/visits` | Totale del sito e primi paesi (P22) |
| POST | `/api/visits` | Registra la visita di una pagina (`{ token }`, P22) e restituisce i contatori. Senza CSRF (§9.1) |
| GET | `/api/categories/{id}` | — |
| GET | `/api/tags/{slug}` | — |
| GET | `/api/albums` | Album pubblicati con copertina (`{ data }`) |
| GET | `/api/albums/{slug}` | — |
| GET | `/api/search?q=` | — |
| GET | `/api/contact/form-token` | Timestamp firmato per l'anti-spam |
| POST | `/api/contact` | Invio del form di contatto (CSRF + P16). Campi mancanti o consenso assente: 422; messaggi accettati, spam e invii oltre il rate limit: sempre 202 con lo stesso messaggio. Lo spam viene salvato con `status=spam`, gli invii oltre il rate limit vengono ignorati |
| GET | `/api/auth/csrf` | Token CSRF della sessione (necessario anche per il login) |
| POST | `/api/auth/login` | Username o email + password |
| POST | `/api/auth/logout` | — |
| GET | `/api/auth/me` | 401 se non autenticato |
| PUT | `/api/auth/password` | Cambio della propria password (A1, `must_change_password`) |
| POST | `/api/auth/password/forgot` | — |
| POST | `/api/auth/password/reset` | — |
| GET, POST | `/api/setup` | Setup del primo admin (S2); 404 quando non disponibile. Unico endpoint non-GET senza CSRF: è autenticato da `SETUP_TOKEN` e deve funzionare su DB vuoto |
| GET | `/api/health` | Stato dell'applicazione e raggiungibilità del database |
| GET | `/sitemap.xml`, `/robots.txt` | Generati dal backend |

**Admin** (ruolo `admin`, header `X-CSRF-Token`):

| Metodo | Endpoint |
|---|---|
| GET, POST | `/api/admin/{articles,categories,tags,menu-items,albums,blocks,users,redirects}` |
| GET, PUT, DELETE | `/api/admin/{risorsa}/{id}` (per gli articoli DELETE sposta nel cestino; `?permanent=1` elimina definitivamente un articolo già nel cestino) |
| POST | `/api/admin/articles/{id}/restore` (torna in bozza) |
| POST | `/api/admin/articles/{id}/duplicate` |
| PUT | `/api/admin/categories/tree` |
| PUT | `/api/admin/menu-items/tree` (riordino e spostamento in blocco) |
| POST | `/api/admin/tags/{id}/merge` |
| POST, GET | `/api/admin/media` (POST `multipart/form-data`: `file`, `alt`, `album_id` facoltativo per aggiungere la foto in fondo a un album; GET con `q`, `unused=1` e `kind`) |
| GET, PUT, DELETE | `/api/admin/media/{id}` |
| PUT | `/api/admin/albums/{id}/photos` (elenco completo delle foto in ordine con le didascalie, e copertina; le immagini non elencate escono dall'album ma restano nella media library) |
| POST | `/api/admin/redirects/import` (corpo `text/csv` o JSON `{ csv }`) |
| GET | `/api/admin/not-found` |
| GET, PUT | `/api/admin/settings` (PUT parziale: solo le chiavi indicate) |
| GET | `/api/admin/audit-log` |
| GET | `/api/admin/contact-messages` (filtri `status` e `q`; senza `status` lo spam è escluso; `meta.new` = messaggi nuovi per il badge) |
| GET, PUT, DELETE | `/api/admin/contact-messages/{id}` |
| POST | `/api/admin/contact-messages/{id}/resend` (409 `no-recipient` o `mail-failed`) |
| GET | `/api/admin/visits` (contatori, paesi, totale del sito, A20) |
| POST | `/api/admin/visits/reset` (`{ subjects }` o `{ all: true }`) |
| GET | `/api/admin/system/migrations` |
| POST | `/api/admin/system/migrate` |
| POST | `/api/admin/system/media-variants` (varianti mancanti delle immagini, a lotti: `{ processed, remaining, failed }`, M4) |

Il contratto completo è `api/openapi.yaml` (OpenAPI 3.1). Da lì `npm run api:types` genera i tipi TypeScript del client (`web/src/shared/api-types.ts`; la CI verifica che il file sia aggiornato). I test di integrazione validano ogni risposta di successo contro lo schema e ogni errore come problem+json.

Gli elenchi admin di categorie, voci di menu e blocchi non sono paginati (`{ data }`): servono interi agli editor ad albero.

## 8. URL e routing

| Contenuto | Forma dell'URL |
|---|---|
| Voce di menu | `/<path della voce>` (es. `/moto/viaggi`) |
| Articolo raggiunto da una voce di categoria | `/<path voce categoria>/<slug articolo>`; se l'articolo è in una sottocategoria: `/<path voce categoria>/<path relativo della sottocategoria>/<slug articolo>` |
| Sottocategoria di una categoria con voce di menu | `/<path voce categoria>/<path relativo della sottocategoria>` |
| Articolo senza voce di menu | `/articolo/<id>-<slug>` (canonical) |
| Categoria senza voce di menu | `/categoria/<path categoria>` |
| Tag | `/tag/<slug>` |
| Indice degli album senza voce di menu | `/album` |
| Album senza voce di menu | `/album/<slug>` |
| Ricerca | `/cerca?q=` |
| Login | `/accedi` |
| Reimpostazione password (link dell'email) | `/accedi/reimposta?token=` |
| Contatti senza voce di menu | `/contatti` |

Regole:
- path tutti in minuscolo;
- niente slash finale (redirect 301 verso la forma senza);
- nessun `index.php` visibile.

**Installazione in sottocartella.** MyCms può stare sotto un prefisso (es. `/<cartella>/<sottocartella>`). Le forme della tabella sopra sono relative a quel prefisso:
- il prefisso si ricava a runtime dalla posizione di `index.php` (`SCRIPT_NAME`), senza configurazione, così lo stesso pacchetto funziona alla radice o in sottocartella;
- i path salvati nel DB (`categories.path`, `menu_items.path`, `redirects.source_path`/`target_path`, `not_found_log.path`) **non** includono il prefisso: il backend lo toglie in ingresso e lo aggiunge in uscita;
- la regola "tutto minuscolo" vale per la parte dopo il prefisso, che può contenere maiuscole;
- la build di Vite usa asset relativi, che la shell rende assoluti sotto il prefisso. Il prefisso arriva alla SPA nel meta `mycms-base` e lo usano il router e il client API;
- la shell dichiara `<base href="<prefisso>/">`: nei campi `*_html` immagini e link interni si salvano con URL relativi alla cartella di installazione (`media/2026/11/<uuid>/medium.jpg`, `moto/viaggi`), validi a qualunque profondità della pagina e dopo uno spostamento dell'installazione. Le API restituiscono gli URL delle immagini come gli altri (`/media/...`, senza prefisso) e, per l'editor, `html_src` nella forma relativa;
- `APP_URL` contiene il prefisso (es. `https://www.example.com/cartella/cms`) e serve per gli URL assoluti (canonical, sitemap, OG, email);
- la home è `<prefisso>/`. Dietro il proxy HTTPS il redirect di Apache (`DirectorySlash`) userebbe lo schema `http`: l'`.htaccess` lo disattiva (`DirectorySlash Off` con `RewriteOptions AllowNoSlash`) e la richiesta senza slash arriva a `index.php`, che risponde 301 con una `Location` relativa all'host. Tutti i redirect dell'applicazione usano `Location` relative, così il browser conserva lo schema.

**Canonical:** per ogni contenuto c'è un solo URL canonico (la voce di menu più specifica). Le altre forme rispondono con un 301 verso il canonico. Ordine: voce che punta al contenuto; per articoli e categorie, la voce della categoria o dell'antenato più vicino seguita dal path relativo; altrimenti la forma fissa. Si considerano solo le voci pubblicate (con tutti gli antenati pubblicati). Gli URL canonici si calcolano in un solo punto (`Application\Site\ContentIndex`).

**Risoluzione** (`GET /api/resolve`, poi lo ShellRenderer): (1) path non normalizzato (maiuscole, slash finale o doppi) → 301 alla forma normalizzata; (2) regole di `redirects` (P14: quelle con query string vincono su quella senza, e tra loro vince quella con più parametri); (3) forme fisse o voce di menu con il prefisso più lungo; (4) path diverso dal canonico → 301; (5) altrimenti 404, registrato in `not_found_log`. Menu e categorie vengono dalla cache dei contenuti, quindi per un articolo bastano le query su redirect, articolo e tag.

**Visibilità:** un articolo è visibile se pubblicato con data raggiunta e se la sua categoria e tutti gli antenati sono pubblicati. L'accesso effettivo è il più restrittivo tra articolo e categorie; un contenuto `registered` richiesto da un ospite dà 401.

## 9. Requisiti non funzionali

### 9.1 Sicurezza

La verifica punto per punto è in [05-checklist-sicurezza.md](05-checklist-sicurezza.md).

- **Sessione:**
  - gestita dall'applicazione (middleware PSR-15, non `ext/session`) e salvata su DB: nel DB c'è solo l'hash SHA-256 del valore del cookie;
  - id sconosciuti o scaduti non vengono mai adottati (equivalente di `use_strict_mode=1`); i visitatori anonimi senza dati in sessione non creano righe né cookie;
  - cookie `HttpOnly`, `Secure` (secondo lo schema rilevato dal proxy), `SameSite=Lax`, nome personalizzato;
  - nuovo id di sessione e nuovo token CSRF al login e al cambio password;
  - cookie con `Path` uguale alla cartella di installazione;
  - scadenza per inattività di 2 h e assoluta di 7 giorni.
- **CSRF:** token per sessione, richiesto su ogni metodo non-GET delle API (header `X-CSRF-Token`). Il login richiede un token ottenuto da `GET /api/auth/csrf`. Eccezioni: `POST /api/setup` (§7) e `POST /api/visits` (P22), che non agisce per conto di un utente (così i visitatori anonimi non ricevono sessioni né cookie), accetta solo token firmati dal server e conta solo le richieste dallo stesso sito.
- **Password:**
  - `password_hash()` con `PASSWORD_ARGON2ID` se disponibile, altrimenti `PASSWORD_BCRYPT`;
  - lunghezza minima 12;
  - controllo contro una lista di password comuni.
- **Rate limit del login:**
  - massimo 5 tentativi ogni 15 minuti per IP+username e 20 per IP;
  - basato su `login_attempts`;
  - l'IP reale si ricava dal Trusted Proxy.
- **Token di reset:** 32 byte casuali, salvati solo come hash, validi 1 h, monouso; un nuovo reset invalida gli altri token e chiude le sessioni dell'utente. Con 3 token ancora validi non si inviano altre email. La risposta non rivela se l'email è registrata, né con il contenuto né con i tempi: ogni richiesta dura almeno 1,5 s e l'email parte dopo la risposta dove la SAPI lo permette (`fastcgi_finish_request`). Al massimo 5 richieste ogni 15 minuti per IP (429 con `Retry-After`), registrate in `login_attempts` senza contare tra i login falliti.
- **HTML:**
  - HTMLPurifier su ogni campo `*_html` al salvataggio (se si cambiano gli elementi ammessi va incrementata `HTML.DefinitionRev`);
  - consentiti `<iframe>` solo con `src` https verso host in `content.iframe_hosts`;
  - consentiti `<audio>` e `<video>` solo con file della media library o `src` https verso host in `content.media_hosts`; un host non ammesso dà 422 con un messaggio esplicito invece di sparire;
  - vietati `<script>`, `<object>`, `<embed>`, `on*` e `javascript:`.
- **Header HTTP:**
  - `Content-Security-Policy` (script solo dallo stesso dominio, `frame-src` da `content.iframe_hosts`, `img-src 'self' data:` + `content.image_hosts`, `media-src 'self'` + `content.media_hosts`). Anche HTMLPurifier rifiuta `<img>` esterne con host fuori allowlist;
  - `X-Content-Type-Options: nosniff`;
  - `Referrer-Policy: strict-origin-when-cross-origin`;
  - `X-Frame-Options: DENY` / `frame-ancestors 'none'`;
  - `Strict-Transport-Security` **senza** `includeSubDomains`: il dominio ospita anche altri contenuti.
  - `mod_headers` non è disponibile sull'hosting: tutti gli header vengono impostati da PHP, nelle risposte di `index.php`.
- **Configurazione PHP** imposta dal bootstrap e da `.user.ini`:
  - `display_errors=0`, `log_errors=1`, `error_log` su file in storage;
  - `expose_php=0`;
  - `session.use_strict_mode=1`, `session.cookie_httponly=1`.
- **Database:** PDO con `ATTR_EMULATE_PREPARES=false`, `ERRMODE_EXCEPTION` e solo query parametrizzate. Le transazioni annullate da MySQL per deadlock o timeout dei lock (richieste admin concorrenti, come i due upload in parallelo di M2) vengono ripetute fino a 3 volte. Utente DB con i soli privilegi DML + DDL sul proprio schema.
- **Segreti:** solo in `.env`. `APP_KEY` (32 byte) per le firme.
- **Dipendenze:** `composer audit` e `npm audit` in CI, Dependabot attivo.

### 9.2 Prestazioni

- **TTFB** della shell < 300 ms, al massimo 4 query per la risoluzione di un path (verificato da un test per gli articoli). Gli elenchi paginati (blog di categoria, tag, ricerca) aggiungono il conteggio e la pagina.
- **Frontend:**
  - JS iniziale del sito pubblico < 150 KB gzip;
  - admin in un chunk separato, così come il player audio/video (Video.js, P19) e i suoi pacchetti di lingua (si carica solo quello della pagina);
  - font self-hosted (Inter).
- **Cache HTTP:**
  - asset con hash nel nome → `Cache-Control: public, max-age=31536000, immutable`;
  - media → 1 anno (le cartelle hanno un UUID: un file non cambia mai);
  - senza `mod_headers` la cache dei file statici si imposta con `mod_expires`, tramite `ExpiresByType`/`ExpiresDefault` negli `.htaccess` di `assets/` (1 anno) e `media/` (1 anno); `immutable` non è ottenibile senza `mod_headers`;
  - API pubbliche → `ETag` debole + 304 su `If-None-Match`; `public, max-age=60` per gli ospiti, `private, max-age=60` con `Vary: Cookie` per gli utenti con sessione (`HttpCacheMiddleware`); nel confronto si ignorano i suffissi `-gzip` e `-br` che la compressione di Apache aggiunge all'ETag;
  - API admin → `no-store`.
- **Compressione:** HTML, CSS e JavaScript sono compressi dal server; `.htaccess` aggiunge con `mod_deflate` JSON (anche `problem+json`) e SVG.
- **Immagini nei contenuti:** in uscita (risoluzione, API pubbliche e `<noscript>`, non al salvataggio) ogni `<img>` della media library nei campi HTML riceve `width` e `height` della variante usata (rispettando quelle scelte nell'editor), `srcset` con le varianti WebP e `sizes` sulla colonna di lettura (44rem) e, se `alt` è vuoto, il testo alternativo del media (`Application\Media\MediaImages`). I dati dei media vengono dalla cache dei contenuti: a cache calda nessuna query in più.
- **Prima slide:** la shell della home la precarica (`<link rel="preload" as="image" imagesrcset imagesizes fetchpriority="high">`, WebP).
- **Cache applicativa** su file (`storage/cache`) per menu, categorie, impostazioni, blocchi, slide della home, dati delle immagini e "ultimi articoli" (questi ultimi per 5 minuti, o fino alla prossima pubblicazione programmata, distinti tra ospiti e registrati), svuotata dopo ogni modifica admin ai contenuti (dopo il commit), dopo l'applicazione delle migrazioni e comunque dopo un giorno dalla manutenzione. Ogni file porta un numero di formato (`ContentCache::FORMAT`, da incrementare quando cambia la forma di un valore in cache): i file scritti da un'altra versione vengono ignorati e ricalcolati, così un aggiornamento non legge mai la cache della versione precedente.
- **Lighthouse** (mobile) ≥ 90 per Performance, Accessibilità, Best Practices e SEO su home, articolo e album. Va misurato con i file copiati in un container (il bind mount di Docker su Windows è lento) e dietro un proxy HTTPS; al rilascio dell'MVP: 100 in tutte le categorie.

### 9.3 SEO

- **Shell server-side** (`Http\Action\ShellAction`): stesso index.html della build, con stato iniziale in `<script id="__INITIAL__">` (`{ path, status, site, page }`, così il primo rendering non chiama le API), CSP con le allowlist di §9.1, `X-Robots-Tag: noindex` sulle pagine noindex, status 404/401/410 per gli errori e:
  - `<title>`;
  - `meta description` (campo dedicato, altrimenti un estratto di 160 caratteri);
  - `link rel=canonical`;
  - Open Graph e Twitter Card. Immagine: la prima del contenuto, altrimenti la copertina dell'album, altrimenti la prima slide della home, scartando quelle non della media library o con lato lungo < 600 px; con `og:image:width`, `og:image:height`, `og:image:alt`. Senza un'immagine adatta, `twitter:card` è `summary`;
  - `article:published_time` e `article:modified_time` sugli articoli;
  - dati strutturati JSON-LD (`<script type="application/ld+json">`, blocchi di dati che la CSP non blocca): `WebSite` con `SearchAction` in home, `Article` sugli articoli (non su quelli usati come pagine, P6) e `BreadcrumbList` dalla catena di voci di menu o categorie. Niente dati strutturati né date sui contenuti riservati;
  - `<noscript>` con titolo e testo del contenuto;
  - `lang="it"`.
- `sitemap.xml` generata con tutti i contenuti pubblici e `lastmod`. Il `lastmod` di una categoria è il più recente tra la sua modifica e quella degli articoli che contiene (sottocategorie comprese); le categorie che nessuna voce di menu raggiunge, direttamente o tramite un antenato, sono escluse.
- `robots.txt` che esclude `/admin`, `/api`, `/accedi`, `/cerca`, `/setup`. I crawler leggono `robots.txt` solo alla radice del dominio: con l'installazione in sottocartella le stesse esclusioni si ottengono con `X-Robots-Tag: noindex` / `<meta name="robots">`, sempre emessi. La sitemap si registra in Search Console.
- Contenuti `registered` esclusi da sitemap e ricerca pubblica, con `noindex`.

### 9.4 Accessibilità

- WCAG 2.1 AA:
  - landmark;
  - focus visibile;
  - contrasto (token di colore in `web/src/shared/global.css`, tema chiaro e scuro): testo almeno 4,5:1, bordi dei campi e indicatore della voce di menu attiva almeno 3:1;
  - `alt` obbligatorio nella media library (con avviso se manca);
  - lightbox e menu utilizzabili da tastiera;
  - `prefers-reduced-motion` rispettato dallo slideshow, dall'header compatto e dalla barra di caricamento;
  - navigazione: andando avanti (anche solo cambiando `?page=`) la pagina torna in cima e il focus va al contenuto; con Indietro si ripristina la posizione. Durante il caricamento resta visibile la pagina precedente, con `aria-busy` e una barra di avanzamento;
  - errori imprevisti: messaggio con il pulsante «Ricarica» (dopo un deploy, un chunk non più disponibile ricarica la pagina una volta da solo).

### 9.5 Logging e operatività

- Monolog su file a rotazione giornaliera (`storage/logs`), con 14 giorni di conservazione.
- Gli errori 5xx restituiscono un problem+json generico, con un `trace_id` riportato nel log.
- **Manutenzione senza cron**, eseguita al più una volta l'ora in coda a una richiesta (o con `bin/mycms maintenance:run`):
  - pulizia di sessioni, `login_attempts` e token scaduti;
  - eliminazione delle voci di `not_found_log` non viste da 90 giorni;
  - eliminazione delle righe di `visit_log` dei giorni precedenti a ieri (P22);
  - eliminazione dei messaggi di contatto più vecchi di `contact.retention_months` (A16);
  - pulizia della cache.
- `bin/mycms backup:db` produce un dump SQL dello schema (uso locale o via CI).

Procedure operative (backup, aggiornamenti, controlli periodici) in [04-operativita.md](04-operativita.md).

## 10. Configurazione (`.env`)

I commenti vanno su righe proprie: Docker Compose interpreta `CHIAVE=   # commento` come valore.

```
APP_ENV=production|development|test
APP_URL=https://www.example.com        # con l'eventuale sottocartella, senza slash finale
APP_KEY=
APP_TIMEZONE=Europe/Rome
DB_HOST=
DB_PORT=3306
DB_NAME=
DB_USER=
DB_PASSWORD=
TRUSTED_PROXIES=127.0.0.0/8
SESSION_NAME=mycms_sid
MAIL_FROM=
MAIL_FROM_NAME=MyCms
MAIL_TRANSPORT=mail|smtp
SMTP_HOST= SMTP_PORT= SMTP_USER= SMTP_PASSWORD=
SETUP_TOKEN=
DB_TEST_NAME=        # solo sviluppo/CI; default <DB_NAME>_test, deve terminare con _test
STORAGE_PATH=        # assoluto; default storage/ accanto ad app/ e a .env (un valore relativo viene ignorato)
MEDIA_PATH=          # default <public>/media
```

## 11. Sviluppo locale e qualità

Comandi in [README.md](../README.md).

- **Docker Compose:**
  - `php:8.4-apache` con `mod_rewrite`, `mod_expires` e le stesse estensioni della produzione (§3), senza `mod_headers`, Imagick né APCu (in sviluppo PHP gira come modulo Apache; i default insicuri dell'hosting e OPcache spento sono riprodotti dalla prova d'installazione, §12);
  - `mysql:8.0`;
  - `node:22` (Vite dev server con proxy `/api`, che aggiunge gli header `X-Forwarded-*`);
  - `mailpit`.
- **Seed:** `bin/mycms seed:demo [--fresh]` crea categorie su 2 livelli, circa 30 articoli (con tabelle, immagini e iframe consentiti), tag, menu con tutti i tipi di voce, 3 album con 20 foto generate, un file audio generato (usato nel testo e nella colonna destra di un articolo), blocchi (compreso il contatore visite) e impostazioni (con le slide della home), e l'utente registrato `socio` (password nota, solo sviluppo).
- **Test backend:**
  - unit (dominio, sanitizer, generazione di slug e path);
  - integrazione su un DB MySQL reale ricreato dalle migrazioni (repository, API, permessi, CSRF, rate limit, upload), con validazione di ogni risposta contro `api/openapi.yaml`.
- **Test frontend:** componenti (editor, albero del menu, lightbox, coda di upload).
- **E2E (Playwright)**, sulla build servita da Apache, sia alla radice sia in sottocartella:
  - navigazione da menu, articolo, album con lightbox, ricerca;
  - login nell'area riservata;
  - ciclo completo di articolo con immagine, album con upload e menu nel pannello;
  - redirect 301;
  - 404 registrato.
  La CI crea l'admin e carica il seed prima degli E2E. Il setup del primo admin è coperto dalla prova d'installazione (§12).
- **CI** (`ci.yml`) a ogni PR e su `main`, e richiamata da `release.yml` prima di ogni rilascio:
  - lint;
  - PHPStan;
  - test PHP con servizio MySQL;
  - test JS e tipi generati aggiornati;
  - build;
  - E2E sulla build;
  - prova d'installazione da zero e prova di aggiornamento dall'ultima release (§12);
  - `composer audit` / `npm audit`.

## 12. Build e deploy

1. La CI, su tag `v*` (`.github/workflows/release.yml`, script `tools/package/build.sh`), dopo aver superato tutti i controlli di `ci.yml`, produce `mycms-<versione>.zip` e il suo `.sha256`, con la cartella `mycms-<versione>/`:
   - `public/`: `index.php`, `.htaccess`, `.user.ini`, `assets/` della build Vite, `index.html`, `favicon.svg`;
   - `app/`: `src/`, `config/`, `migrations/`, `resources/` (con il database dei paesi DB-IP Lite, scaricato dalla CI con `tools/geoip/download.sh`), `bin/`, `vendor/` installato con `--no-dev --optimize-autoloader --classmap-authoritative`, senza `composer.*`; `.htaccess` `Require all denied`;
   - `storage/`: vuoto, con `.htaccess` `Require all denied`;
   - `env.example`, `INSTALLAZIONE.md` (copia di `docs/03-installazione.md`), `VERSION`.
   Prima di pubblicarlo, la CI lo installa da zero con `tools/staging/prova-installazione.sh`: hosting simulato (Apache + PHP con i default dell'hosting e OPcache spento), layout alternativo in sottocartella, DB e utente nuovi, HTTPS terminato da un proxy, primo admin dal form `/setup`, primi contenuti con un upload, smoke test, log senza errori. Lo stesso job gira a ogni push (`ci.yml`). È l'unico test che copre il percorso "prima del setup", su DB vuoto. Con `--da <zip precedente>` lo stesso script prova l'aggiornamento come da guida: installa l'ultima release pubblicata con i suoi contenuti (e la sua cache in `storage/`), carica sopra il nuovo pacchetto senza toccare `.env`, `media/` e `storage/`, verifica il 503 «in aggiornamento» e il pannello raggiungibile, applica le migrazioni da Sistema e ripete lo smoke test (in `ci.yml` e `release.yml`, dopo l'installazione da zero).
2. **Layout sul server.** Sull'hosting attuale si usa il layout **alternativo**: la cartella superiore a `htdocs` non è scrivibile. Preferito, dove possibile:
   ```
   /home/<account>/<dominio>/mycms/        → app/ + storage/
   /home/<account>/<dominio>/htdocs/       → public/ + media/
   ```
   Alternativa se la cartella superiore non è scrivibile (caso attuale): tutto dentro la cartella di installazione (`htdocs/` o una sua sottocartella), con `app/` (che contiene `vendor/`), `storage/` e `.env` protetti da `.htaccess` (`Require all denied`); lo smoke test verifica il 403 su quei percorsi. `index.php` trova `app/` accanto a sé.
3. **Upload via SFTP o FTPS.** Con `tools/deploy/deploy.sh` (lftp) oppure a mano. Lo script carica prima `app/` (sostituita per intero), poi i nuovi `assets/` accanto ai vecchi, poi `index.php`/`index.html`/`.htaccess`, e solo alla fine elimina gli `assets/` della versione precedente. `.env`, `media/` e il contenuto di `storage/` non vengono mai toccati.
   Finché il DB è vuoto (prima del setup) la shell serve `/setup` senza leggere il database e rimanda ogni altra pagina lì con un 302. Errori di configurazione con messaggi espliciti: database irraggiungibile o `DB_*` vuoti → 503 `database-unavailable` (pagina HTML o problem+json, dettagli di PDO solo nel log); `.env` con un errore di sintassi → 500 in testo semplice con riga e nome della variabile, mai il valore.
4. Dopo l'upload: `POST /api/admin/system/migrate` (Pannello → Sistema), oppure la CLI in locale puntata al DB remoto, se raggiungibile. Fino ad allora, se la versione ha migrazioni nuove, il sito risponde 503 «Sito in aggiornamento» e il pannello mostra l'avviso (S3); l'applicazione delle migrazioni svuota la cache dei contenuti.
5. **Rollback:** si ricarica lo zip della versione precedente. Le migrazioni devono essere **solo additive** all'interno della stessa major.
6. **Smoke test post-deploy** (`e2e/smoke`, `SMOKE_URL=<APP_URL> npm run smoke`, solo letture): home, articolo e album trovati con le API pubbliche, login del sito e del pannello, 404, header di sicurezza (HSTS in HTTPS, niente `X-Powered-By`), 403/404 su `app/`, `storage/`, `.env` e gli altri file non pubblici, sitemap, robots, redirect facoltativo (`SMOKE_REDIRECT_FROM`).

Procedura passo passo in [03-installazione.md](03-installazione.md).

## 13. Sviluppi futuri (non previsti)

- Feed RSS/Atom del sito e widget feed esterni.
- Bozze con anteprima condivisibile, pubblicazione programmata, cronologia delle revisioni.
- Commenti.
- Multilingua.
- Ruoli editor/autore, 2FA.
- Statistiche di visita avanzate (andamento nel tempo, provenienza dei visitatori, pagine di uscita).
- Moduli tematici su misura (es. diario di osservazioni, logbook radio).
