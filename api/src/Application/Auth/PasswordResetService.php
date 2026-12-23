<?php

declare(strict_types=1);

namespace MyCms\Application\Auth;

use MyCms\Application\Exception\ApiException;
use MyCms\Application\Exception\ValidationException;
use MyCms\Application\Mail\Email;
use MyCms\Application\Mail\Mailer;
use MyCms\Application\Mail\MailException;
use MyCms\Config;
use MyCms\Domain\Clock;
use MyCms\Domain\Sleeper;
use MyCms\Domain\User\PasswordPolicy;
use MyCms\Infrastructure\AfterResponse;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Persistence\AuditLog;
use MyCms\Infrastructure\Persistence\LoginAttemptRepository;
use MyCms\Infrastructure\Persistence\PasswordResetRepository;
use MyCms\Infrastructure\Persistence\SessionRepository;
use MyCms\Infrastructure\Persistence\UserRepository;
use MyCms\Infrastructure\Security\PasswordHasher;
use Psr\Log\LoggerInterface;

/**
 * Reset della password via email (A1, §9.1): token di 32 byte casuali, salvato solo come hash,
 * valido 1 ora, monouso. Le richieste sono limitate per IP e rispondono in un tempo uniforme, che l'email
 * sia registrata o no: l'email parte dopo la risposta, dove la SAPI lo permette.
 */
final readonly class PasswordResetService
{
    public const TOKEN_TTL = 3600;
    /** Oltre questo numero di token ancora validi non si inviano altre email (anti email-bombing). */
    public const MAX_PENDING = 3;
    /** Pagina della SPA che riceve il token (§8). */
    public const RESET_PATH = '/accedi/reimposta';
    /** Richieste ammesse per IP in IP_WINDOW secondi. */
    public const MAX_PER_IP = 5;
    public const IP_WINDOW = 15 * 60;
    /** Durata minima di una richiesta, in secondi. */
    public const MIN_RESPONSE_SECONDS = 1.5;
    /**
     * Le richieste si registrano in login_attempts con questo nome e success=1: non contano tra i login
     * falliti, e nessun login riuscito può usarlo ("#" non è ammesso nei nomi utente).
     */
    private const ATTEMPT_NAME = '#recupero-password';

    public function __construct(
        private UserRepository $users,
        private PasswordResetRepository $resets,
        private SessionRepository $sessions,
        private PasswordHasher $hasher,
        private PasswordPolicy $policy,
        private Mailer $mailer,
        private Database $db,
        private AuditLog $audit,
        private Clock $clock,
        private Config $config,
        private LoggerInterface $logger,
        private LoginAttemptRepository $attempts,
        private Sleeper $sleeper,
        private AfterResponse $afterResponse,
    ) {}

    /**
     * Invia il link di reset se l'email appartiene a un utente attivo. Non rivela mai se l'email
     * esiste: il chiamante risponde sempre allo stesso modo.
     *
     * @throws ApiException 429 con Retry-After oltre il limite per IP
     */
    public function request(string $email, string $ip): void
    {
        $this->checkRateLimit($ip);
        $start = (float) $this->clock->now()->format('U.u');
        $this->issue($email);
        $elapsed = (float) $this->clock->now()->format('U.u') - $start;
        $this->sleeper->sleep(max(0.0, self::MIN_RESPONSE_SECONDS - $elapsed));
    }

    private function checkRateLimit(string $ip): void
    {
        $now = $this->clock->now();
        $requests = $this->attempts->successesFor($ip, self::ATTEMPT_NAME, $now->modify('-' . self::IP_WINDOW . ' seconds'));
        if (\count($requests) >= self::MAX_PER_IP) {
            $retryAfter = max(1, $requests[\count($requests) - self::MAX_PER_IP]->getTimestamp() + self::IP_WINDOW - $now->getTimestamp());
            throw ApiException::tooManyRequests($retryAfter, \sprintf('Troppe richieste di recupero. Riprova tra %d minuti.', (int) ceil($retryAfter / 60)));
        }
        $this->attempts->record($ip, self::ATTEMPT_NAME, true, $now);
    }

    private function issue(string $email): void
    {
        $user = $this->users->findByEmail($email);
        $now = $this->clock->now();
        if ($user === null || $user->isBlocked || $this->resets->countPending($user->id, $now) >= self::MAX_PENDING) {
            return;
        }

        $token = bin2hex(random_bytes(32));
        $this->resets->create($user->id, hash('sha256', $token), $now->modify('+' . self::TOKEN_TTL . ' seconds'), $now);

        $link = $this->config->appUrl() . self::RESET_PATH . '?token=' . $token;
        $this->afterResponse->defer(function () use ($user, $link): void {
            try {
                $this->mailer->send(new Email(
                    to: $user->email,
                    subject: '[MyCms] Reimpostazione della password',
                    textBody: "Ciao {$user->displayName},\n\n"
                        . "è stata richiesta la reimpostazione della password del tuo account.\n"
                        . "Per scegliere una nuova password apri questo link entro un'ora:\n\n{$link}\n\n"
                        . "Se non hai fatto tu la richiesta, ignora questo messaggio: la password resta invariata.\n",
                ));
            } catch (MailException $e) {
                $this->logger->error('Email di reset della password non inviata', ['user_id' => $user->id, 'exception' => $e]);
            }
        });
    }

    public function reset(string $token, string $password): void
    {
        $now = $this->clock->now();
        $reset = preg_match('/^[a-f0-9]{64}$/', $token) === 1 ? $this->resets->findValid(hash('sha256', $token), $now) : null;
        $user = $reset === null ? null : $this->users->find($reset['user_id']);
        if ($reset === null || $user === null || $user->isBlocked) {
            throw ValidationException::field('token', 'Il link non è valido o è scaduto: richiedine uno nuovo.');
        }
        $error = $this->policy->check($password, $user->username, $user->email);
        if ($error !== null) {
            throw ValidationException::field('password', $error);
        }

        $this->db->transaction(function () use ($reset, $user, $password, $now): void {
            if (!$this->resets->markUsed($reset['id'], $now)) {
                throw ValidationException::field('token', 'Il link non è valido o è scaduto: richiedine uno nuovo.');
            }
            $this->resets->invalidateForUser($user->id, $now);
            $this->users->update($user->id, [
                'password_hash' => $this->hasher->hash($password),
                'must_change_password' => false,
            ], $now);
            $this->sessions->deleteForUser($user->id);
            $this->audit->record($user->id, 'password_reset', 'user', $user->id);
        });
    }
}
