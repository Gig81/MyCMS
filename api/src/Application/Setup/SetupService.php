<?php

declare(strict_types=1);

namespace MyCms\Application\Setup;

use MyCms\Application\Auth\LoginRateLimiter;
use MyCms\Application\Exception\ApiException;
use MyCms\Application\User\UserData;
use MyCms\Application\User\UserService;
use MyCms\Config;
use MyCms\Domain\User\Role;
use MyCms\Domain\User\User;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Database\Migrator;
use MyCms\Infrastructure\Persistence\UserRepository;

/**
 * Setup web del primo admin (S2): attivo solo se non esiste alcun admin e SETUP_TOKEN è definito
 * (almeno 16 caratteri). Dopo la creazione risponde 404 per sempre, anche se il token resta in .env.
 *
 * Al primo deploy il DB è vuoto e sull'hosting non c'è SSH: verificato il token, il setup applica
 * le migrazioni mancanti prima di creare l'admin. Le migrazioni successive passano da
 * POST /api/admin/system/migrate.
 */
final readonly class SetupService
{
    public const MIN_TOKEN_LENGTH = 16;
    /** "Username" con cui i tentativi di setup finiscono in login_attempts, per il rate limit. */
    private const RATE_LIMIT_KEY = '__setup__';

    public function __construct(
        private Config $config,
        private UserRepository $users,
        private UserService $userService,
        private LoginRateLimiter $rateLimiter,
        private Migrator $migrator,
        private Database $db,
    ) {}

    public function isAvailable(): bool
    {
        return \strlen($this->config->get('SETUP_TOKEN')) >= self::MIN_TOKEN_LENGTH
            && (!$this->migrator->isInstalled() || !$this->users->adminExists());
    }

    public function createFirstAdmin(string $token, UserData $data, string $ip): User
    {
        if (!$this->isAvailable()) {
            throw ApiException::notFound();
        }
        $tokenValid = hash_equals($this->config->get('SETUP_TOKEN'), $token);

        if (!$this->migrator->isInstalled()) {
            // DB vuoto: niente tabella login_attempts, quindi niente rate limit su questo primo passo.
            if (!$tokenValid) {
                throw ApiException::forbidden('invalid-setup-token', 'Token di setup non valido.');
            }
            $this->migrator->migrate();
        }

        $this->rateLimiter->check($ip, self::RATE_LIMIT_KEY);
        if (!$tokenValid) {
            $this->rateLimiter->record($ip, self::RATE_LIMIT_KEY, false);

            throw ApiException::forbidden('invalid-setup-token', 'Token di setup non valido.');
        }
        $this->migrator->migrate();

        // Lock con nome: due richieste concorrenti non possono creare due "primi" admin.
        $locked = (int) $this->db->fetchValue("SELECT GET_LOCK('mycms_setup', 5)") === 1;
        try {
            if (!$locked || $this->users->adminExists()) {
                throw ApiException::notFound();
            }
            $user = $this->userService->create($data->withRole(Role::Admin), actorId: null);
        } finally {
            if ($locked) {
                $this->db->fetchValue("SELECT RELEASE_LOCK('mycms_setup')");
            }
        }
        $this->rateLimiter->record($ip, self::RATE_LIMIT_KEY, true);

        return $user;
    }
}
