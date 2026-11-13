<?php

declare(strict_types=1);

namespace MyCms\Application\Mail;

/**
 * Email in solo testo. Destinatario, Reply-To e oggetto non possono contenere CR/LF
 * (protezione dall'injection negli header, P17).
 */
final readonly class Email
{
    public string $subject;

    public function __construct(
        public string $to,
        string $subject,
        public string $textBody,
        public ?string $replyTo = null,
    ) {
        $this->subject = trim((string) preg_replace('/[\r\n\t]+/', ' ', $subject));
        foreach ([$to, $replyTo ?? ''] as $address) {
            if (preg_match('/[\r\n]/', $address) === 1) {
                throw new \InvalidArgumentException('Indirizzo email non valido.');
            }
        }
    }
}
