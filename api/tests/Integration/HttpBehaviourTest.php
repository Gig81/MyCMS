<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration;

use MyCms\Infrastructure\Maintenance;
use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

/**
 * Comportamenti trasversali: errori problem+json, header di sicurezza, migrazioni via API,
 * manutenzione.
 */
final class HttpBehaviourTest extends IntegrationTestCase
{
    #[Test]
    public function unaRottaApiInesistenteRisponde404ProblemJsonConQualsiasiMetodo(): void
    {
        $this->fetchCsrfToken();

        foreach (['GET', 'POST', 'DELETE'] as $method) {
            $response = $this->request($method, '/api/inesistente')->assertStatus(404);
            self::assertSame('application/problem+json', $response->header('Content-Type'));
            self::assertSame(['type' => 'about:blank', 'title' => 'Risorsa non trovata', 'status' => 404], $response->json());
        }
    }

    #[Test]
    public function unMetodoNonPrevistoRisponde405ConAllow(): void
    {
        $this->fetchCsrfToken();

        $response = $this->request('DELETE', '/api/auth/me')->assertStatus(405);

        self::assertSame('GET', $response->header('Allow'));
    }

    #[Test]
    public function unErroreImprevistoDiventaUn500GenericoConTraceIdNelLog(): void
    {
        $this->addFailingRoute();

        $response = $this->request('GET', '/api/test-errore')->assertStatus(500);

        self::assertSame('application/problem+json', $response->header('Content-Type'));
        $traceId = $response->get('trace_id');
        self::assertIsString($traceId);
        self::assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $traceId);
        self::assertStringNotContainsString('dettaglio interno', (string) $response->get('detail'));
        self::assertTrue($this->logs->hasErrorThatContains('dettaglio interno da non mostrare'));
    }

    #[Test]
    public function inProduzioneIl500NonMostraDettagliTecnici(): void
    {
        $this->withConfig(['APP_ENV' => 'production']);
        $this->addFailingRoute();

        $response = $this->request('GET', '/api/test-errore')->assertStatus(500);

        self::assertArrayNotHasKey('exception', $response->json());
    }

    #[Test]
    public function fuoriProduzioneIl500MostraLEccezione(): void
    {
        $this->addFailingRoute();

        $response = $this->request('GET', '/api/test-errore')->assertStatus(500);

        self::assertStringContainsString('RuntimeException: dettaglio interno', (string) $response->get('exception'));
    }

    /** Va aggiunta prima della prima richiesta: Slim mette in cache le rotte al primo dispatch. */
    private function addFailingRoute(): void
    {
        // Non static: Slim lega le closure delle rotte al container.
        $this->app()->get('/api/test-errore', function (): never {
            throw new RuntimeException('dettaglio interno da non mostrare');
        });
    }

    #[Test]
    public function headerDiSicurezzaSulleRisposteApiESullaShell(): void
    {
        $api = $this->request('GET', '/api/health');
        self::assertSame('nosniff', $api->header('X-Content-Type-Options'));
        self::assertSame('strict-origin-when-cross-origin', $api->header('Referrer-Policy'));
        self::assertSame('DENY', $api->header('X-Frame-Options'));
        self::assertSame("default-src 'none'; frame-ancestors 'none'", $api->header('Content-Security-Policy'));
        self::assertSame('noindex', $api->header('X-Robots-Tag'));

        $shell = $this->request('GET', '/una/pagina');
        self::assertStringContainsString("frame-ancestors 'none'", $shell->header('Content-Security-Policy'));
        self::assertStringContainsString("default-src 'self'", $shell->header('Content-Security-Policy'));
    }

    #[Test]
    public function stessaApiInSottocartella(): void
    {
        $this->withBasePath('/Cartella/Cms');
        $this->createUser('mario');

        $this->login('mario')->assertStatus(200);
        $this->request('GET', '/api/auth/me')->assertStatus(200);
        $this->request('POST', '/api/inesistente')->assertStatus(404);
    }

    #[Test]
    public function migrazioniViaApi(): void
    {
        $this->loginAsAdmin();

        $status = $this->request('GET', '/api/admin/system/migrations')->assertStatus(200);
        self::assertSame([
            ['version' => '20261112000001', 'name' => 'create_schema_v1', 'applied' => true],
            ['version' => '20261201000001', 'name' => 'media_widgets_visits', 'applied' => true],
        ], $status->get('migrations'));

        $migrate = $this->request('POST', '/api/admin/system/migrate')->assertStatus(200);
        self::assertSame([], $migrate->get('applied'));
    }

    #[Test]
    public function laManutenzionePulisceSessioniTentativiTokenE404Scaduti(): void
    {
        $user = $this->createUser('mario');
        $now = $this->clock->now();
        $old = $now->modify('-3 hours')->format('Y-m-d H:i:s');
        $recent = $now->modify('-10 minutes')->format('Y-m-d H:i:s');
        $this->db()->execute("INSERT INTO sessions (id, data, last_activity) VALUES ('vecchia', '{}', ?), ('recente', '{}', ?)", [$old, $recent]);
        $this->db()->execute("INSERT INTO login_attempts (ip, username, attempted_at) VALUES ('1.1.1.1', 'x', ?), ('1.1.1.1', 'x', ?)", [$now->modify('-2 days')->format('Y-m-d H:i:s'), $recent]);
        $this->db()->execute("INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, 'a', ?, ?), (?, 'b', ?, ?)", [
            $user->id, $now->modify('-2 days')->format('Y-m-d H:i:s'), $old,
            $user->id, $now->modify('+1 hour')->format('Y-m-d H:i:s'), $recent,
        ]);
        $this->db()->execute("INSERT INTO contact_messages (name, email, subject, message, created_at) VALUES ('a', 'a@example.com', 's', 'm', ?), ('b', 'b@example.com', 's', 'm', ?)", [
            $now->modify('-13 months')->format('Y-m-d H:i:s'), $recent,
        ]);
        $this->db()->execute("INSERT INTO not_found_log (path, hits, first_seen_at, last_seen_at) VALUES ('/vecchio', 1, ?, ?), ('/recente', 1, ?, ?)", [
            $now->modify('-100 days')->format('Y-m-d H:i:s'), $now->modify('-91 days')->format('Y-m-d H:i:s'), $old, $recent,
        ]);

        $maintenance = $this->container()->get(Maintenance::class);
        \assert($maintenance instanceof Maintenance);
        $result = $maintenance->run();

        self::assertSame(1, $result['sessions']);
        self::assertSame(1, $result['login_attempts']);
        self::assertSame(1, $result['password_resets']);
        self::assertSame(1, $result['contact_messages']);
        self::assertSame(1, $result['not_found_log']);
        self::assertSame('recente', $this->db()->fetchValue('SELECT id FROM sessions'));
    }
}
