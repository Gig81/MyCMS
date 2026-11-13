<?php

declare(strict_types=1);

namespace MyCms\Cli;

final class Commands
{
    public const ALL = [
        MigrateCommand::class,
        AdminCreateCommand::class,
        KeyGenerateCommand::class,
        BackupDbCommand::class,
        MaintenanceRunCommand::class,
        SeedDemoCommand::class,
    ];
}
