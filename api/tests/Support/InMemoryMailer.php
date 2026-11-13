<?php

declare(strict_types=1);

namespace MyCms\Tests\Support;

use MyCms\Application\Mail\Email;
use MyCms\Application\Mail\Mailer;
use MyCms\Application\Mail\MailException;

final class InMemoryMailer implements Mailer
{
    /** @var list<Email> */
    public array $sent = [];
    public bool $fail = false;

    public function send(Email $email): void
    {
        if ($this->fail) {
            throw new MailException('Invio simulato non riuscito.');
        }
        $this->sent[] = $email;
    }
}
