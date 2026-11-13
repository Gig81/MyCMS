<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

enum BlockPosition: string
{
    case Sidebar = 'sidebar';
    case Footer = 'footer';
}
