<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

enum BlockType: string
{
    case Html = 'html';
    case LatestArticles = 'latest_articles';
    case Login = 'login';
    case SocialLinks = 'social_links';
}
