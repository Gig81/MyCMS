<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Site;

use MyCms\Tests\Support\ContentTestCase;
use MyCms\Tests\Support\TestResponse;
use PHPUnit\Framework\Attributes\Test;

/**
 * GET /api/resolve (§7, §8): forme degli URL, canonical, redirect, accesso e registro dei 404.
 */
final class ResolveTest extends ContentTestCase
{
    /** @var array<string, int> */
    private array $ids = [];

    /**
     * Struttura: Moto (blog in menu "/viaggi-in-moto") > Alpi; Radio senza voce di menu;
     * articoli in ognuna; home collegata a un articolo; voce "Chi sono" che punta a un articolo.
     */
    private function seedSite(): void
    {
        $this->loginAsAdmin();
        $moto = self::int($this->createCategory('Moto')['id']);
        $alpi = self::int($this->createCategory('Alpi', $moto)['id']);
        $radio = self::int($this->createCategory('Radio')['id']);
        $this->ids = [
            'moto' => $moto,
            'alpi' => $alpi,
            'radio' => $radio,
            'giro' => self::int($this->createArticle('Giro del lago', $moto, ['tags' => ['Lago']])['id']),
            'stelvio' => self::int($this->createArticle('Passo dello Stelvio', $alpi)['id']),
            'antenna' => self::int($this->createArticle('Antenna dipolo', $radio)['id']),
            'benvenuto' => self::int($this->createArticle('Benvenuto', $radio)['id']),
            'chi' => self::int($this->createArticle('Chi sono', $radio)['id']),
        ];
        $this->createMenuItem('Home', 'home', $this->ids['benvenuto']);
        $this->createMenuItem('Viaggi in moto', 'category_blog', $moto);
        $this->createMenuItem('Chi sono', 'article', $this->ids['chi']);
        $this->asGuest();
    }

    private function assertRedirect(TestResponse $response, string $location, int $status = 301): void
    {
        $response->assertStatus(200);
        self::assertSame(['location' => $location, 'status' => $status], $response->get('redirect'));
    }

    #[Test]
    public function homeConArticoloCollegato(): void
    {
        $this->seedSite();
        $home = $this->resolve('/')->assertStatus(200);

        self::assertSame('home', $home->get('type'));
        self::assertSame('Benvenuto', $home->get('data.article.title'));
        self::assertSame('/', $home->get('meta.canonical'));
        self::assertSame('MyCms', $home->get('meta.title'));
    }

    #[Test]
    public function articoliRaggiuntiDaVociDiCategoria(): void
    {
        $this->seedSite();

        $giro = $this->resolve('/viaggi-in-moto/giro-del-lago')->assertStatus(200);
        self::assertSame('article', $giro->get('type'));
        self::assertSame('Giro del lago', $giro->get('data.article.title'));
        self::assertSame('<p>Corpo di Giro del lago.</p>', $giro->get('data.article.body_html'));
        self::assertSame('/viaggi-in-moto', $giro->get('data.article.category.url'));
        self::assertSame([['id' => $giro->get('data.article.tags.0.id'), 'title' => 'Lago', 'slug' => 'lago', 'url' => '/tag/lago']], $giro->get('data.article.tags'));
        self::assertSame('Introduzione di Giro del lago. Corpo di Giro del lago.', $giro->get('meta.description'));

        // Articolo di una sottocategoria: path relativo della sottocategoria sotto la voce.
        $stelvio = $this->resolve('/viaggi-in-moto/alpi/passo-dello-stelvio')->assertStatus(200);
        self::assertSame('/viaggi-in-moto/alpi/passo-dello-stelvio', $stelvio->get('meta.canonical'));
        self::assertSame('/viaggi-in-moto/alpi', $stelvio->get('data.article.category.url'));

        // Le altre forme rispondono 301 verso il canonico.
        $this->assertRedirect($this->resolve('/articolo/' . $this->ids['giro'] . '-giro-del-lago'), '/viaggi-in-moto/giro-del-lago');
        $this->assertRedirect($this->resolve('/articolo/' . $this->ids['giro']), '/viaggi-in-moto/giro-del-lago');
        $this->assertRedirect($this->resolve('/articolo/' . $this->ids['chi'] . '-chi-sono'), '/chi-sono');
        $this->assertRedirect($this->resolve('/articolo/' . $this->ids['benvenuto'] . '-benvenuto'), '/');
        $this->assertRedirect($this->resolve('/categoria/moto/alpi'), '/viaggi-in-moto/alpi');

        // Senza voce di menu resta la forma fissa.
        $antenna = $this->resolve('/articolo/' . $this->ids['antenna'] . '-antenna-dipolo')->assertStatus(200);
        self::assertSame('/categoria/radio', $antenna->get('data.article.category.url'));
        $this->assertRedirect($this->resolve('/articolo/' . $this->ids['antenna'] . '-slug-vecchio'), '/articolo/' . $this->ids['antenna'] . '-antenna-dipolo');
    }

