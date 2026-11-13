<?php

declare(strict_types=1);

namespace MyCms\Http\Middleware;

/**
 * Elenco di reti (CIDR IPv4/IPv6) da cui si accettano gli header X-Forwarded-* (TRUSTED_PROXIES).
 */
final readonly class TrustedProxies
{
    /**
     * @param list<array{0: string, 1: int}> $networks indirizzo binario e lunghezza del prefisso
     */
    private function __construct(private array $networks) {}

    public static function fromString(string $list): self
    {
        $networks = [];
        foreach (explode(',', $list) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            $parts = explode('/', $entry, 2);
            $address = $parts[0];
            $bits = $parts[1] ?? null;
            $binary = @inet_pton($address);
            if ($binary === false) {
                continue;
            }
            $max = \strlen($binary) * 8;
            $prefix = $bits === null ? $max : (int) $bits;
            if ($prefix < 0 || $prefix > $max) {
                continue;
            }
            $networks[] = [$binary, $prefix];
        }

        return new self($networks);
    }

    public function contains(string $ip): bool
    {
        $binary = @inet_pton($ip);
        if ($binary === false) {
            return false;
        }
        foreach ($this->networks as [$network, $prefix]) {
            if (\strlen($network) !== \strlen($binary)) {
                continue;
            }
            $bytes = intdiv($prefix, 8);
            if (substr($binary, 0, $bytes) !== substr($network, 0, $bytes)) {
                continue;
            }
            $remainder = $prefix % 8;
            if ($remainder === 0) {
                return true;
            }
            $mask = (0xFF << (8 - $remainder)) & 0xFF;
            if ((\ord($binary[$bytes]) & $mask) === (\ord($network[$bytes]) & $mask)) {
                return true;
            }
        }

        return false;
    }
}
