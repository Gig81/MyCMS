# api/: test PHP

I test di integrazione PHP girano su un MySQL reale ricreato dalle migrazioni (`<DB_NAME>_test`, creato dal container MySQL), non su SQLite né su mock del DB. Base: `tests/Support/IntegrationTestCase.php`, che passa ogni richiesta dall'intera app Slim con cookie jar, token CSRF automatico, `FrozenClock` (`$this->clock->advance()`) e `InMemoryMailer`. Rotte aggiunte in un test vanno registrate prima della prima richiesta (Slim mette in cache il dispatcher); le closure delle rotte non possono essere `static`.
