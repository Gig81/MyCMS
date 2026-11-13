<?php

declare(strict_types=1);

namespace MyCms\Tests\Support;

/**
 * Base dei test sui contenuti: crea i dati tramite le API admin (come farebbe il pannello), così
 * ogni test esercita anche validazione, sanitizzazione e invalidazione della cache.
 */
abstract class ContentTestCase extends IntegrationTestCase
{
    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    protected function createCategory(string $title, ?int $parentId = null, array $extra = []): array
    {
        return $this->request('POST', '/api/admin/categories', ['title' => $title, 'parent_id' => $parentId] + $extra)
            ->assertStatus(201)->json();
    }

    /**
     * Articolo pubblicato (con data nel passato rispetto al clock dei test), salvo diversa indicazione.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    protected function createArticle(string $title, int $categoryId, array $extra = []): array
    {
        return $this->request('POST', '/api/admin/articles', $extra + [
            'title' => $title,
            'category_id' => $categoryId,
            'intro_html' => "<p>Introduzione di {$title}.</p>",
            'body_html' => "<p>Corpo di {$title}.</p>",
            'status' => 'published',
            'published_at' => $this->clock->now()->modify('-1 hour')->format('Y-m-d\TH:i:s\Z'),
        ])->assertStatus(201)->json();
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    protected function createMenuItem(string $title, string $type, ?int $targetId = null, array $extra = []): array
    {
        return $this->request('POST', '/api/admin/menu-items', ['title' => $title, 'type' => $type, 'target_id' => $targetId] + $extra)
            ->assertStatus(201)->json();
    }

    /** Esce dall'area admin e continua come visitatore anonimo (nuovo cookie jar). */
    protected function asGuest(): void
    {
        $this->logout();
    }

    /**
     * @param array<string, string> $query
     */
    protected function resolve(string $path, array $query = []): TestResponse
    {
        return $this->request('GET', '/api/resolve?' . http_build_query(['path' => $path] + $query));
    }

    protected static function int(mixed $value): int
    {
        \PHPUnit\Framework\Assert::assertIsInt($value);

        return $value;
    }
}
