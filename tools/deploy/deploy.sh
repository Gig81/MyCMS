#!/usr/bin/env bash
# Deploy di un pacchetto mycms-<versione>.zip via SFTP/FTPS con lftp (§12), senza SSH sul server.
#
# Uso:
#   DEPLOY_URL=sftp://utente@host DEPLOY_PATH=/htdocs/cartella/cms \
#     tools/deploy/deploy.sh build/mycms-1.0.0.zip
# Variabili:
#   DEPLOY_URL        sftp://utente@host[:porta] oppure ftps://utente@host
#   DEPLOY_PASSWORD   password (se assente la chiede lftp; con sftp si può usare la chiave SSH)
#   DEPLOY_PATH       cartella di installazione, quella dell'URL pubblico (riceve il contenuto di public/)
#   DEPLOY_APP_PATH   cartella che contiene app/, storage/ e .env. Default: DEPLOY_PATH (layout A);
#                     per il layout B, es. /mycms
#   DEPLOY_DRY_RUN=1  mostra cosa farebbe senza modificare nulla
#
# Ordine pensato per ridurre la finestra di incoerenza durante il caricamento:
#   1. app/ (codice e vendor/ sostituiti per intero: i file rimossi nella nuova versione spariscono);
#   2. assets/ nuovi accanto ai vecchi (i nomi contengono un hash, nessun conflitto);
#   3. index.php, index.html, .htaccess, .user.ini, favicon.svg;
#   4. pulizia degli assets/ della versione precedente.
# Non tocca mai .env, media/ e il contenuto di storage/ (solo storage/.htaccess).
# Dopo il deploy: Pannello → Sistema → Applica le migrazioni, poi lo smoke test (INSTALLAZIONE.md §5, §7).
set -euo pipefail

ZIP="${1:-}"
fail() { echo "Errore: $*" >&2; exit 1; }

[[ -f "${ZIP}" ]] || fail "indica il pacchetto: tools/deploy/deploy.sh build/mycms-<versione>.zip"
[[ -n "${DEPLOY_URL:-}" ]] || fail "DEPLOY_URL non impostato (es. sftp://utente@host)"
[[ -n "${DEPLOY_PATH:-}" ]] || fail "DEPLOY_PATH non impostato (cartella di installazione sul server)"
command -v lftp >/dev/null || fail "lftp non trovato (apt install lftp / brew install lftp)"
command -v unzip >/dev/null || fail "unzip non trovato"

PUBLIC="${DEPLOY_PATH%/}"
APP="${DEPLOY_APP_PATH:-${PUBLIC}}"
APP="${APP%/}"
DRY=""
[[ "${DEPLOY_DRY_RUN:-}" == "1" ]] && DRY="--dry-run"

if [[ -f "${ZIP}.sha256" ]]; then
  ( cd "$(dirname "${ZIP}")" && sha256sum -c --quiet "$(basename "${ZIP}").sha256" ) || fail "checksum non valido"
fi

WORK="$(mktemp -d)"
trap 'rm -rf "${WORK}"' EXIT
unzip -q "${ZIP}" -d "${WORK}"
SRC="$(find "${WORK}" -mindepth 1 -maxdepth 1 -type d -name 'mycms-*' | head -n 1)"
[[ -d "${SRC}/public" && -d "${SRC}/app" ]] || fail "pacchetto non valido: mancano public/ o app/"
VERSION="$(cat "${SRC}/VERSION")"

echo "Deploy di MyCms ${VERSION} su ${DEPLOY_URL}"
echo "  public/ → ${PUBLIC}"
echo "  app/    → ${APP}/app"
[[ -n "${DRY}" ]] && echo "  (prova: nessuna modifica)"

OPEN=(open)
[[ -n "${DEPLOY_PASSWORD:-}" ]] && OPEN+=(--env-password)
export LFTP_PASSWORD="${DEPLOY_PASSWORD:-}"

# In modalità prova i put non vengono eseguiti: lftp non ha un --dry-run per put.
put() { if [[ -n "${DRY}" ]]; then echo "echo 'put $1 → $2'"; else echo "put -O '$2' '$1'"; fi; }

lftp <<LFTP
set cmd:fail-exit yes
set net:max-retries 3
set net:timeout 30
set sftp:auto-confirm yes
set ftp:ssl-force yes
set ftp:ssl-protect-data yes
${OPEN[*]} '${DEPLOY_URL}'

echo '[1/4] app/'
mkdir -p -f '${APP}/app' '${APP}/storage' '${PUBLIC}/assets'
mirror --reverse --delete --no-perms --parallel=4 ${DRY} '${SRC}/app' '${APP}/app'
$(put "${SRC}/storage/.htaccess" "${APP}/storage")

echo '[2/4] assets/ nuovi'
mirror --reverse --no-perms --parallel=4 ${DRY} '${SRC}/public/assets' '${PUBLIC}/assets'

echo '[3/4] front controller e shell'
$(put "${SRC}/public/.htaccess" "${PUBLIC}")
$(put "${SRC}/public/.user.ini" "${PUBLIC}")
$(put "${SRC}/public/favicon.svg" "${PUBLIC}")
$(put "${SRC}/public/index.php" "${PUBLIC}")
$(put "${SRC}/public/index.html" "${PUBLIC}")

echo '[4/4] pulizia degli assets/ precedenti'
mirror --reverse --delete --no-perms ${DRY} '${SRC}/public/assets' '${PUBLIC}/assets'
bye
LFTP

cat <<EOF

Caricato MyCms ${VERSION}. Ora:
  1. Pannello → Sistema → «Applica le migrazioni»;
  2. smoke test: cd e2e && SMOKE_URL=<APP_URL> npm run smoke
EOF