    #[Test]
    public function blogDiCategoriaPaginatoConSottocategorie(): void
    {
        $this->seedSite();
        $blog = $this->resolve('/viaggi-in-moto')->assertStatus(200);

        self::assertSame('category', $blog->get('type'));
        self::assertSame('blog', $blog->get('data.view'));
        self::assertSame(['Passo dello Stelvio', 'Giro del lago'], array_column((array) $blog->get('data.articles'), 'title'));
        self::assertSame([['id' => $this->ids['alpi'], 'title' => 'Alpi', 'url' => '/viaggi-in-moto/alpi']], $blog->get('data.children'));
        self::assertSame(['page' => 1, 'per_page' => 10, 'total' => 2], $blog->get('data.meta'));
        self::assertTrue($blog->get('data.articles.0.has_more'));

        $page2 = $this->resolve('/viaggi-in-moto', ['page' => '2'])->assertStatus(200);
        self::assertSame([], $page2->get('data.articles'));

        $sub = $this->resolve('/viaggi-in-moto/alpi')->assertStatus(200);
        self::assertSame('Alpi', $sub->get('data.category.title'));
        $radio = $this->resolve('/categoria/radio')->assertStatus(200);
        self::assertSame(3, $radio->get('data.meta.total'));
    }

    #[Test]
    public function pathNonNormalizzatiReindirizzati(): void
    {
        $this->seedSite();

        $this->assertRedirect($this->resolve('/Viaggi-In-Moto/'), '/viaggi-in-moto');
        $this->assertRedirect($this->resolve('/viaggi-in-moto//giro-del-lago/', ['page' => '2']), '/viaggi-in-moto/giro-del-lago?page=2');
    }

    #[Test]
    public function regoleDiRedirectConQueryString(): void
    {
        $this->seedSite();
        $this->loginAsAdmin('admin2');
        $this->request('POST', '/api/admin/redirects', ['source_path' => '/index.php?option=com_content&id=5', 'target_path' => '/chi-sono'])->assertStatus(201);
        $this->request('POST', '/api/admin/redirects', ['source_path' => '/index.php', 'target_path' => '/'])->assertStatus(201);
        $this->request('POST', '/api/admin/redirects', ['source_path' => '/vecchio-blog', 'target_path' => 'https://blog.example.org/', 'status_code' => 302])->assertStatus(201);
        $this->request('POST', '/api/admin/redirects', ['source_path' => '/rimossa', 'status_code' => 410])->assertStatus(201);
        $this->asGuest();

        $this->assertRedirect($this->resolve('/index.php', ['id' => '5', 'option' => 'com_content', 'Itemid' => '3']), '/chi-sono');
        $this->assertRedirect($this->resolve('/index.php', ['option' => 'com_content', 'id' => '6']), '/');
        $this->assertRedirect($this->resolve('/vecchio-blog'), 'https://blog.example.org/', 302);
        $this->resolve('/rimossa')->assertProblem(410, 'gone');

        self::assertSame(1, $this->db()->fetchValue("SELECT hits FROM redirects WHERE source_path = '/index.php'"));
        self::assertSame(1, $this->db()->fetchValue("SELECT hits FROM redirects WHERE source_path LIKE '/index.php?%'"));
    }

