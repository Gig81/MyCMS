<?php

declare(strict_types=1);

namespace MyCms\Http\Action;

use MyCms\Config;
use MyCms\Seo\NoIndex;
use MyCms\Seo\SitemapBuilder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * /sitemap.xml e /robots.txt generati dal backend (§7, §9.3).
 *
 * robots.txt viene letto dai crawler solo alla radice del dominio: in una sottocartella le stesse
 * esclusioni sono garantite da X-Robots-Tag e dal meta robots della shell.
 */
final readonly class SeoFilesAction
{
    public const DISALLOW = ['/api', ...NoIndex::PAGES];

    public function __construct(
        private SitemapBuilder $sitemap,
        private Config $config,
    ) {}

    public function sitemap(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $response->getBody()->write($this->sitemap->xml());

        return $response
            ->withHeader('Content-Type', 'application/xml; charset=utf-8')
            ->withHeader('Cache-Control', 'public, max-age=3600');
    }

    public function robots(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $path = (string) parse_url($this->config->appUrl(), PHP_URL_PATH);
        $prefix = rtrim($path, '/');
        $lines = ['User-agent: *'];
        foreach (self::DISALLOW as $disallow) {
            $lines[] = 'Disallow: ' . $prefix . $disallow;
        }
        $lines[] = '';
        $lines[] = 'Sitemap: ' . $this->config->appUrl() . '/sitemap.xml';
        $response->getBody()->write(implode("\n", $lines) . "\n");

        return $response
            ->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withHeader('Cache-Control', 'public, max-age=3600');
    }
}
