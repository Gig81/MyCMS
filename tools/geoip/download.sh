#!/usr/bin/env bash
# Scarica il database dei paesi "IP to Country Lite" di DB-IP (https://db-ip.com, licenza CC BY 4.0)
# in api/resources/geoip/dbip-country-lite.mmdb, usato dal contatore visite (P22). Il file non è nel
# repository: lo scarica la CI prima di costruire il pacchetto (release.yml) e, in sviluppo, chi vuole
# vedere i paesi. DB-IP pubblica un file al mese: si prova il mese corrente, poi il precedente.
#
# Uso: bash tools/geoip/download.sh [cartella di destinazione]
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
DEST_DIR="${1:-${ROOT}/api/resources/geoip}"
DEST="${DEST_DIR}/dbip-country-lite.mmdb"
mkdir -p "${DEST_DIR}"

TMP="$(mktemp)"
trap 'rm -f "${TMP}"' EXIT

for offset in 0 1; do
  month="$(date -u -d "$(date -u +%Y-%m-15) -${offset} month" +%Y-%m 2>/dev/null || date -u -v-"${offset}"m +%Y-%m)"
  url="https://download.db-ip.com/free/dbip-country-lite-${month}.mmdb.gz"
  echo "Scarico ${url}"
  if curl -fsSL --retry 3 -o "${TMP}" "${url}"; then
    gunzip -c "${TMP}" > "${DEST}.tmp"
    mv "${DEST}.tmp" "${DEST}"
    echo "Database dei paesi aggiornato: ${DEST} ($(du -h "${DEST}" | cut -f1), ${month})"
    exit 0
  fi
done

echo "Download non riuscito: il contatore funziona comunque, senza i paesi." >&2
exit 1
