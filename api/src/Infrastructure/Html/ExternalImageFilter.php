<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Html;

use HTMLPurifier_Config;
use HTMLPurifier_Context;
use HTMLPurifier_URI;
use HTMLPurifier_URIFilter;

/**
 * Risorse incorporate da host esterni: solo https. Le immagini (anche il `poster` dei video) solo da
 * `content.image_hosts`, il `src` di audio e video solo da `content.media_hosts`.
 * Gli URL relativi (media library) e quelli verso l'host del sito restano ammessi.
 * Un elemento senza `src` valido viene rimosso da HTMLPurifier. Gli iframe hanno la loro
 * allowlist (URI.SafeIframeRegexp) e qui non sono toccati.
 */
final class ExternalImageFilter extends HTMLPurifier_URIFilter
{
    /** @var string */
    public $name = 'MyCmsExternalImages';

    /** @var array<string, true> */
    private array $hosts;

    /** @var array<string, true> */
    private array $mediaHosts;

    /**
     * @param list<string> $hosts      host delle immagini
     * @param list<string> $mediaHosts host di audio e video
     */
    public function __construct(array $hosts, array $mediaHosts = [])
    {
        $this->hosts = array_fill_keys(array_map(strtolower(...), $hosts), true);
        $this->mediaHosts = array_fill_keys(array_map(strtolower(...), $mediaHosts), true);
    }

    /**
     * @param HTMLPurifier_URI     $uri
     * @param HTMLPurifier_Config  $config
     * @param HTMLPurifier_Context $context
     */
    public function filter(&$uri, $config, $context): bool
    {
        if (!$context->get('EmbeddedURI', true)) {
            return true; // link normali: nessuna restrizione di host
        }
        $token = $context->get('CurrentToken', true);
        if ($token instanceof \HTMLPurifier_Token_Tag && $token->name === 'iframe') {
            return true;
        }
        if ($uri->host === null || $uri->host === '') {
            return $uri->scheme === null; // URL relativo; vieta data: e simili
        }
        $siteHost = $config->get('URI.Host');
        if (\is_string($siteHost) && strtolower($uri->host) === strtolower($siteHost)) {
            return true;
        }
        $isMediaSource = $token instanceof \HTMLPurifier_Token_Tag
            && \in_array($token->name, ['audio', 'video'], true)
            && $context->get('CurrentAttr', true) === 'src';
        $allowed = $isMediaSource ? $this->mediaHosts : $this->hosts;

        return $uri->scheme === 'https' && isset($allowed[strtolower($uri->host)]);
    }
}