    #[Test]
    public function contenutiNonPubblicatiORiservati(): void
    {
        $this->seedSite();
        $this->loginAsAdmin('admin2');
        $private = self::int($this->createCategory('Privata', null, ['access' => 'registered'])['id']);
        $hidden = self::int($this->createCategory('Nascosta', null, ['is_published' => false])['id']);
        $secret = self::int($this->createArticle('Segreto', $private)['id']);
        $inHidden = self::int($this->createArticle('Invisibile', $hidden)['id']);
        $draft = self::int($this->createArticle('Bozza', $this->ids['radio'], ['status' => 'draft'])['id']);
        $future = self::int($this->createArticle('Futuro', $this->ids['radio'], ['published_at' => $this->clock->now()->modify('+1 day')->format('Y-m-d\TH:i:s\Z')])['id']);
        $reserved = self::int($this->createArticle('Riservato', $this->ids['radio'], ['access' => 'registered'])['id']);
        $this->asGuest();

        $this->resolve("/articolo/{$secret}-segreto")->assertProblem(401, 'login-required');
        $this->resolve("/articolo/{$reserved}-riservato")->assertProblem(401, 'login-required');
        $this->resolve('/categoria/privata')->assertProblem(401, 'login-required');
        $this->resolve("/articolo/{$inHidden}-invisibile")->assertProblem(404, 'not-found');
        $this->resolve("/articolo/{$draft}-bozza")->assertProblem(404, 'not-found');
        $this->resolve("/articolo/{$future}-futuro")->assertProblem(404, 'not-found');
        $this->resolve('/categoria/nascosta')->assertProblem(404, 'not-found');

        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);
        $article = $this->resolve("/articolo/{$reserved}-riservato")->assertStatus(200);
        self::assertSame('noindex', $article->get('meta.robots'));
        $this->resolve("/articolo/{$secret}-segreto")->assertStatus(200);
    }

    #[Test]
    public function formeFisseEDi404(): void
    {
        $this->seedSite();

        self::assertSame('login', $this->resolve('/accedi')->get('type'));
        self::assertSame('password_reset', $this->resolve('/accedi/reimposta', ['token' => 'abc'])->get('type'));
        self::assertSame('contact', $this->resolve('/contatti')->get('type'));
        self::assertSame('tag', $this->resolve('/tag/lago')->get('type'));
        self::assertSame(['Giro del lago'], array_column((array) $this->resolve('/tag/lago')->get('data.articles'), 'title'));
        self::assertSame('album_index', $this->resolve('/album')->get('type'));

        foreach (['/non-esiste', '/viaggi-in-moto/non-esiste', '/viaggi-in-moto/alpi/x/y', '/articolo/abc', '/tag/nessuno', '/album/nessuno', '/chi-sono/altro', '/admin'] as $path) {
            $this->resolve($path)->assertProblem(404, 'not-found');
        }
        self::assertSame(8, $this->db()->fetchValue('SELECT COUNT(*) FROM not_found_log'));
        $this->request('GET', '/api/resolve')->assertProblem(404, 'not-found');
    }

    #[Test]
    public function ricercaDallUrlCerca(): void
    {
        $this->seedSite();
        $search = $this->resolve('/cerca', ['q' => 'stelvio'])->assertStatus(200);

        self::assertSame('search', $search->get('type'));
        self::assertSame('noindex', $search->get('meta.robots'));
        self::assertSame(['Passo dello Stelvio'], array_column((array) $search->get('data.results'), 'title'));
        self::assertSame('/viaggi-in-moto/alpi/passo-dello-stelvio', $search->get('data.results.0.url'));
    }

    #[Test]
    public function alPiuQuattroQueryPerRisolvereUnArticolo(): void
    {
        $this->seedSite();
        $this->resolve('/viaggi-in-moto/giro-del-lago')->assertStatus(200); // riempie la cache di menu e categorie

        $before = $this->db()->queryCount();
        $this->resolve('/viaggi-in-moto/alpi/passo-dello-stelvio')->assertStatus(200);
        self::assertLessThanOrEqual(4, $this->db()->queryCount() - $before);

        $before = $this->db()->queryCount();
        $this->assertRedirect($this->resolve('/articolo/' . $this->ids['giro']), '/viaggi-in-moto/giro-del-lago');
        self::assertLessThanOrEqual(4, $this->db()->queryCount() - $before);
    }

    #[Test]
    public function laCacheVieneInvalidataDalleModificheAdmin(): void
    {
        $this->seedSite();
        $this->resolve('/viaggi-in-moto')->assertStatus(200);

        $this->loginAsAdmin('admin2');
        $item = array_values(array_filter((array) $this->request('GET', '/api/admin/menu-items')->get('data'), static fn(array $i): bool => $i['type'] === 'category_blog'))[0];
        $this->request('PUT', '/api/admin/menu-items/' . $item['id'], ['title' => 'Moto', 'type' => 'category_blog', 'target_id' => $this->ids['moto'], 'slug' => 'moto'])->assertStatus(200);
        $this->asGuest();

        $this->resolve('/viaggi-in-moto')->assertProblem(404, 'not-found');
        $this->resolve('/moto/giro-del-lago')->assertStatus(200);
    }

    #[Test]
    public function funzionaAncheInSottocartella(): void
    {
        $this->seedSite();
        $this->withBasePath('/cms');

        $this->assertRedirect($this->resolve('/articolo/' . $this->ids['giro']), '/viaggi-in-moto/giro-del-lago');
        self::assertSame('article', $this->resolve('/viaggi-in-moto/giro-del-lago')->get('type'));
    }
}
