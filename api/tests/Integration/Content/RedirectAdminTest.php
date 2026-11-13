<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Content;

use MyCms\Tests\Support\ContentTestCase;
use PHPUnit\Framework\Attributes\Test;

final class RedirectAdminTest extends ContentTestCase
{
    #[Test]
    public function crudConNormalizzazioneDellaSorgente(): void
    {
        $this->loginAsAdmin();
        $created = $this->request('POST', '/api/admin/redirects', [
            'source_path' => '/Index.php?option=com_content&ID=5',
            'target_path' => '/moto/viaggi',
        ])->assertStatus(201);

        self::assertSame('/index.php?id=5&option=com_content', $created->get('source_path'));
        self::assertSame(301, $created->get('status_code'));

        $this->request('POST', '/api/admin/redirects', ['source_path' => '/index.php?ID=5&option=com_content', 'target_path' => '/x'])
            ->assertProblem(422, 'validation');

        $gone = $this->request('POST', '/api/admin/redirects', ['source_path' => '/rimossa/', 'target_path' => '/ignorato', 'status_code' => 410])
            ->assertStatus(201);
        self::assertSame('/rimossa', $gone->get('source_path'));
        self::assertSame('', $gone->get('target_path'));

        $updated = $this->request('PUT', '/api/admin/redirects/' . $created->get('id'), [
            'source_path' => '/vecchio', 'target_path' => 'https://altro.example/pagina', 'status_code' => 302,
        ])->assertStatus(200);
        self::assertSame('https://altro.example/pagina', $updated->get('target_path'));

        self::assertSame(2, $this->request('GET', '/api/admin/redirects')->get('meta.total'));
        self::assertSame(1, $this->request('GET', '/api/admin/redirects?q=rimossa')->get('meta.total'));
        $this->request('DELETE', '/api/admin/redirects/' . $gone->get('id'))->assertStatus(204);
    }

    #[Test]
    public function destinazioniNonValide(): void
    {
        $this->loginAsAdmin();
        $field = fn(array $body): array => array_keys((array) $this->request('POST', '/api/admin/redirects', $body)->assertProblem(422, 'validation')->get('errors'));

        self::assertSame(['source_path'], $field(['source_path' => 'senza-slash', 'target_path' => '/x']));
        self::assertSame(['source_path'], $field(['source_path' => '/api/health', 'target_path' => '/x']));
        self::assertSame(['source_path'], $field(['source_path' => '/', 'target_path' => '/x']));
        self::assertSame(['target_path'], $field(['source_path' => '/a', 'target_path' => '']));
        self::assertSame(['target_path'], $field(['source_path' => '/a', 'target_path' => 'javascript:alert(1)']));
        self::assertSame(['target_path'], $field(['source_path' => '/a', 'target_path' => '//evil.example']));
        self::assertSame(['target_path'], $field(['source_path' => '/a', 'target_path' => '/A/']));
        self::assertSame(['status_code'], $field(['source_path' => '/a', 'target_path' => '/b', 'status_code' => 307]));
    }

    #[Test]
    public function importazioneCsv(): void
    {
        $this->loginAsAdmin();
        $this->request('POST', '/api/admin/redirects', ['source_path' => '/esistente', 'target_path' => '/vecchia-destinazione']);

        $csv = "source,target,status\n/uno,/nuovo-uno,301\n/esistente,/nuova-destinazione\n/due,,410\nsenza-slash,/x\n/tre,/tre-nuovo,999\n\n/quattro;/q;302";
        $result = $this->request('POST', '/api/admin/redirects/import', ['csv' => $csv])->assertStatus(200);

        self::assertSame(3, $result->get('created'));
        self::assertSame(1, $result->get('updated'));
        self::assertSame([5, 6], array_column((array) $result->get('errors'), 'line'));
        self::assertSame('/nuova-destinazione', $this->db()->fetchValue("SELECT target_path FROM redirects WHERE source_path = '/esistente'"));
        self::assertSame(302, $this->db()->fetchValue("SELECT status_code FROM redirects WHERE source_path = '/quattro'"));

        $raw = $this->request('POST', '/api/admin/redirects/import', null, ['Content-Type' => 'text/csv']);
        $raw->assertStatus(200);
        self::assertSame(0, $raw->get('created'));
    }

    #[Test]
    public function registroDei404ECreazioneDelRedirect(): void
    {
        $this->resolve('/pagina-sparita')->assertProblem(404, 'not-found');
        $this->clock->advance(60);
        $this->resolve('/pagina-sparita')->assertProblem(404, 'not-found');
        $this->resolve('/altra')->assertProblem(404, 'not-found');

        $this->loginAsAdmin();
        $log = $this->request('GET', '/api/admin/not-found?sort=-hits')->assertStatus(200);
        self::assertSame(['/pagina-sparita', '/altra'], array_column((array) $log->get('data'), 'path'));
        self::assertSame(2, $log->get('data.0.hits'));

        // "Crea redirect" da un 404: la voce sparisce dal registro.
        $this->request('POST', '/api/admin/redirects', ['source_path' => '/pagina-sparita', 'target_path' => '/'])->assertStatus(201);
        self::assertSame(['/altra'], array_column((array) $this->request('GET', '/api/admin/not-found')->get('data'), 'path'));
    }
}
