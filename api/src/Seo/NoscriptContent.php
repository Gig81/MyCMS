<?php

declare(strict_types=1);

namespace MyCms\Seo;

/**
 * Versione senza JavaScript della pagina (§9.3): titolo del sito, menu, titolo e testo del contenuto,
 * elenchi di link. Serve ai crawler che non eseguono JavaScript e ai browser con JavaScript disattivato.
 * I campi *_html sono già sanitizzati; gli URL delle API (con slash iniziale) ricevono il prefisso di installazione.
 */
final readonly class NoscriptContent
{
    public function __construct(private string $basePath) {}

    /**
     * @param array<string, mixed> $site risposta di /api/site
     * @param array<string, mixed> $data dati della Resolution
     */
    public function render(array $site, ?string $type, array $data, string $title): string
    {
        $settings = \is_array($site['settings'] ?? null) ? $site['settings'] : [];
        $html = '<header><p><a href="' . $this->href('/') . '">' . ShellDocument::e(self::str($settings['title'] ?? '')) . '</a></p>'
            . $this->menu(\is_array($site['menu'] ?? null) ? $site['menu'] : []) . '</header><main><h1>' . ShellDocument::e($title) . '</h1>';

        $html .= match ($type) {
            'home' => $this->article(\is_array($data['article'] ?? null) ? $data['article'] : null),
            'article' => $this->article(\is_array($data['article'] ?? null) ? $data['article'] : null),
            'category' => self::str(\is_array($data['category'] ?? null) ? ($data['category']['description_html'] ?? '') : '')
                . $this->links(\is_array($data['children'] ?? null) ? $data['children'] : [])
                . $this->links(\is_array($data['articles'] ?? null) ? $data['articles'] : []),
            'tag' => $this->links(\is_array($data['articles'] ?? null) ? $data['articles'] : []),
            'search' => $this->links(\is_array($data['results'] ?? null) ? $data['results'] : []),
            'album_index' => $this->links(\is_array($data['albums'] ?? null) ? $data['albums'] : []),
            'album' => $this->album(\is_array($data['album'] ?? null) ? $data['album'] : []),
            'contact' => self::str($data['intro_html'] ?? ''),
            default => '',
        };

        return $html . '</main>';
    }

    /**
     * @param array<mixed>|null $article
     */
    private function article(?array $article): string
    {
        if ($article === null) {
            return '';
        }

        return self::str($article['intro_html'] ?? '') . self::str($article['body_html'] ?? '');
    }

    /**
     * @param array<mixed> $album
     */
    private function album(array $album): string
    {
        $html = self::str($album['description_html'] ?? '');
        $photos = \is_array($album['photos'] ?? null) ? $album['photos'] : [];
        foreach ($photos as $photo) {
            $image = \is_array($photo) && \is_array($photo['image'] ?? null) ? $photo['image'] : [];
            $url = $image['variants']['thumb']['urls'] ?? [];
            $src = \is_array($url) ? (string) (reset($url) ?: '') : '';
            if ($src !== '') {
                $html .= '<img src="' . $this->href($src) . '" alt="' . ShellDocument::e(self::str($image['alt'] ?? '')) . '" loading="lazy">';
            }
        }

        return $html;
    }

    /**
     * @param array<mixed> $items elementi con title e url
     */
    private function links(array $items): string
    {
        $html = '';
        foreach ($items as $item) {
            if (\is_array($item) && \is_string($item['url'] ?? null) && \is_string($item['title'] ?? null)) {
                $html .= '<li><a href="' . $this->href($item['url']) . '">' . ShellDocument::e($item['title']) . '</a></li>';
            }
        }

        return $html === '' ? '' : '<ul>' . $html . '</ul>';
    }

    /**
     * @param array<mixed> $items voci del menu (NavItem)
     */
    private function menu(array $items, bool $nested = false): string
    {
        $html = '';
        foreach ($items as $item) {
            if (!\is_array($item) || !\is_string($item['url'] ?? null)) {
                continue;
            }
            $children = \is_array($item['children'] ?? null) ? $this->menu($item['children'], true) : '';
            $html .= '<li><a href="' . $this->href($item['url']) . '">' . ShellDocument::e(self::str($item['title'] ?? '')) . '</a>' . $children . '</li>';
        }

        if ($html === '') {
            return '';
        }

        return $nested ? '<ul>' . $html . '</ul>' : '<nav><ul>' . $html . '</ul></nav>';
    }

    private function href(string $url): string
    {
        return ShellDocument::e(str_starts_with($url, '/') ? $this->basePath . $url : $url);
    }

    private static function str(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
