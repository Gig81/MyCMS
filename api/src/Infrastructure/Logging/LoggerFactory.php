<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Logging;

use Monolog\Handler\ErrorLogHandler;
use Monolog\Handler\NullHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use MyCms\Config;
use Psr\Log\LoggerInterface;

/**
 * Monolog su file a rotazione giornaliera in storage/logs, conservati 14 giorni (§9.5).
 */
final class LoggerFactory
{
    public static function create(Config $config, RequestContext $context): LoggerInterface
    {
        $logger = new Logger('mycms');

        if ($config->isTest()) {
            return $logger->pushHandler(new NullHandler());
        }

        $level = $config->isProduction() ? Level::Info : Level::Debug;
        $dir = $config->storagePath() . '/logs';
        if ((is_dir($dir) || @mkdir($dir, 0o750, true)) && is_writable($dir)) {
            $logger->pushHandler(new RotatingFileHandler($dir . '/app.log', 14, $level, filePermission: 0o640));
        } else {
            // Cartella non scrivibile: meglio il log di PHP che perdere gli errori.
            $logger->pushHandler(new ErrorLogHandler(level: $level));
        }

        $logger->pushProcessor(static function (LogRecord $record) use ($context): LogRecord {
            $record->extra['trace_id'] = $context->traceId;
            if ($context->clientIp !== '') {
                $record->extra['ip'] = $context->clientIp;
            }
            if ($context->userId !== null) {
                $record->extra['user_id'] = $context->userId;
            }

            return $record;
        });

        return $logger;
    }
}
