<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Html;

use HTMLPurifier;
use HTMLPurifier_Config;
use HTMLPurifier_HTMLDefinition;
use HTMLPurifier_URIDefinition;
use MyCms\Application\Exception\ValidationException;
use MyCms\Application\Settings\Settings;
use MyCms\Config;

/**
 * Sanitizzazione di ogni campo `*_html` al salvataggio (§9.1), con HTMLPurifier.
 *
 * Consentito: il sottoinsieme prodotto dall'editor (A4): paragrafi, H2–H4, enfasi, liste, citazioni,
 * tabelle, link, immagini con didascalia (`figure`), separatore, codice, iframe https solo verso
 * `content.iframe_hosts`, `audio` e `video` (P19) con file della media library o https da
 * `content.media_hosts`. Le immagini esterne sono ammesse solo in https e da `content.image_hosts`;
 * quelle con URL relativo (media library) sempre. Niente `style`, script, gestori `on*`, `javascript:`,
 * `data:`, form, `object`/`embed`.
 */
final class HtmlSanitizer
{
    /** Classi usate dall'editor per allineamento e dimensione di immagini e figure. */
    public const ALLOWED_CLASSES = [
        'align-left', 'align-right', 'align-center', 'size-small', 'size-medium', 'size-full', 'embed',
    ];

    private const ALLOWED = 'p,br,h2,h3,h4,strong,b,em,i,u,s,sub,sup,small,mark,code,pre,blockquote,hr,span,div,'
        . 'ul,ol[start],li,a[href|title|target|rel],img[src|alt|width|height|title|loading],figure,figcaption,'
        . 'table,caption,thead,tbody,tfoot,tr,th[colspan|rowspan|scope],td[colspan|rowspan],'
        . 'iframe[src|width|height|title|frameborder|allowfullscreen],'
        . 'audio[src|controls|preload|loop|title],video[src|controls|preload|loop|poster|width|height|title],*[class]';

