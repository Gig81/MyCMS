<?php

declare(strict_types=1);

namespace MyCms\Application\Contact;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Mail\Email;
use MyCms\Application\Mail\Mailer;
use MyCms\Application\Mail\MailException;
use MyCms\Application\Settings\Settings;
use MyCms\Config;
use MyCms\Domain\Clock;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Persistence\Dates;
use Psr\Log\LoggerInterface;

/**
 * Form dei contatti (P15–P17) con anti-spam senza servizi esterni (P16):
 * - campo honeypot `website` (deve restare vuoto);
 * - tempo minimo di compilazione di 3 secondi, misurato con un timestamp firmato con APP_KEY;
 * - più di 3 URL nel messaggio = spam;
 * - rate limit per IP: 3 invii all'ora e 10 al giorno.
 *
 * Un messaggio scartato riceve la stessa risposta di uno accettato (nessun indizio ai bot): lo spam
 * viene salvato con status `spam`, gli invii oltre il rate limit vengono ignorati. I messaggi validi
 * sono salvati e inoltrati a `contact.recipient_email`; se l'email fallisce il messaggio resta
 * (`mail_sent=0`, visibile in admin).
 */
final readonly class ContactService
{
    public const MIN_SECONDS = 3;
    public const TOKEN_TTL = 86400;
    public const MAX_URLS = 3;
    public const MAX_PER_HOUR = 3;
    public const MAX_PER_DAY = 10;
    public const SUBJECT_PREFIX = '[MyCms] ';

    public function __construct(
        private Config $config,
        private Settings $settings,
        private Database $db,
        private Mailer $mailer,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /** Timestamp firmato da inserire nel form (GET /api/contact/form-token). */
    public function formToken(): string
    {
        $timestamp = (string) $this->clock->now()->getTimestamp();

        return $timestamp . '.' . $this->sign($timestamp);
    }

    /**
     * @return 'accepted'|'spam'|'rate-limited' esito interno (al client si risponde sempre allo stesso modo)
     */
    public function submit(ContactMessage $message, string $ip, string $userAgent): string
    {
        $now = $this->clock->now();
        $since = static fn(string $modifier): string => Dates::toDb($now->modify($modifier));
        $lastHour = (int) $this->db->fetchValue('SELECT COUNT(*) FROM contact_messages WHERE ip = ? AND created_at > ?', [$ip, $since('-1 hour')]);
        $lastDay = (int) $this->db->fetchValue('SELECT COUNT(*) FROM contact_messages WHERE ip = ? AND created_at > ?', [$ip, $since('-1 day')]);
        if ($lastHour >= self::MAX_PER_HOUR || $lastDay >= self::MAX_PER_DAY) {
            $this->logger->info('Contatti: invio ignorato per rate limit', ['ip' => $ip]);

            return 'rate-limited';
        }

        $spam = $message->website !== ''
            || !$this->validToken($message->formToken)
            || preg_match_all('#(https?://|www\.)#i', $message->subject . ' ' . $message->message) > self::MAX_URLS;

        $id = $this->db->insert('contact_messages', [
            'name' => $message->name,
            'email' => $message->email,
            'subject' => $message->subject,
            'message' => $message->message,
            'ip' => $ip,
            'user_agent' => mb_substr($userAgent, 0, 255),
            'status' => $spam ? 'spam' : 'new',
            'mail_sent' => false,
            'created_at' => Dates::toDb($now),
        ]);
        if ($spam) {
            return 'spam';
        }

        $this->forward($id, $message);

        return 'accepted';
    }

    /**
     * Reinvio dell'email di un messaggio salvato (A16, per quelli con mail_sent=0).
     *
     * @throws ApiException 404 se il messaggio non esiste, 409 se manca il destinatario o l'invio fallisce
     */
    public function resend(int $id): void
    {
        $row = $this->db->fetch('SELECT name, email, subject, message FROM contact_messages WHERE id = ?', [$id])
            ?? throw ApiException::notFound('Messaggio non trovato.');
        $message = new ContactMessage((string) $row['name'], (string) $row['email'], (string) $row['subject'], (string) $row['message'], '', '');
        if ($this->settings->string('contact.recipient_email') === '') {
            throw ApiException::conflict('no-recipient', 'Imposta prima l\'email destinataria dei contatti.');
        }
        if (!$this->forward($id, $message)) {
            throw ApiException::conflict('mail-failed', 'Invio dell\'email non riuscito: controlla la configurazione della posta.');
        }
    }

    /** Inoltra il messaggio a contact.recipient_email; se riesce imposta mail_sent=1. */
    private function forward(int $id, ContactMessage $message): bool
    {
        $recipient = $this->settings->string('contact.recipient_email');
        if ($recipient === '') {
            $this->logger->warning('Contatti: contact.recipient_email non impostata, messaggio solo salvato', ['id' => $id]);

            return false;
        }
        try {
            $this->mailer->send(new Email(
                to: $recipient,
                subject: self::SUBJECT_PREFIX . $message->subject,
                textBody: "Messaggio dal form dei contatti di {$this->config->appUrl()}\n\n"
                    . "Nome: {$message->name}\nEmail: {$message->email}\nOggetto: {$message->subject}\n\n{$message->message}\n",
                replyTo: $message->email,
            ));
            $this->db->execute('UPDATE contact_messages SET mail_sent = 1 WHERE id = ?', [$id]);

            return true;
        } catch (MailException $e) {
            $this->logger->error('Contatti: invio dell\'email non riuscito', ['id' => $id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    private function validToken(string $token): bool
    {
        [$timestamp, $signature] = array_pad(explode('.', $token, 2), 2, '');
        if (preg_match('/^\d{1,12}$/', $timestamp) !== 1 || !hash_equals($this->sign($timestamp), $signature)) {
            return false;
        }
        $elapsed = $this->clock->now()->getTimestamp() - (int) $timestamp;

        return $elapsed >= self::MIN_SECONDS && $elapsed <= self::TOKEN_TTL;
    }

    private function sign(string $timestamp): string
    {
        return hash_hmac('sha256', 'contact-form|' . $timestamp, $this->config->appKey());
    }
}
