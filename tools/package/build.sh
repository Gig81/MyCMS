#!/usr/bin/env bash
# Costruisce il pacchetto di deploy mycms-<versione>.zip (§12).
#
# Uso (dalla radice del repository, con la build di Vite già in api/public):
#   tools/package/build.sh [versione]
# In CI lo esegue .github/workflows/release.yml sui tag v*. In locale si può lanciare nel container PHP:
#   docker compose exec -w /var/www/html php bash tools/package/build.sh 1.0.0
#
# Contenuto dello zip (la cartella mycms-<versione>/):
#   public/   index.php, .htaccess, .user.ini, index.html, favicon.svg, assets/
#   app/      src/, config/, migrations/, resources/, bin/, vendor/ (senza dipendenze di sviluppo)
#   storage/  vuota, protetta da .htaccess
#   env.example, INSTALLAZIONE.md, VERSION
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
VERSION="${1:-$(git -C "$ROOT" describe --tags --always 2>/dev/null || echo dev)}"
VERSION="${VERSION#v}"
NAME="mycms-${VERSION}"
OUT="${ROOT}/build"
DIR="${OUT}/${NAME}"

fail() { echo "Errore: $*" >&2; exit 1; }

[[ -f "${ROOT}/api/public/index.html" && -d "${ROOT}/api/public/assets" ]] \
  || fail "manca la build del frontend: esegui prima 'npm run build' in web/."
command -v composer >/dev/null || fail "composer non trovato."
command -v php >/dev/null || fail "php non trovato."

echo "Pacchetto ${NAME}"
rm -rf "${DIR}" "${OUT}/${NAME}.zip" "${OUT}/${NAME}.zip.sha256"
mkdir -p "${DIR}/public" "${DIR}/app" "${DIR}/storage"

# --- public/: front controller e build del frontend (mai media/: resta sul server) ---------------
cp "${ROOT}/api/public/index.php" "${ROOT}/api/public/.htaccess" "${ROOT}/api/public/.user.ini" \
   "${ROOT}/api/public/index.html" "${DIR}/public/"
[[ -f "${ROOT}/api/public/favicon.svg" ]] && cp "${ROOT}/api/public/favicon.svg" "${DIR}/public/"
cp -R "${ROOT}/api/public/assets" "${DIR}/public/assets"

# --- app/: codice e dipendenze di produzione ----------------------------------------------------
for item in src config migrations resources bin composer.json composer.lock; do
  cp -R "${ROOT}/api/${item}" "${DIR}/app/"
done
COMPOSER_ALLOW_SUPERUSER=1 composer install --working-dir="${DIR}/app" --no-dev --no-interaction \
  --no-progress --prefer-dist --optimize-autoloader --classmap-authoritative --quiet
rm -f "${DIR}/app/composer.json" "${DIR}/app/composer.lock"

# --- cartelle non pubbliche: negate da Apache anche nel layout "tutto in htdocs" ----------------
DENY=$'# Cartella non pubblica di MyCms (§12): Apache non deve servire nulla da qui.\nRequire all denied\n'
printf '%s' "${DENY}" > "${DIR}/app/.htaccess"
printf '%s' "${DENY}" > "${DIR}/storage/.htaccess"

# --- documentazione e configurazione -------------------------------------------------------------
cp "${ROOT}/tools/package/env.example" "${DIR}/env.example"
cp "${ROOT}/docs/03-installazione.md" "${DIR}/INSTALLAZIONE.md"
echo "${VERSION}" > "${DIR}/VERSION"

# Nessun file di sviluppo nel pacchetto.
find "${DIR}" \( -name '.DS_Store' -o -name '*.test.*' -o -name '.gitkeep' \) -delete

php "${ROOT}/tools/package/zip.php" "${DIR}" "${OUT}/${NAME}.zip"
( cd "${OUT}" && sha256sum "${NAME}.zip" > "${NAME}.zip.sha256" )
echo "Creato build/${NAME}.zip ($(du -h "${OUT}/${NAME}.zip" | cut -f1))"
