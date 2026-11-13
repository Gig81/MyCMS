<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration;

use MyCms\Cli\SeedDemoCommand;
use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Tester\CommandTester;

final class SeedDemoTest extends IntegrationTestCase
{
    #[Test]
    public function creaUnSitoDiEsempioNavigabile(): void
    {
        $tester = $this->tester();
        self::assertSame(0, $tester->execute([]), $tester->getDisplay());

        self::assertGreaterThanOrEqual(25, $this->db()->fetchValue('SELECT COUNT(*) FROM articles'));
        self::assertSame(['home', 'article', 'category_blog', 'category_list', 'album_index', 'album', 'tag', 'contact', 'external_url'], array_values(array_unique(array_column(
            $this->db()->fetchAll('SELECT type FROM menu_items ORDER BY FIELD(type, "home", "article", "category_blog", "category_list", "album_index", "album", "tag", "contact", "external_url")'),
            'type',
        ))));

        $site = $this->request('GET', '/api/site')->assertStatus(200);
        self::assertSame('MyCms demo', $site->get('settings.title'));
        foreach ((array) $site->get('menu') as $item) {
            \assert(\is_array($item) && \is_string($item['url']));
            if (!$item['external']) {
                $resolved = $this->request('GET', '/api/resolve?path=' . rawurlencode($item['url']))->assertStatus(200);
                self::assertNotNull($resolved->get('type'), $item['url']);
            }
        }
        self::assertSame('/moto', $this->request('GET', '/api/resolve?path=/vecchio-blog')->get('redirect.location'));

        // Senza --fresh non sovrascrive; con --fresh ricrea gli stessi dati.
        self::assertSame(1, $this->tester()->execute([]));
        $fresh = $this->tester();
        self::assertSame(0, $fresh->execute(['--fresh' => true]), $fresh->getDisplay());
        self::assertSame(1, $this->db()->fetchValue("SELECT COUNT(*) FROM menu_items WHERE type = 'home'"));
    }

    private function tester(): CommandTester
    {
        $command = $this->container()->get(SeedDemoCommand::class);
        \assert($command instanceof SeedDemoCommand);

        return new CommandTester($command);
    }
}
