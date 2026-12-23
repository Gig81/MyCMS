#!/usr/bin/env bash
# Prova d'installazione da zero (§12 di docs/01-specifiche.md): installa il pacchetto zip in un ambiente che
# riproduce l'hosting, seguendo i passi di docs/03-installazione.md, e verifica il risultato.
#
#   - Apache + PHP 8.4 con OPcache spento e i default "insicuri" dell'hosting (docker/php/php.ini);
#   - layout A in sottocartella: htdocs/cartella/cms con app/, storage/ e .env dentro;
#   - database e utente nuovi, privilegi su un solo schema;
#   - HTTPS terminato da un reverse proxy (Caddy con certificato interno): PHP vede solo HTTP;
#   - primo amministratore creato dal form /setup nel browser, poi SETUP_TOKEN svuotato;
#   - login, migrazioni, primi contenuti con un upload, smoke test (e2e/smoke) in HTTPS.
#
# Con --da <zip-precedente> prova invece l'aggiornamento (Guida §5): installa la versione precedente
# con i suoi contenuti (e la sua cache in storage/), carica sopra la nuova senza toccare .env, media/ e
# storage/, verifica che nel frattempo il sito risponda 503 "in aggiornamento" e il pannello si apra,
# applica le migrazioni dal pannello e ripete lo smoke test.
#
# Uso (dalla radice del repository, con `docker compose up` attivo per mysql e mailpit):
#   tools/package/build.sh 1.0.0           # oppure un pacchetto scaricato dalle release
#   tools/staging/prova-installazione.sh [build/mycms-1.0.0.zip] [--da mycms-0.9.0.zip]
# I container restano attivi per un controllo a mano (https://localhost:8443/cartella/cms);
# si rimuovono con: tools/staging/prova-installazione.sh --pulisci
set -euo pipefail
export MSYS_NO_PATHCONV=1 MSYS2_ARG_CONV_EXCL='*'

# Path nella forma che capisce docker anche su Windows (Git Bash: C:/...).
nativo() { (cd "$1" && (pwd -W 2>/dev/null || pwd)); }
ROOT="$(nativo "$(dirname "$0")/../..")"
COMPOSE=(docker compose -f "${ROOT}/docker-compose.yml")
APP=mycms-staging
TLS=mycms-staging-tls
PW=mycms-staging-pw
DB=mycms_staging
DBUSER=mycms_staging
INSTALL=/var/www/htdocs/cartella/cms
URL="https://${TLS}/cartella/cms"
PLAYWRIGHT_IMAGE="mcr.microsoft.com/playwright:v$(sed -n 's/.*"@playwright\/test": "[\^~]\{0,1\}\([0-9.]*\)".*/\1/p' "${ROOT}/e2e/package.json")-noble"

pulisci() { docker rm -f "${APP}" "${TLS}" "${PW}" >/dev/null 2>&1 || true; }
titolo() { printf '\n\033[1m== %s\033[0m\n' "$*"; }
casuale() { openssl rand -hex "$1"; }

if [[ "${1:-}" == "--pulisci" ]]; then
  pulisci
  "${COMPOSE[@]}" exec -T mysql mysql -uroot -proot-solo-sviluppo -e \
    "DROP DATABASE IF EXISTS ${DB}; DROP USER IF EXISTS '${DBUSER}'@'%';" 2>/dev/null
  echo "Ambiente di staging rimosso."
  exit 0
fi

ZIP=""
PREV=""
while [[ $# -gt 0 ]]; do
  case "$1" in
    --da) PREV="${2:-}"; shift 2 ;;
    *) ZIP="$1"; shift ;;
  esac
done
ZIP="${ZIP:-$(ls -t "${ROOT}"/build/mycms-*.zip 2>/dev/null | head -n 1)}"
[[ -f "${ZIP}" ]] || { echo "Pacchetto non trovato: esegui prima tools/package/build.sh" >&2; exit 1; }
if [[ -n "${PREV}" && ! -f "${PREV}" ]]; then
  echo "Pacchetto precedente non trovato: ${PREV}" >&2
  exit 1
fi
# Prima installazione: il pacchetto da provare, oppure quello precedente se si prova l'aggiornamento.
FIRST="${PREV:-${ZIP}}"
# Rete del progetto docker compose (quella di mysql e mailpit), qualunque sia il nome della cartella.
MYSQL_ID="$("${COMPOSE[@]}" ps -q mysql)"
[[ -n "${MYSQL_ID}" ]] || { echo "MySQL non è attivo: esegui prima docker compose up -d mysql mailpit" >&2; exit 1; }
NET="$(docker inspect -f '{{range $k, $v := .NetworkSettings.Networks}}{{$k}} {{end}}' "${MYSQL_ID}" | awk '{print $1}')"
docker image inspect mycms-php >/dev/null 2>&1 || docker build -q -t mycms-php "${ROOT}/docker/php" >/dev/null

