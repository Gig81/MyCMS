<?php

declare(strict_types=1);

namespace MyCms\Infrastructure;

use MyCms\Config;
use MyCms\Domain\Clock;
use MyCms\Http\Session\SessionMiddleware;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Media\MediaStorage;
use MyCms\Infrastructure\Persistence\Dates;
use MyCms\Infrastructure\Persistence\LoginAttemptRepository;
use MyCms\Infrastructure\Persistence\PasswordResetRepository;
use MyCms\Infrastructure\Persistence\SessionRepository;
use PDOException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Manutenzione senza cron (§3, §9.5): pulizia di sessioni, tentativi di login, token scaduti,
 * messaggi di contatto oltre la conservazione e cache, più l'aggiornamento di media/.htaccess. Eseguita al più una volta l'ora in coda
 * a una richiesta, oppure con "bin/mycms maintenance:run".
 */
final readonly class Maintenance
{
    public const INTERVAL = 3600;
    private const DEFAULT_RETENTION_MONTHS = 12;
    public const NOT_FOUND_RETENTION_DAYS = 90;

    public function __construct(
        private Config $config,
        private Clock $clock,
        private Database $db,
        private SessionRepository $sessions,
        private LoginAttemptRepository $loginAttempts,
        private PasswordResetRepository $passwordResets,
        private MediaStorage $media,
        private LoggerInterface $logger,
    ) {}

    /** Esegue la manutenzione se è passata almeno un'ora dall'ultima volta. Non lancia mai eccezioni. */
    public function runIfDue(): void
    {
        $dir = $this->config->storagePath() . '/cache';
        if (!is_dir($dir) && !@mkdir($dir, 0o750, true)) {
            return;
        }
        $marker = $dir . '/maintenance.lock';
        $last = @filemtime($marker);
        if ($last !== false && $this->clock->now()->getTimestamp() - $last < self::INTERVAL) {
            return;
        }

        $handle = @fopen($marker, 'c');
        if ($handle === false) {
            return;
        }
        try {
            if (!flock($handle, LOCK_EX | LOCK_NB)) {
                return; // un'altra richiesta la sta già eseguendo
            }
            touch($marker, $this->clock->now()->getTimestamp());
            $this->run();
        } catch (PDOException $e) {
            // 42S02 = tabella inesistente: DB non ancora installato (prima del setup). Nessun errore nel
            // log e marcatore rimosso, così la manutenzione riparte alla prima richiesta dopo il setup.
            if ($e->getCode() === '42S02') {
                @unlink($marker);

                return;
            }
            $this->logger->error('Manutenzione non riuscita: ' . $e->getMessage(), ['exception' => $e]);
        } catch (Throwable $e) {
            $this->logger->error('Manutenzione non riuscita: ' . $e->getMessage(), ['exception' => $e]);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @return array<string, int> righe o file eliminati per voce
     */
    public function run(): array
    {
        $now = $this->clock->now();
        $result = [
            'sessions' => $this->sessions->deleteInactiveSince($now->modify('-' . SessionMiddleware::IDLE_TIMEOUT . ' seconds')),
            'login_attempts' => $this->loginAttempts->deleteOlderThan($now->modify('-1 day')),
            'password_resets' => $this->passwordResets->deleteExpired($now->modify('-1 day')),
            'contact_messages' => $this->db->execute(
                'DELETE FROM contact_messages WHERE created_at < ?',
                [Dates::toDb($now->modify('-' . $this->retentionMonths() . ' months'))],
            ),
            // Il registro dei 404 cresce con qualunque path richiesto (anche dai bot): si tengono 90 giorni.
            'not_found_log' => $this->db->execute(
                'DELETE FROM not_found_log WHERE last_seen_at < ?',
                [Dates::toDb($now->modify('-' . self::NOT_FOUND_RETENTION_DAYS . ' days'))],
            ),
            'visit_log' => $this->purgeVisitLog(),
            'cache_files' => $this->clearExpiredCache(),
            'media_htaccess' => (int) $this->media->refreshHtaccess(),
        ];
        $this->logger->info('Manutenzione eseguita', $result);

        return $result;
    }

    /**
     * Visite già contate (P22): servono solo per il giorno corrente; si tiene anche il precedente per i
     * fusi orari. Senza la migrazione della tabella (aggiornamento non ancora completato) non fa nulla.
     */
    private function purgeVisitLog(): int
    {
        $before = $this->clock->now()->setTimezone(new \DateTimeZone($this->config->get('APP_TIMEZONE', 'Europe/Rome')))->modify('-1 day')->format('Y-m-d');
        try {
            return $this->db->execute('DELETE FROM visit_log WHERE day < ?', [$before]);
        } catch (PDOException $e) {
            if ($e->getCode() === '42S02') {
                return 0;
            }
            throw $e;
        }
    }

    private function retentionMonths(): int
    {
        $value = $this->db->fetchValue("SELECT value FROM settings WHERE `key` = 'contact.retention_months'");
        $months = \is_string($value) ? json_decode($value) : null;

        return \is_int($months) && $months > 0 ? $months : self::DEFAULT_RETENTION_MONTHS;
    }

    /** Elimina i file della cache applicativa più vecchi di un giorno (ContentCache li ricrea alla prima lettura). */
    private function clearExpiredCache(): int
    {
        $deleted = 0;
        $limit = $this->clock->now()->getTimestamp() - 86400;
        foreach (glob($this->config->storagePath() . '/cache/*.cache') ?: [] as $file) {
            if (@filemtime($file) < $limit && @unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }
}
