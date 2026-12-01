<?php

declare(strict_types=1);

namespace MyCms\Domain\Content;

/**
 * Tipi di blocco (A11, A18). Gli stessi tipi valgono per i widget della colonna destra di un singolo
 * contenuto (P21).
 */
enum BlockType: string
{
    case Html = 'html';
    case LatestArticles = 'latest_articles';
    case Login = 'login';
    case SocialLinks = 'social_links';
    case Iframe = 'iframe';
    case Audio = 'audio';
    case Video = 'video';
    case Image = 'image';
    case Gallery = 'gallery';
    case VisitCounter = 'visit_counter';
}
