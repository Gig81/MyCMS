<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

enum ArticleStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Trashed = 'trashed';
}
