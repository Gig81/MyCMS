<?php

declare(strict_types=1);

namespace MyCms\Application\Mail;

/**
 * Invio di email. In produzione mail() tramite il sendmail dell'hosting, oppure SMTP (§3, §10).
 */
interface Mailer
{
    /**
     * @throws MailException se il messaggio non viene accettato per l'invio
     */
    public function send(Email $email): void;
}
