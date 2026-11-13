<?php

declare(strict_types=1);

namespace MyCms\Tests\Unit\Http;

use MyCms\Http\Middleware\TrustedProxies;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TrustedProxiesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function cases(): iterable
    {
        yield 'loopback in /8' => ['127.0.0.0/8', '127.0.0.2', true];
        yield 'fuori da /8' => ['127.0.0.0/8', '128.0.0.1', false];
        yield 'rete docker /12' => ['127.0.0.0/8,172.16.0.0/12', '172.19.0.4', true];
        yield 'appena fuori da /12' => ['172.16.0.0/12', '172.32.0.1', false];
        yield 'prefisso non multiplo di 8' => ['192.168.1.128/25', '192.168.1.200', true];
        yield 'prefisso non multiplo di 8, fuori' => ['192.168.1.128/25', '192.168.1.100', false];
        yield 'indirizzo singolo' => ['10.0.0.1', '10.0.0.1', true];
        yield 'ipv6' => ['::1/128,fd00::/8', 'fd12::1', true];
        yield 'ipv4 non confrontato con ipv6' => ['::/0', '127.0.0.1', false];
        yield 'voci non valide ignorate' => ['nonsense, 300.1.1.1/8, 10.0.0.0/99', '10.0.0.1', false];
        yield 'ip non valido' => ['0.0.0.0/0', 'non-un-ip', false];
    }

    #[Test]
    #[DataProvider('cases')]
    public function riconosceLeRetiFidate(string $list, string $ip, bool $expected): void
    {
        self::assertSame($expected, TrustedProxies::fromString($list)->contains($ip));
    }
}
