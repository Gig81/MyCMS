<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Admin;

use MyCms\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Test;

final class ContactMessagesAdminTest extends IntegrationTestCase
{
    private function insertMessage(string $subject, string $status = 'new', bool $sent = true): int
    {
        return $this->db()->insert('contact_messages', [
            'name' => 'Mario', 'email' => 'mario@example.com', 'subject' => $subject, 'message' => "Testo di {$subject}",
            'ip' => '203.0.113.9', 'user_agent' => 'Test', 'status' => $status, 'mail_sent' => $sent,
            'created_at' => $this->clock->now()->format('Y-m-d H:i:s'),
        ]);
    }

    #[Test]
    public function elencoConFiltriEBadgeDeiNuovi(): void
    {
        $this->loginAsAdmin();
        $this->insertMessage('Primo');
        $this->clock->advance(60);
        $this->insertMessage('Letto', 'read');
        $this->clock->advance(60);
        $this->insertMessage('Pubblicità', 'spam');

        $all = $this->request('GET', '/api/admin/contact-messages')->assertStatus(200);
        self::assertSame(['Letto', 'Primo'], array_column((array) $all->get('data'), 'subject'));
        self::assertSame(1, $all->get('meta.new'));
        self::assertSame(['Pubblicità'], array_column((array) $this->request('GET', '/api/admin/contact-messages?status=spam')->get('data'), 'subject'));
        self::assertSame(['Primo'], array_column((array) $this->request('GET', '/api/admin/contact-messages?q=prim')->get('data'), 'subject'));
        $this->request('GET', '/api/admin/contact-messages?status=boh')->assertProblem(422, 'validation');
    }

    #[Test]
    public function statoEliminazioneEAudit(): void
    {
        $admin = $this->loginAsAdmin();
        $id = $this->insertMessage('Ciao');

        self::assertSame('archived', $this->request('PUT', "/api/admin/contact-messages/{$id}", ['status' => 'archived'])->assertStatus(200)->get('status'));
        $this->request('PUT', "/api/admin/contact-messages/{$id}", ['status' => 'cancellato'])->assertProblem(422, 'validation');
        $this->request('DELETE', "/api/admin/contact-messages/{$id}")->assertStatus(204);
        $this->request('GET', "/api/admin/contact-messages/{$id}")->assertProblem(404, 'not-found');
        self::assertSame(
            [['action' => 'update', 'user_id' => $admin->id], ['action' => 'delete', 'user_id' => $admin->id]],
            $this->db()->fetchAll("SELECT action, user_id FROM audit_log WHERE entity_type = 'contact_message' ORDER BY id"),
        );
    }

    #[Test]
    public function reinvioDellEmail(): void
    {
        $this->loginAsAdmin();
        $id = $this->insertMessage('Non inviato', sent: false);

        $this->request('POST', "/api/admin/contact-messages/{$id}/resend")->assertProblem(409, 'no-recipient');
        $this->request('PUT', '/api/admin/settings', ['contact.recipient_email' => 'io@example.com'])->assertStatus(200);

        $this->mailer->fail = true;
        $this->request('POST', "/api/admin/contact-messages/{$id}/resend")->assertProblem(409, 'mail-failed');
        $this->mailer->fail = false;

        self::assertTrue($this->request('POST', "/api/admin/contact-messages/{$id}/resend")->assertStatus(200)->get('mail_sent'));
        self::assertCount(1, $this->mailer->sent);
        self::assertSame('[MyCms] Non inviato', $this->mailer->sent[0]->subject);
        self::assertSame('mario@example.com', $this->mailer->sent[0]->replyTo);
    }

    #[Test]
    public function soloAdmin(): void
    {
        $this->request('GET', '/api/admin/contact-messages')->assertProblem(401, 'unauthorized');
    }
}