DBPASS="$(casuale 16)"
SETUP_TOKEN="$(casuale 16)"
ADMIN_PASSWORD="Staging-$(casuale 8)"
APP_KEY="base64:$(openssl rand -base64 32)"
WORK="$(nativo "$(mktemp -d)")"
trap 'rm -rf "${WORK}"' EXIT

for pacchetto in ${PREV:+"${PREV}"} "${ZIP}"; do
  titolo "Pacchetto $(basename "${pacchetto}")"
  if [[ -f "${pacchetto}.sha256" ]]; then
    ( cd "$(dirname "${pacchetto}")" && sha256sum -c "$(basename "${pacchetto}").sha256" )
  fi
done
pulisci

titolo "Guida §4.1: database vuoto e utente con privilegi su un solo schema"
for _ in $(seq 1 60); do
  "${COMPOSE[@]}" exec -T mysql mysqladmin ping -uroot -proot-solo-sviluppo --silent >/dev/null 2>&1 && break
  sleep 2
done
"${COMPOSE[@]}" exec -T mysql mysql -uroot -proot-solo-sviluppo 2>/dev/null <<SQL
DROP DATABASE IF EXISTS ${DB};
DROP USER IF EXISTS '${DBUSER}'@'%';
CREATE DATABASE ${DB} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER '${DBUSER}'@'%' IDENTIFIED BY '${DBPASS}';
GRANT ALL PRIVILEGES ON ${DB}.* TO '${DBUSER}'@'%';
SQL
echo "  database ${DB}, utente ${DBUSER}"

titolo "Hosting simulato: Apache + PHP 8.4, OPcache spento, sottocartella /cartella/cms"
cat > "${WORK}/vhost.conf" <<'APACHE'
<VirtualHost *:80>
    DocumentRoot /var/www/htdocs
    <Directory /var/www/htdocs>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog ${APACHE_LOG_DIR}/error.log
    CustomLog ${APACHE_LOG_DIR}/access.log combined
</VirtualHost>
APACHE
printf 'opcache.enable=0\n' > "${WORK}/zz-hosting.ini"
docker create -q --name "${APP}" --network "${NET}" mycms-php >/dev/null
docker cp -q "${WORK}/vhost.conf" "${APP}:/etc/apache2/sites-available/000-default.conf"
docker cp -q "${WORK}/zz-hosting.ini" "${APP}:/usr/local/etc/php/conf.d/zz-hosting.ini"
docker cp -q "${FIRST}" "${APP}:/tmp/pacchetto.zip"
[[ -z "${PREV}" ]] || docker cp -q "${ZIP}" "${APP}:/tmp/nuovo.zip"
docker start "${APP}" >/dev/null

titolo "Guida §4.2: contenuto di public/ più app/ e storage/ nella cartella di installazione (layout A)"
[[ -z "${PREV}" ]] || echo "  versione precedente: $(basename "${PREV}")"
docker exec "${APP}" sh -ec "
  unzip -q /tmp/pacchetto.zip -d /tmp/pacchetto
  src=\$(ls -d /tmp/pacchetto/mycms-*)
  mkdir -p ${INSTALL}
  cp -a \"\$src\"/public/. ${INSTALL}/
  cp -a \"\$src\"/app \"\$src\"/storage ${INSTALL}/
  cp \"\$src\"/env.example /tmp/env.example
  ls -A ${INSTALL} | tr '\n' ' '; echo"

titolo "Guida §4.3: .env da env.example"
docker exec "${APP}" sh -ec "
  sed -e 's|^APP_URL=.*|APP_URL=${URL}|' \
      -e 's|^APP_KEY=.*|APP_KEY=${APP_KEY}|' \
      -e 's|^DB_HOST=.*|DB_HOST=mysql|' \
      -e 's|^DB_NAME=.*|DB_NAME=${DB}|' \
      -e 's|^DB_USER=.*|DB_USER=${DBUSER}|' \
      -e 's|^DB_PASSWORD=.*|DB_PASSWORD=${DBPASS}|' \
      -e 's|^TRUSTED_PROXIES=.*|TRUSTED_PROXIES=127.0.0.0/8,172.16.0.0/12|' \
      -e 's|^MAIL_FROM=.*|MAIL_FROM=staging@example.com|' \
      -e 's|^MAIL_TRANSPORT=.*|MAIL_TRANSPORT=smtp|' \
      -e 's|^SMTP_HOST=.*|SMTP_HOST=mailpit|' \
      -e 's|^SMTP_PORT=.*|SMTP_PORT=1025|' \
      -e 's|^SETUP_TOKEN=.*|SETUP_TOKEN=${SETUP_TOKEN}|' \
      /tmp/env.example > ${INSTALL}/.env
  grep -c '=' ${INSTALL}/.env >/dev/null"
echo "  APP_URL=${URL}"

titolo "Guida §4.4: permessi (i file appartengono all'utente di PHP, come su CGI/FastCGI)"
docker exec "${APP}" chown -R www-data:www-data /var/www/htdocs
echo "  ok"

