<?php

declare(strict_types=1);

namespace MyCms\Tests\Support;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use MyCms\Application\Mail\Mailer;
use MyCms\Config;
use MyCms\ContainerFactory;
use MyCms\Domain\Clock;
use MyCms\Domain\Sleeper;
use MyCms\Domain\User\Role;
use MyCms\Domain\User\User;
use MyCms\Http\BasePath;
use MyCms\Infrastructure\Database\Database;
use MyCms\Infrastructure\Database\Migrator;
use MyCms\Infrastructure\Persistence\UserRepository;
use MyCms\Infrastructure\Security\PasswordHasher;
use MyCms\Kernel;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\UploadedFile;

/**
 * Base dei test di integrazione: girano su un MySQL reale (database <DB_NAME>_test, oppure
 * DB_TEST_NAME), ricreato dalle migrazioni una volta per esecuzione e svuotato prima di ogni test.
 *
 * Le richieste passano dall'intera applicazione Slim (middleware compresi), con un cookie jar
 * e l'header CSRF aggiunto in automatico quando la sessione ha un token.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected const PASSWORD = 'Una-password-lunga-e-sicura!';
    private const KEEP_TABLES = ['phinxlog'];

    private static bool $schemaReady = false;

    protected FrozenClock $clock;
    protected InMemoryMailer $mailer;
    protected FakeSleeper $sleeper;
    protected TestHandler $logs;
    protected Config $config;
    protected string $basePath = '';
    /** @var array<string, string> */
    protected array $cookies = [];
    protected ?string $csrfToken = null;
    /** @var array<string, string> parametri server di ogni richiesta (REMOTE_ADDR ...) */
    protected array $server = ['REMOTE_ADDR' => '203.0.113.10'];

    /** @var App<ContainerInterface>|null */
    private ?App $app = null;

    protected function setUp(): void
    {
        $this->clock = new FrozenClock();
        $this->mailer = new InMemoryMailer();
        $this->sleeper = new FakeSleeper();
        $this->logs = new TestHandler();
        $this->config = self::testConfig();

        $db = $this->container()->get(Database::class);
        $migrator = $this->container()->get(Migrator::class);
        \assert($db instanceof Database && $migrator instanceof Migrator);
        // Anche se manca: un test (SetupTest) parte da un DB vuoto.
        if (!self::$schemaReady || !$migrator->isInstalled()) {
            self::recreateSchema($db, $this->container());
            self::$schemaReady = true;
        }
        self::truncateAll($db->pdo());
        // La cache dei contenuti su file sopravvive al DB svuotato: va svuotata anche lei.
        foreach (glob($this->config->storagePath() . '/cache/content-*.cache') ?: [] as $file) {
            @unlink($file);
        }
        self::removeDirectory($this->config->get('MEDIA_PATH'));
    }

    private static function removeDirectory(string $dir): void
    {
        if ($dir === '' || !is_dir($dir) || !str_starts_with($dir, sys_get_temp_dir())) {
            return;
        }
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            \assert($item instanceof \SplFileInfo);
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    /**
     * @param array<string, string> $values
     */
    protected function withConfig(array $values): void
    {
        $this->config = $this->config->with($values);
        $this->app = null;
        $this->containerInstance = null;
    }

    /** Simula l'installazione in una sottocartella: l'app viene ricreata con il nuovo prefisso. */
    protected function withBasePath(string $basePath): void
    {
        $this->basePath = $basePath;
        $this->app = null;
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $server  parametri server; le chiavi HTTP_* diventano anche header
     */
    protected function request(string $method, string $path, mixed $json = null, array $headers = [], array $server = []): TestResponse
    {
        $serverParams = $server + $this->server;
        $request = (new ServerRequestFactory())->createServerRequest($method, $this->basePath . $path, $serverParams);
        foreach ($serverParams as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $request = $request->withHeader(str_replace('_', '-', substr($key, 5)), $value);
            }
        }
        if ($json !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody((new StreamFactory())->createStream(json_encode($json, JSON_THROW_ON_ERROR)));
        }
        if ($this->csrfToken !== null && !\in_array($method, ['GET', 'HEAD'], true) && !isset($headers['X-CSRF-Token'])) {
            $headers['X-CSRF-Token'] = $this->csrfToken;
        }
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($this->cookies !== []) {
            $request = $request->withCookieParams($this->cookies);
        }

        $response = $this->app()->handle($request);
        OpenApiContract::assertResponse($method, $path, $response);
        $this->storeCookies($response->getHeader('Set-Cookie'));
        $result = new TestResponse($response);

        $token = str_contains($response->getHeaderLine('Content-Type'), 'json') && (string) $response->getBody() !== '' ? $result->get('csrf_token') : null;
        if (\is_string($token)) {
            $this->csrfToken = $token;
        }

        return $result;
    }

    /**
     * POST multipart con un file (come l'upload della media library) e campi di testo.
     *
     * @param array<string, string> $fields
     */
    protected function upload(string $path, string $file, ?string $clientName = null, array $fields = [], int $error = UPLOAD_ERR_OK): TestResponse
    {
        $serverParams = $this->server;
        $request = (new ServerRequestFactory())->createServerRequest('POST', $this->basePath . $path, $serverParams)
            ->withUploadedFiles(['file' => new UploadedFile($file, $clientName ?? basename($file), null, (int) @filesize($file), $error)])
            ->withParsedBody($fields);
        if ($this->csrfToken !== null) {
            $request = $request->withHeader('X-CSRF-Token', $this->csrfToken);
        }
        if ($this->cookies !== []) {
            $request = $request->withCookieParams($this->cookies);
        }
        $response = $this->app()->handle($request);
        OpenApiContract::assertResponse('POST', $path, $response);
        $this->storeCookies($response->getHeader('Set-Cookie'));

        return new TestResponse($response);
    }

    /** Cartella dei media dei test (MEDIA_PATH). */
    protected function mediaPath(): string
    {
        return $this->config->get('MEDIA_PATH');
    }

    /** Ottiene il token CSRF come farebbe la SPA prima del login. */
    protected function fetchCsrfToken(): string
    {
        $this->request('GET', '/api/auth/csrf')->assertStatus(200);
        \assert(\is_string($this->csrfToken));

        return $this->csrfToken;
    }

    protected function login(string $username, string $password = self::PASSWORD): TestResponse
    {
        $this->fetchCsrfToken();

        return $this->request('POST', '/api/auth/login', ['username' => $username, 'password' => $password]);
    }

    protected function logout(): void
    {
        $this->cookies = [];
        $this->csrfToken = null;
    }

    /**
     * @param array{role?: Role, is_blocked?: bool, must_change_password?: bool, email?: string, password?: string} $options
     */
    protected function createUser(string $username, array $options = []): User
    {
        $users = $this->container()->get(UserRepository::class);
        $hasher = $this->container()->get(PasswordHasher::class);
        \assert($users instanceof UserRepository && $hasher instanceof PasswordHasher);
        $id = $users->insert([
            'username' => $username,
            'email' => $options['email'] ?? "{$username}@example.com",
            'display_name' => ucfirst($username),
            'password_hash' => $hasher->hash($options['password'] ?? self::PASSWORD),
            'role' => $options['role'] ?? Role::Registered,
            'is_blocked' => $options['is_blocked'] ?? false,
            'must_change_password' => $options['must_change_password'] ?? false,
        ], $this->clock->now());

        return $users->find($id) ?? throw new RuntimeException('Utente non creato');
    }

    /**
     * @param array{is_blocked?: bool, must_change_password?: bool, email?: string, password?: string} $options
     */
    protected function createAdmin(string $username = 'admin', array $options = []): User
    {
        return $this->createUser($username, ['role' => Role::Admin] + $options);
    }

    protected function loginAsAdmin(string $username = 'admin'): User
    {
        $admin = $this->createAdmin($username);
        $this->login($username)->assertStatus(200);

        return $admin;
    }

    protected function db(): Database
    {
        $db = $this->container()->get(Database::class);
        \assert($db instanceof Database);

        return $db;
    }

    protected function container(): ContainerInterface
    {
        return $this->app()->getContainer();
    }

    /**
     * @return App<ContainerInterface>
     */
    protected function app(): App
    {
        return $this->app ??= Kernel::create(
            $this->config,
            sys_get_temp_dir(),
            BasePath::fromString($this->basePath),
            [
                Clock::class => $this->clock,
                Mailer::class => $this->mailer,
                Sleeper::class => $this->sleeper,
                LoggerInterface::class => new Logger('test', [$this->logs]),
            ],
        );
    }

    /** Per i test che usano il container senza l'app HTTP (es. comandi CLI). */
    private ?ContainerInterface $containerInstance = null;

    protected function standaloneContainer(): ContainerInterface
    {
        return $this->containerInstance ??= ContainerFactory::create($this->config, null, [
            Clock::class => $this->clock,
            Mailer::class => $this->mailer,
            LoggerInterface::class => new Logger('test', [$this->logs]),
        ]);
    }

    private static function testConfig(): Config
    {
        $base = Config::load(\dirname(__DIR__, 2));
        $name = $base->get('DB_TEST_NAME', $base->get('DB_NAME', 'mycms') . '_test');
        if (!str_ends_with($name, '_test')) {
            throw new RuntimeException("Il database dei test deve terminare con _test (trovato: {$name}).");
        }

        return $base->with([
            'APP_ENV' => 'test',
            'APP_URL' => 'https://www.example.com/cms',
            'DB_NAME' => $name,
            'TRUSTED_PROXIES' => '127.0.0.0/8',
            'SESSION_NAME' => 'mycms_sid',
            'SETUP_TOKEN' => '',
            // Come in CI, dove non c'è un .env: i test che la usano la impostano con withConfig().
            'APP_KEY' => '',
            'STORAGE_PATH' => sys_get_temp_dir() . '/mycms-test-storage',
            'MEDIA_PATH' => sys_get_temp_dir() . '/mycms-test-media',
        ]);
    }

    private static function recreateSchema(Database $db, ContainerInterface $container): void
    {
        $pdo = $db->pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::tableNames($pdo) as $table) {
            $pdo->exec('DROP TABLE `' . $table . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $migrator = $container->get(Migrator::class);
        \assert($migrator instanceof Migrator);
        $migrator->migrate();
    }

    private static function truncateAll(PDO $pdo): void
    {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::tableNames($pdo) as $table) {
            if (!\in_array($table, self::KEEP_TABLES, true)) {
                $pdo->exec('TRUNCATE TABLE `' . $table . '`');
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * @return list<string>
     */
    protected static function tableNames(PDO $pdo): array
    {
        $statement = $pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()');

        return $statement === false ? [] : array_values(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * @param array<string> $headers
     */
    private function storeCookies(array $headers): void
    {
        foreach ($headers as $header) {
            [$pair] = explode(';', $header, 2);
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            if ($value === '' || stripos($header, 'Max-Age=0') !== false) {
                unset($this->cookies[$name]);
            } else {
                $this->cookies[$name] = $value;
            }
        }
    }
}
