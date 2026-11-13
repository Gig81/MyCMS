<?php

declare(strict_types=1);

namespace MyCms\Tests\Support;

use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;
use League\OpenAPIValidation\PSR7\PathFinder;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use PHPUnit\Framework\Assert;
use Psr\Http\Message\ResponseInterface;

/**
 * Verifica che le risposte reali rispettino api/openapi.yaml (§7): ogni risposta 2xx/3xx di un path
 * /api/* deve corrispondere a un'operazione documentata e al suo schema; ogni errore deve essere un
 * problem+json valido.
 */
final class OpenApiContract
{
    private static ?ResponseValidator $validator = null;

    /** Path registrati solo dai test, esclusi dal contratto. */
    private const TEST_ONLY_PATHS = ['/api/test-errore'];

    public static function assertResponse(string $method, string $path, ResponseInterface $response): void
    {
        $path = (string) parse_url($path, PHP_URL_PATH);
        if (!str_starts_with($path, '/api/') || \in_array($path, self::TEST_ONLY_PATHS, true)) {
            return;
        }
        $status = $response->getStatusCode();
        if ($status === 304) {
            return; // rivalidazione con ETag (HttpCacheMiddleware): vale per ogni GET, senza corpo
        }
        if ($status >= 400) {
            self::assertProblem($method, $path, $response);

            return;
        }

        $validator = self::validator();
        $operations = (new PathFinder($validator->getSchema(), $path, strtolower($method)))->search();
        Assert::assertNotEmpty($operations, "Operazione non documentata in openapi.yaml: {$method} {$path}");
        try {
            $validator->validate($operations[0], $response);
        } catch (ValidationFailed $e) {
            $details = [];
            for ($previous = $e; $previous !== null; $previous = $previous->getPrevious()) {
                $details[] = $previous->getMessage();
            }
            Assert::fail("Risposta {$status} di {$method} {$path} non conforme a openapi.yaml:\n- " . implode("\n- ", $details)
                . "\nCorpo: " . mb_substr((string) $response->getBody(), 0, 2000));
        }
    }

    private static function assertProblem(string $method, string $path, ResponseInterface $response): void
    {
        $context = "{$method} {$path} ({$response->getStatusCode()})";
        Assert::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'), "Errore non in problem+json: {$context}");
        $problem = json_decode((string) $response->getBody(), true);
        Assert::assertIsArray($problem, $context);
        Assert::assertIsString($problem['type'] ?? null, $context);
        Assert::assertIsString($problem['title'] ?? null, $context);
        Assert::assertSame($response->getStatusCode(), $problem['status'] ?? null, $context);
    }

    private static function validator(): ResponseValidator
    {
        return self::$validator ??= (new ValidatorBuilder())->fromYamlFile(\dirname(__DIR__, 2) . '/openapi.yaml')->getResponseValidator();
    }
}
