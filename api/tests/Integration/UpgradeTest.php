<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration;

use MyCms\Infrastructure\Cache\ContentCache;
use MyCms\Infrastructure\Database\ConnectionFactory;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Database\Migrator;
use MyCms\Tests\Support\IntegrationTestCase;
use Phinx\Config\Config as PhinxConfig;
use Phinx\Migration\Manager;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

/**
 * Aggiornamento senza SSH (docs/03 §5): zip della nuova versione caricato sopra la vecchia, poi
 * migrazioni dal pannello. In mezzo il codice nuovo gira sullo schema vecchio e con la cache scritta
 * dalla versione precedente: il sito deve rispondere 503 "in aggiornamento" e il pannello aprirsi.
 * Regressione di 1.2.0 (pannello in errore 500, quindi migrazioni non applicabili).
 */
final class UpgradeTest extends IntegrationTestCase
{
    /** Ultima migrazione di 1.1.x: lo schema da cui parte l'aggiornamento a 1.2. */
    private const PREVIOUS_SCHEMA = 20261112000001;

    protected function tearDown(): void
    {
        // Lo schema è condiviso tra i test: se un'asserzione fallisce a metà va comunque ripristinato.
        $migrator = $this->container()->get(Migrator::class);
        \assert($migrator instanceof Migrator);
        $migrator->migrate();
        parent::tearDown();
    }

    #[Test]
    public function conLeMigrazioniInSospesoIlSitoEInAggiornamentoEIlPannelloSiApre(): void
    {
        $this->createAdmin();
        $this->rollbackTo(self::PREVIOUS_SCHEMA);
        $this->writeCacheOfPreviousVersion();

        $page = $this->request('GET', '/')->assertStatus(503);
        self::assertStringContainsString('Sito in aggiornamento', (string) $page->response->getBody());
        self::assertSame('300', $page->header('Retry-After'));
        $this->request('GET', '/api/site')->assertProblem(503, 'migrations-pending');
        // Uno stato atteso durante l'aggiornamento: nel log è un avviso, non un errore.
        self::assertFalse($this->logs->hasErrorRecords());
        self::assertTrue($this->logs->hasWarningThatContains('sidebar'));

        $admin = $this->request('GET', '/admin')->assertStatus(200);
        self::assertStringContainsString('"app":"admin"', (string) $admin->response->getBody());
        self::assertStringContainsString('noindex', $admin->header('X-Robots-Tag'));

        $this->login('admin')->assertStatus(200);
        $status = $this->request('GET', '/api/admin/system/migrations')->assertStatus(200)->json();
        self::assertSame(['media_widgets_visits'], self::pendingNames($status));

        $applied = $this->request('POST', '/api/admin/system/migrate')->assertStatus(200);
        self::assertSame(['media_widgets_visits'], $applied->get('applied'));

        // Schema aggiornato e cache della versione precedente scartata: tutto torna a funzionare.
        $this->request('GET', '/')->assertStatus(200);
        $this->request('GET', '/api/site')->assertStatus(200);
        $this->request('GET', '/admin')->assertStatus(200);
    }

    #[Test]
    public function unaCacheScrittaDaUnAltraVersioneVieneIgnorata(): void
    {
        $this->writeCacheOfPreviousVersion();
        $cache = $this->container()->get(ContentCache::class);
        \assert($cache instanceof ContentCache);

        self::assertSame(['ricalcolato'], $cache->remember('blocks', static fn(): array => ['ricalcolato']));
        $stored = json_decode((string) file_get_contents($this->cacheFile('blocks')), true);
        self::assertSame(['f' => ContentCache::FORMAT, 'v' => ['ricalcolato']], $stored);
    }

    #[Test]
    public function senzaMigrazioniInSospesoUnErroreSqlRestaUn500(): void
    {
        $this->db()->pdo()->exec('ALTER TABLE menu_items RENAME COLUMN sidebar TO sidebar_rinominata');
        try {
            $this->request('GET', '/api/site')->assertStatus(500);
            self::assertTrue($this->logs->hasErrorRecords());
        } finally {
            $this->db()->pdo()->exec('ALTER TABLE menu_items RENAME COLUMN sidebar_rinominata TO sidebar');
        }
    }

    /** Come lo schema di una release precedente: le migrazioni successive annullate con Phinx. */
    private function rollbackTo(int $version): void
    {
        $db = $this->container()->get(Database::class);
        $connections = $this->container()->get(ConnectionFactory::class);
        \assert($db instanceof Database && $connections instanceof ConnectionFactory);
        $config = new PhinxConfig([
            'paths' => ['migrations' => $this->config->appRoot . '/migrations'],
            'environments' => [
                'default_migration_table' => 'phinxlog',
                'default_environment' => 'test',
                'test' => ['name' => $connections->databaseName(), 'connection' => $db->pdo()],
            ],
            'version_order' => 'creation',
        ]);
        (new Manager($config, new ArrayInput([]), new NullOutput()))->rollback('test', $version);
    }

    /** File di cache come li lascia 1.1.x: senza numero di formato, blocchi come lista di righe. */
    private function writeCacheOfPreviousVersion(): void
    {
        $dir = \dirname($this->cacheFile('blocks'));
        if (!is_dir($dir)) {
            mkdir($dir, 0o750, true);
        }
        file_put_contents($this->cacheFile('blocks'), json_encode(['v' => [[
            'id' => 1, 'title' => 'Chi sono', 'show_title' => true, 'type' => 'html', 'position' => 'sidebar',
            'config' => [], 'content_html' => '<p>Ciao</p>', 'is_published' => true,
        ]]], JSON_THROW_ON_ERROR));
        file_put_contents($this->cacheFile('menu'), json_encode(['v' => []], JSON_THROW_ON_ERROR));
    }

    private function cacheFile(string $key): string
    {
        return $this->config->storagePath() . '/cache/content-' . $key . '.cache';
    }

    /**
     * @param array<string, mixed> $status
     * @return list<string>
     */
    private static function pendingNames(array $status): array
    {
        $names = [];
        foreach ((array) $status['migrations'] as $migration) {
            \assert(\is_array($migration));
            if ($migration['applied'] !== true) {
                $names[] = (string) $migration['name'];
            }
        }

        return $names;
    }
}
