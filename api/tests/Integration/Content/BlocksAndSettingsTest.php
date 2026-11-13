<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Content;

use MyCms\Tests\Support\ContentTestCase;
use MyCms\Tests\Support\TestImages;
use PHPUnit\Framework\Attributes\Test;

final class BlocksAndSettingsTest extends ContentTestCase
{
    #[Test]
    public function blocchiPerTipo(): void
    {
        $this->loginAsAdmin();
        $category = self::int($this->createCategory('Moto')['id']);

        $html = $this->request('POST', '/api/admin/blocks', [
            'title' => 'Chi sono', 'type' => 'html', 'content_html' => '<p>Ciao</p><img src=x onerror=alert(1)>',
        ])->assertStatus(201);
        self::assertSame('<p>Ciao</p><img src="x" alt="x" />', $html->get('content_html'));
        self::assertSame('sidebar', $html->get('position'));
        self::assertSame(0, $html->get('ordering'));

        $latest = $this->request('POST', '/api/admin/blocks', [
            'title' => 'Ultimi', 'type' => 'latest_articles', 'position' => 'footer', 'config' => ['count' => 3, 'category_ids' => [$category]],
            'content_html' => '<p>ignorato</p>',
        ])->assertStatus(201);
        self::assertSame(['count' => 3, 'category_ids' => [$category]], $latest->get('config'));
        self::assertSame('', $latest->get('content_html'));

        $this->request('POST', '/api/admin/blocks', ['title' => 'X', 'type' => 'latest_articles', 'config' => ['count' => 50]])
            ->assertProblem(422, 'validation');
        $this->request('POST', '/api/admin/blocks', ['title' => 'X', 'type' => 'latest_articles', 'config' => ['category_ids' => [999]]])
            ->assertProblem(422, 'validation');
        $this->request('POST', '/api/admin/blocks', ['title' => 'X', 'type' => 'calendario'])->assertProblem(422, 'validation');

        $login = $this->request('POST', '/api/admin/blocks', ['title' => 'Accedi', 'type' => 'login', 'config' => ['count' => 1]])->assertStatus(201);
        self::assertSame(1, $login->get('ordering'));
        self::assertSame([], (array) $login->get('config'));

        $moved = $this->request('PUT', '/api/admin/blocks/' . $login->get('id'), ['title' => 'Accedi', 'type' => 'login', 'position' => 'footer'])->assertStatus(200);
        self::assertSame(1, $moved->get('ordering'));
        self::assertCount(3, (array) $this->request('GET', '/api/admin/blocks')->get('data'));
        $this->request('DELETE', '/api/admin/blocks/' . $login->get('id'))->assertStatus(204);
    }

    #[Test]
    public function impostazioniConDefaultEAggiornamentoParziale(): void
    {
        $this->loginAsAdmin();
        $defaults = $this->request('GET', '/api/admin/settings')->assertStatus(200);
        self::assertSame('MyCms', $defaults->json()['site.title']);
        self::assertSame(12, $defaults->json()['contact.retention_months']);

        $mediaId = $this->upload('/api/admin/media', TestImages::create('jpeg', 600, 400, 'slide.jpg'))->assertStatus(201)->get('id');
        $updated = $this->request('PUT', '/api/admin/settings', [
            'site.title' => '  Il mio sito ',
            'content.iframe_hosts' => ['WWW.Example.org'],
            'site.footer_html' => '<p>Footer <iframe src="https://www.example.org/x"></iframe><iframe src="https://www.youtube.com/embed/y"></iframe></p>',
            'social.links' => [['network' => 'github', 'url' => 'https://github.com/esempio', 'label' => 'GitHub']],
            'home.slides' => [['media_id' => $mediaId, 'title' => 'Prima', 'link' => '/moto']],
            'contact.retention_months' => 6,
        ])->assertStatus(200);

        self::assertSame('Il mio sito', $updated->json()['site.title']);
        self::assertSame(['www.example.org'], $updated->json()['content.iframe_hosts']);
        self::assertSame('<p>Footer <iframe src="https://www.example.org/x"></iframe></p>', $updated->json()['site.footer_html']);
        self::assertSame('', $updated->json()['site.tagline']);
        self::assertSame(6, $updated->json()['contact.retention_months']);
        self::assertSame(1, $this->db()->fetchValue("SELECT COUNT(*) FROM audit_log WHERE entity_type = 'settings'"));

        // La lettura successiva (dalla cache) vede i nuovi valori.
        self::assertSame('Il mio sito', $this->request('GET', '/api/admin/settings')->json()['site.title']);
    }

    #[Test]
    public function impostazioniNonValide(): void
    {
        $this->loginAsAdmin();
        $response = $this->request('PUT', '/api/admin/settings', [
            'site.title' => '',
            'sconosciuta' => 1,
            'content.image_hosts' => ['https://non-un-host/'],
            'social.links' => [['network' => 'myspace', 'url' => 'https://x.example']],
            'contact.recipient_email' => 'non-una-email',
            'contact.retention_months' => 0,
            'home.slides' => [['title' => 'Senza media']],
        ])->assertProblem(422, 'validation');

        self::assertEqualsCanonicalizing(
            ['site.title', 'sconosciuta', 'content.image_hosts', 'social.links', 'contact.recipient_email', 'contact.retention_months', 'home.slides'],
            array_keys((array) $response->get('errors')),
        );
        self::assertSame('MyCms', $this->request('GET', '/api/admin/settings')->json()['site.title']);
    }
}
