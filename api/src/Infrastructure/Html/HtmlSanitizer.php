<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Html;

use HTMLPurifier;
use HTMLPurifier_Config;
use HTMLPurifier_HTMLDefinition;
use HTMLPurifier_URIDefinition;
use MyCms\Application\Settings\Settings;
use MyCms\Config;

/**
 * Sanitizzazione di ogni campo `*_html` al salvataggio (§9.1), con HTMLPurifier.
 *
 * Consentito: il sottoinsieme prodotto dall'editor (A4): paragrafi, H2–H4, enfasi, liste, citazioni,
 * tabelle, link, immagini con didascalia (`figure`), separatore, codice, iframe https solo verso
 * `content.iframe_hosts`. Le immagini esterne sono ammesse solo in https e da `content.image_hosts`;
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
        . 'iframe[src|width|height|title|frameborder|allowfullscreen],*[class]';

    /** @var array<string, HTMLPurifier> istanze per combinazione di allowlist */
    private array $purifiers = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly Config $config,
    ) {}

    /**
     * @param list<string>|null $iframeHosts null = `content.iframe_hosts` correnti
     * @param list<string>|null $imageHosts  null = `content.image_hosts` correnti
     */
    public function purify(string $html, ?array $iframeHosts = null, ?array $imageHosts = null): string
    {
        if (trim($html) === '') {
            return '';
        }
        $iframeHosts ??= $this->settings->stringList('content.iframe_hosts');
        $imageHosts ??= $this->settings->stringList('content.image_hosts');

        return trim($this->purifier($iframeHosts, $imageHosts)->purify($html));
    }

    /**
     * @param list<string> $iframeHosts
     * @param list<string> $imageHosts
     */
    private function purifier(array $iframeHosts, array $imageHosts): HTMLPurifier
    {
        $key = implode(',', $iframeHosts) . '|' . implode(',', $imageHosts);

        return $this->purifiers[$key] ??= new HTMLPurifier($this->purifierConfig($iframeHosts, $imageHosts));
    }

    /**
     * @param list<string> $iframeHosts
     * @param list<string> $imageHosts
     */
    private function purifierConfig(array $iframeHosts, array $imageHosts): HTMLPurifier_Config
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
        $config->set('HTML.DefinitionRev', 2);
        $config->set('URI.DefinitionID', 'mycms-uri-' . md5(implode(',', $imageHosts)));
        $config->set('URI.DefinitionRev', 1);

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
        }
        $uri = $config->maybeGetRawURIDefinition();
        if ($uri instanceof HTMLPurifier_URIDefinition) {
            $uri->addFilter(new ExternalImageFilter($imageHosts), $config);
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
