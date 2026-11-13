<?php

declare(strict_types=1);

namespace MyCms\Domain\User;

enum Role: string
{
    case Admin = 'admin';
    case Registered = 'registered';
}
