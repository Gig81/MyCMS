<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Site;

use MyCms\Tests\Support\ContentTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Form dei contatti (P15–P17).
 */
final class ContactTest extends ContentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withConfig(['APP_KEY' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $this->loginAsAdmin();
        $this->request('PUT', '/api/admin/settings', ['contact.recipient_email' => 'io@example.com'])->assertStatus(200);
        $this->asGuest();
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        $token = $this->request('GET', '/api/contact/form-token')->assertStatus(200)->get('form_token');
        $this->clock->advance(5);

        return $overrides + [
            'name' => 'Mario Rossi',
            'email' => 'Mario@Example.com',
            'subject' => 'Domanda sul giro del lago',
            'message' => "Ciao,\nquanti km sono?",
            'privacy' => true,
            'form_token' => $token,
            'website' => '',
        ];
    }

    #[Test]
    public function messaggioSalvatoEInoltrato(): void
    {
        $this->fetchCsrfToken();
        $response = $this->request('POST', '/api/contact', $this->form(), [], ['HTTP_USER_AGENT' => 'Browser di prova'])->assertStatus(202);

        self::assertSame('Grazie, il messaggio è stato inviato.', $response->get('message'));
        self::assertSame(
            ['name' => 'Mario Rossi', 'email' => 'mario@example.com', 'status' => 'new', 'mail_sent' => 1, 'ip' => '203.0.113.10', 'user_agent' => 'Browser di prova'],
            $this->db()->fetch('SELECT name, email, status, mail_sent, ip, user_agent FROM contact_messages'),
        );
        self::assertCount(1, $this->mailer->sent);
        $email = $this->mailer->sent[0];
        self::assertSame('io@example.com', $email->to);
        self::assertSame('mario@example.com', $email->replyTo);
        self::assertSame('[MyCms] Domanda sul giro del lago', $email->subject);
        self::assertStringContainsString("quanti km sono?", $email->textBody);
    }

    #[Test]
    public function seLEmailFallisceIlMessaggioResta(): void
    {
        $this->mailer->fail = true;
        $this->fetchCsrfToken();
        $this->request('POST', '/api/contact', $this->form())->assertStatus(202);

        self::assertSame(['status' => 'new', 'mail_sent' => 0], $this->db()->fetch('SELECT status, mail_sent FROM contact_messages'));
    }

    #[Test]
    public function erroriDiCompilazione(): void
    {
        $this->fetchCsrfToken();
        $response = $this->request('POST', '/api/contact', $this->form([
            'name' => '', 'email' => 'non-una-email', 'subject' => "a\r\nBcc: x@example.com", 'message' => str_repeat('x', 5001), 'privacy' => false,
        ]))->assertProblem(422, 'validation');

        self::assertEqualsCanonicalizing(['name', 'email', 'subject', 'message', 'privacy'], array_keys((array) $response->get('errors')));
        $this->request('POST', '/api/contact', $this->form(), ['X-CSRF-Token' => str_repeat('0', 64)])->assertProblem(403, 'csrf');
        self::assertSame(0, $this->db()->fetchValue('SELECT COUNT(*) FROM contact_messages'));
    }

    #[Test]
    public function loSpamRiceveLaStessaRispostaEVieneMarcato(): void
    {
        $this->fetchCsrfToken();
        $tooFast = $this->form();
        $tooFast['form_token'] = $this->request('GET', '/api/contact/form-token')->get('form_token');
        self::assertSame(202, $this->request('POST', '/api/contact', $tooFast)->status()); // inviato subito
        $cases = [
            'honeypot' => $this->form(['website' => 'http://spam.example']),
            'token falso' => $this->form(['form_token' => '1700000000.' . str_repeat('a', 64)]),
            'senza token' => $this->form(['form_token' => '']),
            'troppi link' => $this->form(['message' => 'http://a.example http://b.example https://c.example www.d.example']),
        ];
        foreach ($cases as $label => $body) {
            $this->clock->advance(3600); // fuori dal rate limit
            self::assertSame(202, $this->request('POST', '/api/contact', $body)->status(), $label);
        }

        self::assertSame(['spam'], array_values(array_unique(array_column($this->db()->fetchAll('SELECT status FROM contact_messages'), 'status'))));
        self::assertSame(5, $this->db()->fetchValue('SELECT COUNT(*) FROM contact_messages'));
        self::assertSame([], $this->mailer->sent);
    }

    #[Test]
    public function rateLimitPerIp(): void
    {
        $this->fetchCsrfToken();
        for ($i = 0; $i < 5; ++$i) {
            $this->request('POST', '/api/contact', $this->form(['subject' => "Messaggio {$i}"]))->assertStatus(202);
        }
        // 3 all'ora: gli altri ricevono la stessa risposta ma non vengono salvati né inoltrati.
        self::assertSame(3, $this->db()->fetchValue('SELECT COUNT(*) FROM contact_messages'));
        self::assertCount(3, $this->mailer->sent);

        $this->request('POST', '/api/contact', $this->form(), [], ['REMOTE_ADDR' => '198.51.100.7'])->assertStatus(202);
        self::assertSame(4, $this->db()->fetchValue('SELECT COUNT(*) FROM contact_messages'));

        // 10 al giorno.
        for ($i = 0; $i < 12; ++$i) {
            $this->clock->advance(1300);
            $this->request('POST', '/api/contact', $this->form())->assertStatus(202);
        }
        self::assertSame(10, $this->db()->fetchValue("SELECT COUNT(*) FROM contact_messages WHERE ip = '203.0.113.10'"));
    }
}
