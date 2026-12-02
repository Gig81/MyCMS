<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Site;

use MyCms\Application\Visit\CountryLookup;
use MyCms\Tests\Support\ContentTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Contatore visite (P22, A20): una visita al giorno per visitatore e pagina, esclusioni, paesi,
 * azzeramento dal pannello.
 */
final class VisitTest extends ContentTestCase
{
    private const BROWSER = ['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0', 'Sec-Fetch-Site' => 'same-origin'];

    private int $articleId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // Il token della visita è firmato con APP_KEY: in CI non c'è un .env, va impostata qui
        // (prima del container, che withConfig() ricrea).
        $this->withConfig(['APP_KEY' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $container = $this->container();
        self::assertInstanceOf(\DI\Container::class, $container);
        $container->set(CountryLookup::class, new class implements CountryLookup {
            public function country(string $ip): string
            {
                return str_starts_with($ip, '203.') ? 'IT' : 'FR';
            }

            public function isAvailable(): bool
            {
                return true;
            }
        });
        $this->loginAsAdmin();
        $moto = self::int($this->createCategory('Moto')['id']);
        $this->articleId = self::int($this->createArticle('Giro del lago', $moto)['id']);
        $this->createMenuItem('Moto', 'category_blog', $moto);
        $this->asGuest();
    }

    private function token(string $path): string
    {
        $token = $this->resolve($path)->assertStatus(200)->get('visit');
        self::assertIsString($token);

        return $token;
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $server
     * @return array<string, mixed>
     */
    private function visit(string $token, array $headers = self::BROWSER, array $server = []): array
    {
        return $this->request('POST', '/api/visits', ['token' => $token], $headers, $server)->assertStatus(200)->json();
    }

    #[Test]
    public function unaVisitaAlGiornoPerVisitatoreEPagina(): void
    {
        $token = $this->token('/moto/giro-del-lago');

        $first = $this->visit($token);
        self::assertTrue($first['counted']);
        self::assertSame(1, $first['page']);
        self::assertSame(1, $first['site']);
        self::assertSame([['country' => 'IT', 'hits' => 1]], $first['countries']);

        // Refresh e accessi ripetuti dallo stesso visitatore non contano.
        $again = $this->visit($token);
        self::assertFalse($again['counted']);
        self::assertSame(1, $again['page']);

        // Un altro visitatore (IP diverso) sì, e conta anche nel totale e nei paesi.
        $other = $this->visit($token, self::BROWSER, ['REMOTE_ADDR' => '198.51.100.7']);
        self::assertTrue($other['counted']);
        self::assertSame(2, $other['page']);
        self::assertSame(2, $other['site']);

        // Una pagina diversa: conta per la pagina, non di nuovo per il sito.
        $category = $this->visit($this->token('/moto'));
        self::assertTrue($category['counted']);
        self::assertSame(1, $category['page']);
        self::assertSame(2, $category['site']);

        // Il giorno dopo lo stesso visitatore conta di nuovo.
        $this->clock->advance(86400);
        self::assertTrue($this->visit($token)['counted']);
        self::assertSame(3, (int) $this->db()->fetchValue('SELECT hits FROM articles WHERE id = ?', [$this->articleId]));
    }

    #[Test]
    public function nessunCookieNeTokenCsrf(): void
    {
        $token = $this->token('/moto');
        $sessions = (int) $this->db()->fetchValue('SELECT COUNT(*) FROM sessions');
        $response = $this->request('POST', '/api/visits', ['token' => $token], self::BROWSER)->assertStatus(200);

        self::assertSame('', $response->header('Set-Cookie'));
        self::assertSame($sessions, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM sessions'));
        // L'IP non viene mai salvato: solo un hash di 16 byte.
        self::assertSame(16, \strlen((string) $this->db()->fetchValue('SELECT visitor FROM visit_log LIMIT 1')));
    }

    #[Test]
    public function botPrefetchAltriSitiEAmministratoriNonContano(): void
    {
        $token = $this->token('/moto/giro-del-lago');

        self::assertFalse($this->visit($token, ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])['counted']);
        self::assertFalse($this->visit($token, ['User-Agent' => ''])['counted']);
        self::assertFalse($this->visit($token, self::BROWSER + ['Sec-Purpose' => 'prefetch'])['counted']);
        self::assertFalse($this->visit($token, ['Sec-Fetch-Site' => 'cross-site'] + self::BROWSER)['counted']);
        self::assertFalse($this->visit($token, self::BROWSER + ['Origin' => 'https://evil.example'])['counted']);

        $this->login('admin');
        self::assertFalse($this->visit($token)['counted']);
        self::assertSame(0, (int) $this->db()->fetchValue('SELECT hits FROM articles WHERE id = ?', [$this->articleId]));
    }

    #[Test]
    public function tokenNonValido(): void
    {
        $this->request('POST', '/api/visits', ['token' => 'article:999.abc'], self::BROWSER)->assertProblem(422, 'validation');
        $this->request('POST', '/api/visits', ['token' => 'site.' . str_repeat('0', 24)], self::BROWSER)->assertProblem(422, 'validation');
        $this->request('POST', '/api/visits', [], self::BROWSER)->assertProblem(422, 'validation');
        // Le pagine senza contatore (ricerca) non hanno token.
        self::assertNull($this->resolve('/cerca', ['q' => 'lago'])->get('visit'));
    }

    #[Test]
    public function riepilogoPubblico(): void
    {
        $this->visit($this->token('/moto'));
        $summary = $this->request('GET', '/api/visits')->assertStatus(200);

        self::assertSame(1, $summary->get('site'));
        self::assertSame([['country' => 'IT', 'hits' => 1]], $summary->get('countries'));
    }

    #[Test]
    public function elencoEAzzeramentoDalPannello(): void
    {
        $this->visit($this->token('/moto/giro-del-lago'));
        $this->visit($this->token('/moto'));
        $this->visit($this->token('/moto'), self::BROWSER, ['REMOTE_ADDR' => '198.51.100.7']);

        $this->request('GET', '/api/admin/visits')->assertProblem(401, 'unauthorized');
        $this->login('admin');
        $list = $this->request('GET', '/api/admin/visits')->assertStatus(200);
        self::assertSame(2, $list->get('site.hits'));
        self::assertSame([['country' => 'FR', 'hits' => 1], ['country' => 'IT', 'hits' => 1]], $list->get('countries'));
        self::assertSame(['category:', 'article:' . $this->articleId], [substr((string) $list->get('data.0.subject'), 0, 9), $list->get('data.1.subject')]);
        self::assertSame(['Moto', '/moto', 2], [$list->get('data.0.title'), $list->get('data.0.url'), $list->get('data.0.hits')]);
        self::assertSame('/moto/giro-del-lago', $list->get('data.1.url'));

        $this->request('POST', '/api/admin/visits/reset', ['subjects' => ['article:' . $this->articleId]])->assertStatus(204);
        self::assertSame(0, (int) $this->db()->fetchValue('SELECT hits FROM articles WHERE id = ?', [$this->articleId]));
        self::assertCount(1, (array) $this->request('GET', '/api/admin/visits')->get('data'));

        $this->request('POST', '/api/admin/visits/reset', ['subjects' => ['sconosciuto']])->assertProblem(422, 'validation');
        $this->request('POST', '/api/admin/visits/reset', [])->assertProblem(422, 'validation');

        $this->request('POST', '/api/admin/visits/reset', ['all' => true])->assertStatus(204);
        $after = $this->request('GET', '/api/admin/visits')->assertStatus(200);
        self::assertSame([[], 0, []], [$after->get('data'), $after->get('site.hits'), $after->get('countries')]);
        self::assertNotNull($after->get('site.reset_at'));
        self::assertSame(2, (int) $this->db()->fetchValue("SELECT COUNT(*) FROM audit_log WHERE entity_type = 'visits'"));
    }

    #[Test]
    public function laManutenzioneEliminaLeVisiteDeiGiorniPrecedenti(): void
    {
        $this->visit($this->token('/moto'));
        $this->clock->advance(3 * 86400);
        $this->standaloneContainer()->get(\MyCms\Infrastructure\Maintenance::class)->run();

        self::assertSame(0, (int) $this->db()->fetchValue('SELECT COUNT(*) FROM visit_log'));
        self::assertSame(1, (int) $this->db()->fetchValue("SELECT hits FROM visit_counters WHERE subject = 'site'"));
    }
}
