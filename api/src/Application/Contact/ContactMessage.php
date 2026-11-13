<?php

declare(strict_types=1);

namespace MyCms\Application\Contact;

/**
 * Dati inviati dal form dei contatti (P15). `website` è il campo honeypot, invisibile alle persone.
 */
final readonly class ContactMessage
{
    public function __construct(
        public string $name,
        public string $email,
        public string $subject,
        public string $message,
        public string $formToken,
        public string $website,
    ) {}
}
