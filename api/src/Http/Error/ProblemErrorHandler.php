<?php

declare(strict_types=1);

namespace MyCms\Http\Error;

use MyCms\Application\Exception\ApiException;
use MyCms\Http\BasePath;
use MyCms\Infrastructure\Database\DatabaseUnavailableException;
use MyCms\Infrastructure\Database\Migrator;
use MyCms\Infrastructure\Logging\RequestContext;
use PDOException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Slim\Exception\HttpException;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Interfaces\ErrorHandlerInterface;
use Throwable;

/**
 * Converte le eccezioni in risposte application/problem+json (RFC 9457, §7).
 *
 * Gli errori imprevisti diventano un 500 generico con un trace_id, che si ritrova nel log
 * insieme ai dettagli (§9.5). I dettagli tecnici compaiono nella risposta solo fuori produzione.
 */
final readonly class ProblemErrorHandler implements ErrorHandlerInterface
{
    private const TITLES = [
        400 => 'Richiesta non valida',
        401 => 'Autenticazione richiesta',
        403 => 'Accesso negato',
        404 => 'Risorsa non trovata',
        405 => 'Metodo non consentito',
        409 => 'Operazione non consentita',
        413 => 'Richiesta troppo grande',
        422 => 'Dati non validi',
        429 => 'Troppi tentativi',
        500 => 'Errore interno',
        503 => 'Servizio non disponibile',
    ];

    public function __construct(
        private ResponseFactoryInterface $responses,
        private LoggerInterface $logger,
        private RequestContext $context,
        private BasePath $basePath,
        private Migrator $migrator,
    ) {}

    public function __invoke(
        ServerRequestInterface $request,
        Throwable $exception,
        bool $displayErrorDetails,
        bool $logErrors,
        bool $logErrorDetails,
    ): ResponseInterface {
        $headers = [];
        if ($exception instanceof ApiException) {
            $status = $exception->status;
            $problem = ['type' => 'urn:mycms:problem:' . $exception->type, 'title' => $exception->title, 'status' => $status];
            if ($exception->detail !== '') {
                $problem['detail'] = $exception->detail;
            }
            $problem += $exception->extra;
            $headers = $exception->headers;
        } elseif ($exception instanceof HttpException) {
            $status = $exception->getCode();
            $problem = ['type' => 'about:blank', 'title' => self::TITLES[$status] ?? $exception->getTitle(), 'status' => $status];
            if ($exception instanceof HttpMethodNotAllowedException) {
                $headers['Allow'] = implode(', ', $exception->getAllowedMethods());
            }
        } elseif ($exception instanceof DatabaseUnavailableException) {
            // Configurazione sbagliata o database giù: messaggio utile, dettagli di PDO solo nel log.
            $status = 503;
            $problem = [
                'type' => 'urn:mycms:problem:database-unavailable',
                'title' => 'Database non raggiungibile',
                'status' => 503,
                'detail' => 'Il sito non riesce a collegarsi al database: riprova tra qualche minuto. '
                    . "Per l'amministratore: controlla DB_HOST, DB_PORT, DB_NAME, DB_USER e DB_PASSWORD nel file .env, "
                    . 'poi il log in storage/logs con il codice trace_id.',
                'trace_id' => $this->context->traceId,
            ];
            $headers['Retry-After'] = '60';
        } elseif ($exception instanceof PDOException && $this->migrationsPending()) {
            // Zip di una nuova versione caricato, migrazioni non ancora applicate: il codice cerca
            // tabelle o colonne che non esistono ancora. Non è un guasto, è un aggiornamento a metà.
            $status = 503;
            $problem = [
                'type' => 'urn:mycms:problem:migrations-pending',
                'title' => 'Sito in aggiornamento',
                'status' => 503,
                'detail' => 'Il sito è in aggiornamento: riprova tra qualche minuto. '
                    . "Per l'amministratore: apri il pannello (/admin) → Sistema → «Applica le migrazioni».",
                'trace_id' => $this->context->traceId,
            ];
            $headers['Retry-After'] = '300';
        } else {
            $status = 500;
            $problem = [
                'type' => 'about:blank',
                'title' => self::TITLES[500],
                'status' => 500,
                'detail' => 'Si è verificato un errore imprevisto. Se il problema persiste, comunica il codice trace_id.',
                'trace_id' => $this->context->traceId,
            ];
            if ($displayErrorDetails) {
                $problem['exception'] = $exception::class . ': ' . $exception->getMessage() . ' @ ' . $exception->getFile() . ':' . $exception->getLine();
            }
        }

        if ($status >= 500) {
            // Le migrazioni in sospeso sono uno stato atteso durante un aggiornamento: avviso, non errore.
            $level = ($problem['type'] ?? '') === 'urn:mycms:problem:migrations-pending' ? 'warning' : 'error';
            $this->logger->log($level, $exception->getMessage(), [
                'exception' => $exception,
                'method' => $request->getMethod(),
                'path' => $request->getUri()->getPath(),
            ]);
        }

        $response = $this->responses->createResponse($status);
        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        $path = $this->basePath->strip($request->getUri()->getPath());
        if ($path !== '/api' && !str_starts_with($path, '/api/')) {
            // Path del sito: pagina HTML minima (la shell gestisce 404 e 401 da sé).
            $response->getBody()->write(\sprintf(
                '<!doctype html><html lang="it"><head><meta charset="utf-8"><title>%1$s</title></head><body><h1>%1$s</h1>%3$s%2$s</body></html>',
                htmlspecialchars((string) $problem['title'], ENT_QUOTES, 'UTF-8'),
                isset($problem['trace_id']) ? '<p>Codice: ' . htmlspecialchars((string) $problem['trace_id'], ENT_QUOTES, 'UTF-8') . '</p>' : '',
                $status === 503 && isset($problem['detail']) ? '<p>' . htmlspecialchars((string) $problem['detail'], ENT_QUOTES, 'UTF-8') . '</p>' : '',
            ));

            return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
        }

        $response->getBody()->write(json_encode($problem, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/problem+json');
    }

    /** Solo dopo un errore SQL: se anche questa verifica fallisce resta il 500 generico. */
    private function migrationsPending(): bool
    {
        try {
            return $this->migrator->isInstalled() && $this->migrator->hasPending();
        } catch (Throwable) {
            return false;
        }
    }
}
