<?php

declare(strict_types=1);

// Definizioni del container PHP-DI. Le classi senza definizione esplicita sono risolte per autowiring.
// I test sostituiscono Clock, Mailer e LoggerInterface (vedi tests/Support/IntegrationTestCase.php).

use MyCms\Application\Mail\Mailer;
use MyCms\Application\Visit\CountryLookup;
use MyCms\Config;
use MyCms\Domain\Clock;
use MyCms\Domain\Sleeper;
use MyCms\Domain\User\PasswordPolicy;
use MyCms\Http\Middleware\TrustedProxies;
use MyCms\Infrastructure\Geo\GeoIp;
use MyCms\Infrastructure\Logging\LoggerFactory;
use MyCms\Infrastructure\Logging\RequestContext;
use MyCms\Infrastructure\Mail\PhpMailerMailer;
use MyCms\Infrastructure\Security\PasswordHasher;
use MyCms\Infrastructure\SystemClock;
use MyCms\Infrastructure\SystemSleeper;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Log\LoggerInterface;
use Slim\Psr7\Factory\ResponseFactory;

use function DI\autowire;
use function DI\factory;

return [
    Clock::class => autowire(SystemClock::class),
    Sleeper::class => autowire(SystemSleeper::class),
    Mailer::class => autowire(PhpMailerMailer::class),
    CountryLookup::class => autowire(GeoIp::class),
    ResponseFactoryInterface::class => autowire(ResponseFactory::class),
    LoggerInterface::class => factory(static fn(Config $config, RequestContext $context): LoggerInterface => LoggerFactory::create($config, $context)),
    PasswordHasher::class => factory(static fn(Config $config): PasswordHasher => PasswordHasher::forEnvironment($config->env())),
    PasswordPolicy::class => factory(static fn(Config $config): PasswordPolicy => new PasswordPolicy($config->appRoot . '/resources/common-passwords.txt')),
    TrustedProxies::class => factory(static fn(Config $config): TrustedProxies => TrustedProxies::fromString($config->get('TRUSTED_PROXIES', '127.0.0.0/8'))),
];