titolo "Reverse proxy HTTPS davanti all'hosting"
printf 'https://%s, https://localhost {\n\ttls internal\n\treverse_proxy %s:80\n}\n' "${TLS}" "${APP}" > "${WORK}/Caddyfile"
docker create -q --name "${TLS}" --network "${NET}" -p 8443:443 caddy:2 >/dev/null
docker cp -q "${WORK}/Caddyfile" "${TLS}:/etc/caddy/Caddyfile"
docker start "${TLS}" >/dev/null
echo "  ${URL} (dall'host: https://localhost:8443/cartella/cms)"

titolo "Browser (Playwright)"
docker run -d --name "${PW}" --network "${NET}" -w /e2e \
  -e STAGING_URL="${URL}" -e SETUP_TOKEN="${SETUP_TOKEN}" -e ADMIN_PASSWORD="${ADMIN_PASSWORD}" \
  -e SMOKE_URL="${URL}" -e SMOKE_INSECURE=1 -e CI=1 \
  "${PLAYWRIGHT_IMAGE}" sleep infinity >/dev/null
tar -C "${ROOT}/e2e" --exclude=node_modules --exclude=test-results --exclude=playwright-report -cf - . \
  | docker cp -q - "${PW}:/e2e"
docker cp -q "${ROOT}/tools/staging/primo-avvio.mjs" "${PW}:/e2e/primo-avvio.mjs"
docker exec "${PW}" npm ci --silent --no-audit --no-fund
for _ in $(seq 1 30); do
  docker exec "${PW}" curl -ksf -o /dev/null "${URL}/api/health" 2>/dev/null && break
  [[ "$(docker exec "${PW}" curl -ks -o /dev/null -w '%{http_code}' "${URL}/api/health")" == "503" ]] && break
  sleep 1
done
echo "  pronto"

titolo "Guida §4.5: primo amministratore da ${URL}/setup"
docker exec "${PW}" node primo-avvio.mjs setup

titolo "Guida §4.6: SETUP_TOKEN svuotato nel .env"
docker exec "${APP}" sed -i 's|^SETUP_TOKEN=.*|SETUP_TOKEN=|' "${INSTALL}/.env"
echo "  ok"

titolo "Guida §4.7–4.8: verifica e primi contenuti"
docker exec "${PW}" node primo-avvio.mjs contenuti

if [[ -n "${PREV}" ]]; then
  titolo "Guida §5.2: nuova versione caricata sopra la precedente (.env, media/ e storage/ intatti)"
  docker exec "${APP}" sh -ec "
    unzip -q /tmp/nuovo.zip -d /tmp/nuovo
    src=\$(ls -d /tmp/nuovo/mycms-*)
    rm -rf ${INSTALL}/assets ${INSTALL}/app/vendor
    cp -a \"\$src\"/public/. ${INSTALL}/
    cp -a \"\$src\"/app ${INSTALL}/
    chown -R www-data:www-data ${INSTALL}
    echo \"  cache della versione precedente: \$(ls ${INSTALL}/storage/cache | tr '\n' ' ')\""

  titolo "Guida §5.3: migrazioni dal pannello (nel frattempo il sito è «in aggiornamento»)"
  docker exec "${PW}" node primo-avvio.mjs aggiornamento
fi

titolo "Compressione ed ETag (§9.2): JSON compresso e 304 con l'ETag modificato da mod_deflate"
docker exec "${PW}" sh -ec '
  headers=$(curl -ksS -D - -o /dev/null -H "Accept-Encoding: gzip" "${SMOKE_URL}/api/site" | tr -d "\r")
  echo "$headers" | grep -qi "^content-encoding: gzip" || { echo "api/site non compresso" >&2; exit 1; }
  etag=$(echo "$headers" | sed -n "s/^[Ee][Tt][Aa][Gg]: //p")
  status=$(curl -ksS -o /dev/null -w "%{http_code}" -H "Accept-Encoding: gzip" -H "If-None-Match: ${etag}" "${SMOKE_URL}/api/site")
  [ "$status" = 304 ] || { echo "atteso 304 con If-None-Match ${etag}, ricevuto ${status}" >&2; exit 1; }
  echo "  gzip e 304 con ETag ${etag}"'

titolo "Guida §7: smoke test"
docker exec "${PW}" npm run smoke --silent

titolo "Log dell'applicazione"
if docker exec "${APP}" sh -c "cat ${INSTALL}/storage/logs/*.log 2>/dev/null" | grep -E '\.(ERROR|CRITICAL|ALERT|EMERGENCY):'; then
  echo "Errori nel log di MyCms" >&2
  exit 1
fi
echo "  nessun errore in storage/logs"

titolo "$([[ -n "${PREV}" ]] && echo "Aggiornamento da $(basename "${PREV}") riuscito" || echo "Installazione da zero riuscita")"
echo "  ${URL}  (dall'host: https://localhost:8443/cartella/cms/admin)"
echo "  amministratore: staging-admin / ${ADMIN_PASSWORD}"
echo "  rimozione: tools/staging/prova-installazione.sh --pulisci"
