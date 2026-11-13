<?php

declare(strict_types=1);

namespace MyCms\Tests\Support;

use PHPUnit\Framework\Assert;
use Psr\Http\Message\ResponseInterface;

/**
 * Risposta di una richiesta di test, con accesso comodo al JSON.
 */
final readonly class TestResponse
{
    public function __construct(public ResponseInterface $response) {}

    public function status(): int
    {
        return $this->response->getStatusCode();
    }

    public function header(string $name): string
    {
        return $this->response->getHeaderLine($name);
    }

    /**
     * @return array<string, mixed>
     */
    public function json(): array
    {
        $data = json_decode((string) $this->response->getBody(), true);
        Assert::assertIsArray($data, 'Risposta non JSON: ' . $this->response->getBody());

        /** @var array<string, mixed> $data */
        return $data;
    }

    public function get(string $path): mixed
    {
        $value = $this->json();
        foreach (explode('.', $path) as $key) {
            if (!\is_array($value) || !\array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }

        return $value;
    }

    public function assertStatus(int $expected): self
    {
        Assert::assertSame($expected, $this->status(), 'Corpo della risposta: ' . $this->response->getBody());

        return $this;
    }

    public function assertProblem(int $status, string $type): self
    {
        $this->assertStatus($status);
        Assert::assertSame('application/problem+json', $this->header('Content-Type'));
        Assert::assertSame('urn:mycms:problem:' . $type, $this->get('type'));

        return $this;
    }
}
