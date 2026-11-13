<?php

declare(strict_types=1);

namespace MyCms;

use DI\ContainerBuilder;
use MyCms\Http\BasePath;
use MyCms\Http\PublicPath;
use Psr\Container\ContainerInterface;

/**
 * Container condiviso da applicazione web (Kernel) e CLI (bin/mycms).
 */
final class ContainerFactory
{
    /**
     * @param array<string, mixed> $overrides definizioni che sostituiscono quelle di config/container.php (test)
     */
    public static function create(Config $config, ?BasePath $basePath = null, array $overrides = []): ContainerInterface
    {
        $builder = new ContainerBuilder();
        $builder->addDefinitions([
            Config::class => $config,
            BasePath::class => $basePath ?? BasePath::fromString(''),
            // Per la CLI: la cartella pubblica del layout (repository: api/public; pacchetto: la cartella
            // che contiene app/). L'app web la sostituisce con quella di index.php (Kernel).
            PublicPath::class => new PublicPath(is_file($config->appRoot . '/public/index.php') ? $config->appRoot . '/public' : \dirname($config->appRoot)),
        ]);
        $builder->addDefinitions($config->appRoot . '/config/container.php');
        if ($overrides !== []) {
            $builder->addDefinitions($overrides);
        }

        return $builder->build();
    }
}
