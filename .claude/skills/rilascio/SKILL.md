---
name: rilascio
description: Costruire il pacchetto zip di MyCms, provarne l'installazione da zero, fare il deploy via SFTP ed eseguire lo smoke test post-deploy. Usare per rilasci, deploy o problemi della prova d'installazione.
---

# Rilascio di MyCms

Comandi dalla radice del repo; la build di `web/` deve essere già in `api/public` (`docker compose exec node npm run build`).

```bash
docker compose exec -w /var/www/html php bash tools/package/build.sh 1.0.0   # → build/mycms-1.0.0.zip (+ .sha256)
tools/staging/prova-installazione.sh [zip] [--pulisci]   # installa lo zip da zero (layout A, sottocartella, HTTPS) + smoke
SMOKE_URL=https://... npm run smoke                      # in e2e/: smoke test non distruttivo post-deploy
tools/deploy/deploy.sh build/mycms-1.0.0.zip             # lftp, variabili DEPLOY_URL/DEPLOY_PATH/DEPLOY_APP_PATH
```

La CI (`ci.yml`) esegue anche il job della prova d'installazione; `release.yml` sui tag `v*` pubblica lo zip dopo la stessa prova. La prova d'installazione gira su un DB **vuoto**: è l'unico test che copre il percorso "prima del setup" (la shell su `/setup` non può leggere settings né sessioni).

Commit, tag e push li fa l'utente. Procedura per l'utente: `docs/03-installazione.md` §5; dettagli tecnici: `docs/01-specifiche.md` §12.
