# Database dei paesi (contatore visite, P22)

Qui va `dbip-country-lite.mmdb`, il database "IP to Country Lite" di [DB-IP](https://db-ip.com),
distribuito con licenza [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Non è nel
repository: lo scarica `tools/geoip/download.sh` (la CI lo fa prima di costruire il pacchetto).
L'attribuzione "IP Geolocation by DB-IP" compare nel pannello del contatore sul sito.

Senza il file il contatore funziona lo stesso, ma non registra i paesi.
