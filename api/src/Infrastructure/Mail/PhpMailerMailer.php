<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Mail;

use MyCms\Application\Mail\Email;
use MyCms\Application\Mail\Mailer;
use MyCms\Application\Mail\MailException;
use MyCms\Config;
use PHPMailer\PHPMailer\Exception as PhpMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Mailer su PHPMailer: MAIL_TRANSPORT=mail usa mail() (sendmail wrapper dell'hosting),
 * MAIL_TRANSPORT=smtp usa SMTP_HOST/PORT/USER/PASSWORD (Mailpit in sviluppo).
 */
final readonly class PhpMailerMailer implements Mailer
{
    public function __construct(private Config $config) {}

    public function send(Email $email): void
    {
        $mailer = new PHPMailer(true);
        try {
            $mailer->CharSet = PHPMailer::CHARSET_UTF8;
            $mailer->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;
            if ($this->config->get('MAIL_TRANSPORT', 'mail') === 'smtp') {
                $mailer->isSMTP();
                $mailer->Host = $this->config->get('SMTP_HOST', 'localhost');
                $mailer->Port = (int) $this->config->get('SMTP_PORT', '25');
                $mailer->Timeout = 10;
                if ($this->config->get('SMTP_USER') !== '') {
                    $mailer->SMTPAuth = true;
                    $mailer->Username = $this->config->get('SMTP_USER');
                    $mailer->Password = $this->config->get('SMTP_PASSWORD');
                }
                if ($mailer->Port === 465) {
                    $mailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                }
            } else {
                $mailer->isMail();
            }

            $mailer->setFrom($this->config->get('MAIL_FROM', 'noreply@localhost'), $this->config->get('MAIL_FROM_NAME', 'MyCms'));
            $mailer->addAddress($email->to);
            if ($email->replyTo !== null) {
                $mailer->addReplyTo($email->replyTo);
            }
            $mailer->Subject = $email->subject;
            $mailer->Body = $email->textBody;
            $mailer->isHTML(false);
            $mailer->send();
        } catch (PhpMailerException $e) {
            throw new MailException('Invio dell\'email non riuscito: ' . $e->getMessage(), 0, $e);
        }
    }
}