    /** @var array<string, HTMLPurifier> istanze per combinazione di allowlist */
    private array $purifiers = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly Config $config,
    ) {}

    /**
     * @param list<string>|null $iframeHosts null = `content.iframe_hosts` correnti
     * @param list<string>|null $imageHosts  null = `content.image_hosts` correnti
     * @param list<string>|null $mediaHosts  null = `content.media_hosts` correnti
     */
    public function purify(string $html, ?array $iframeHosts = null, ?array $imageHosts = null, ?array $mediaHosts = null): string
    {
        if (trim($html) === '') {
            return '';
        }
        $iframeHosts ??= $this->settings->stringList('content.iframe_hosts');
        $imageHosts ??= $this->settings->stringList('content.image_hosts');
        $mediaHosts ??= $this->settings->stringList('content.media_hosts');

        return trim($this->purifier($iframeHosts, $imageHosts, $mediaHosts)->purify($html));
    }

    /**
     * Come purify(), ma un audio o video da un host non ammesso dà un errore di validazione sul campo
     * invece di sparire in silenzio (l'admin deve sapere perché e dove aggiungere l'host).
     *
     * @param list<string>|null $iframeHosts
     * @param list<string>|null $imageHosts
     * @param list<string>|null $mediaHosts
     *
     * @throws ValidationException
     */
    public function purifyField(string $field, string $html, ?array $iframeHosts = null, ?array $imageHosts = null, ?array $mediaHosts = null): string
    {
        $mediaHosts ??= $this->settings->stringList('content.media_hosts');
        preg_match_all('#<(?:audio|video|source)\b[^>]*?\bsrc\s*=\s*(["\'])(.*?)\1#is', $html, $matches);
        foreach ($matches[2] as $url) {
            $error = self::mediaUrlError(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $mediaHosts);
            if ($error !== null) {
                throw ValidationException::field($field, $error);
            }
        }

        return $this->purify($html, $iframeHosts, $imageHosts, $mediaHosts);
    }

    /**
     * Errore per un URL di audio o video, null se ammesso: relativo (media library) oppure https verso
     * un host di `content.media_hosts`.
     *
     * @param list<string> $mediaHosts
     */
    public static function mediaUrlError(string $url, array $mediaHosts): ?string
    {
        $url = trim($url);
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) !== 1 && !str_starts_with($url, '//')) {
            return null; // relativo: file della media library
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url(str_starts_with($url, '//') ? 'https:' . $url : $url, PHP_URL_HOST));
        if ($scheme !== 'https' || $host === '') {
            return "Indirizzo audio/video non valido ({$url}): sono ammessi solo file della media library o indirizzi https://.";
        }
        if (!\in_array($host, array_map(strtolower(...), $mediaHosts), true)) {
            return "Il server «{$host}» non è tra gli host ammessi per audio e video: aggiungilo in Impostazioni → Contenuti → «Host ammessi per audio e video», poi salva di nuovo.";
        }

        return null;
    }

    /**
     * Errore per l'URL di un iframe (widget iframe, P21), null se ammesso: https verso un host di
     * `content.iframe_hosts`.
     *
     * @param list<string> $iframeHosts
     */
    public static function iframeUrlError(string $url, array $iframeHosts): ?string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($scheme !== 'https' || $host === '') {
            return 'L\'indirizzo dell\'iframe deve iniziare con https://.';
        }
        if (!\in_array($host, array_map(strtolower(...), $iframeHosts), true)) {
            return "Il server «{$host}» non è tra gli host ammessi per gli iframe: aggiungilo in Impostazioni → Contenuti → «Host ammessi negli iframe», poi salva di nuovo.";
        }

        return null;
    }

    /**
     * @param list<string> $iframeHosts
     * @param list<string> $imageHosts
     * @param list<string> $mediaHosts
     */
    private function purifier(array $iframeHosts, array $imageHosts, array $mediaHosts): HTMLPurifier
    {
        $key = implode(',', $iframeHosts) . '|' . implode(',', $imageHosts) . '|' . implode(',', $mediaHosts);

        return $this->purifiers[$key] ??= new HTMLPurifier($this->purifierConfig($iframeHosts, $imageHosts, $mediaHosts));
    }

    /**
     * @param list<string> $iframeHosts
     * @param list<string> $imageHosts
     * @param list<string> $mediaHosts
     */
    private function purifierConfig(array $iframeHosts, array $imageHosts, array $mediaHosts): HTMLPurifier_Config
    {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('HTML.Doctype', 'XHTML 1.0 Transitional');
        $config->set('HTML.Allowed', self::ALLOWED);
        $config->set('Attr.AllowedClasses', self::ALLOWED_CLASSES);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('Attr.AllowedRel', ['noopener', 'noreferrer', 'nofollow', 'me']);
        $config->set('HTML.TargetNoopener', true);
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $config->set('CSS.AllowedProperties', []);
        $config->set('Output.Newline', "\n");

        // Iframe: solo https verso gli host in allowlist (nessun host = nessun iframe).
        $config->set('HTML.SafeIframe', true);
        $config->set('URI.SafeIframeRegexp', $iframeHosts === []
            ? '%^$%'
            : '%^https://(?:' . implode('|', array_map(static fn(string $h): string => preg_quote(strtolower($h), '%'), $iframeHosts)) . ')(?:[/?#]|$)%');

        $siteHost = parse_url($this->config->appUrl(), PHP_URL_HOST);
        $config->set('URI.Host', \is_string($siteHost) ? $siteHost : null);
        $cacheDir = $this->cacheDir();
        if ($cacheDir === null) {
            $config->set('Cache.DefinitionImpl', null);
        } else {
            $config->set('Cache.SerializerPath', $cacheDir);
        }
        // Le definizioni personalizzate vanno in cache per id/revisione: incrementare la revisione
        // a ogni modifica degli elementi aggiunti qui sotto.
        $config->set('HTML.DefinitionID', 'mycms-content');
        $config->set('HTML.DefinitionRev', 3);
        $config->set('URI.DefinitionID', 'mycms-uri-' . md5(implode(',', $imageHosts) . '|' . implode(',', $mediaHosts)));
        $config->set('URI.DefinitionRev', 2);

        $definition = $config->maybeGetRawHTMLDefinition();
        if ($definition instanceof HTMLPurifier_HTMLDefinition) {
            // Elementi e attributi HTML5 prodotti dall'editor, sconosciuti al doctype di HTMLPurifier.
            $definition->addElement('figure', 'Block', 'Optional: (figcaption, Flow) | (Flow, figcaption) | Flow', 'Common');
            $definition->addElement('figcaption', 'Inline', 'Flow', 'Common');
            $definition->addElement('mark', 'Inline', 'Inline', 'Common');
            $definition->addAttribute('iframe', 'allowfullscreen', 'Bool#allowfullscreen');
            // src obbligatorio: un iframe con src rifiutato dall'allowlist viene rimosso del tutto.
            $definition->addAttribute('iframe', 'src*', 'URI#embedded');
            $definition->addAttribute('img', 'loading', 'Enum#lazy,eager');
            // Audio e video (P19): src obbligatorio (un src rifiutato rimuove l'elemento), contenuto di
            // ripiego solo testuale. Il sito li trasforma nel player (Video.js).
            $media = [
                'src*' => 'URI#embedded',
                'controls' => 'Bool#controls',
                'loop' => 'Bool#loop',
                'preload' => 'Enum#none,metadata,auto',
                'title' => 'Text',
            ];
            $definition->addElement('audio', 'Block', 'Inline', 'Common', $media);
            $definition->addElement('video', 'Block', 'Inline', 'Common', $media + [
                'poster' => 'URI#embedded',
                'width' => 'Pixels#4096',
                'height' => 'Pixels#4096',
            ]);
        }
        $uri = $config->maybeGetRawURIDefinition();
        if ($uri instanceof HTMLPurifier_URIDefinition) {
            $uri->addFilter(new ExternalImageFilter($imageHosts, $mediaHosts), $config);
        }

        return $config;
    }

    private function cacheDir(): ?string
    {
        $dir = $this->config->storagePath() . '/cache/htmlpurifier';
        if (!is_dir($dir) && !@mkdir($dir, 0o750, true) && !is_dir($dir)) {
            return null;
        }

        return is_writable($dir) ? $dir : null;
    }
}
