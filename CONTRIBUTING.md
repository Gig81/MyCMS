# Contribuire a MyCms

## Flusso di lavoro

1. Partire da `main` aggiornato e creare un branch: `feat/<descrizione>`, `fix/<descrizione>`, `docs/<descrizione>`.
2. Fare commit piccoli, con messaggi nel formato [Conventional Commits](https://www.conventionalcommits.org/it/) (`feat:`, `fix:`, `docs:`, `refactor:`, `test:`, `chore:`).
3. Aprire una pull request verso `main` compilando il template.
4. La PR viene unita solo con la CI verde.

## Controlli prima della PR

Backend (`api/`):

```bash
composer lint        # PHP-CS-Fixer
composer analyse     # PHPStan livello 8
composer test        # PHPUnit
```

Frontend (`web/`):

```bash
npm run lint
npm run typecheck
npm test
```

## Regole

- Nessuna credenziale, chiave o dato reale nel repository: la configurazione va in `.env` (escluso da git), i valori di esempio in `.env.example`.
- Le migrazioni del database sono **solo additive** all'interno della stessa versione major.
- Ogni nuova funzionalità va accompagnata da test.
- Le modifiche di comportamento vanno riportate anche in `docs/` quando toccano le specifiche.
