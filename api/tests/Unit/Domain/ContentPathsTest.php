<?php

declare(strict_types=1);

namespace MyCms\Tests\Unit\Domain;

use MyCms\Application\Content\TreePaths;
use MyCms\Application\Exception\ValidationException;
use MyCms\Application\Site\PublicArticles;
use MyCms\Domain\Content\ContentPath;
use MyCms\Domain\Content\RequestPath;
use MyCms\Domain\Content\Slug;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Generazione di slug e path (§11: unit test di slug e path), normalizzazione dei path richiesti
 * e termini della ricerca.
 */
final class ContentPathsTest extends TestCase
{
    #[Test]
    public function slugDaTitoliItaliani(): void
    {
        self::assertSame('citta-e-perche-l-uomo', Slug::generate('Città è perché L\'uomo'));
        self::assertSame('viaggio-in-moto-2026', Slug::generate('  Viaggio in moto — 2026!! '));
        self::assertSame('strasse', Slug::generate('Straße'));
        self::assertSame('', Slug::generate('!!!'));
        self::assertSame(str_repeat('a', 10), Slug::generate(str_repeat('a', 20), 10));
        self::assertSame('ab', Slug::generate('ab-----cd', 3));
    }

    #[Test]
    public function validazioneEUnicitaDegliSlug(): void
    {
        self::assertTrue(Slug::isValid('il-mio-viaggio-2'));
        foreach (['', 'Maiuscole', 'doppio--trattino', '-iniziale', 'finale-', 'spazio x', 'àccento', 'a/b'] as $invalid) {
            self::assertFalse(Slug::isValid($invalid), $invalid);
        }
        $taken = ['viaggio', 'viaggio-2'];
        self::assertSame('viaggio-3', Slug::unique('viaggio', static fn(string $s): bool => \in_array($s, $taken, true)));
        self::assertSame('nuovo', Slug::unique('nuovo', static fn(string $s): bool => false));
        self::assertSame('abc-2', Slug::unique('abcd', static fn(string $s): bool => $s === 'abcd', 5));
    }

    #[Test]
    public function prefissiEPathRelativi(): void
    {
        self::assertSame(['a/b/c', 'a/b', 'a'], ContentPath::prefixes('a/b/c'));
        self::assertSame([], ContentPath::prefixes(''));
        self::assertSame('b/c', ContentPath::relative('a/b/c', 'a'));
        self::assertSame('', ContentPath::relative('a', 'a'));
        self::assertNull(ContentPath::relative('ab/c', 'a'));
        self::assertSame('x', ContentPath::join('', 'x'));
        self::assertSame('a/x', ContentPath::join('a', 'x'));
        self::assertTrue(ContentPath::isReserved('articolo/qualcosa'));
        self::assertTrue(ContentPath::isReserved('api'));
        self::assertFalse(ContentPath::isReserved('articoli'));
    }

    #[Test]
    public function normalizzazioneDeiPathRichiesti(): void
    {
        self::assertSame('/moto/viaggi', RequestPath::normalize('/Moto//Viaggi/'));
        self::assertSame('/', RequestPath::normalize(''));
        self::assertSame('/', RequestPath::normalize('/'));
        self::assertSame('/città', RequestPath::normalize('/Citt%C3%A0'));
        self::assertSame('moto/viaggi', RequestPath::toContentPath('/moto/viaggi'));
    }

    #[Test]
    public function sorgentiDeiRedirectConQueryOrdinata(): void
    {
        self::assertSame('/index.php?id=5&option=com_content', RequestPath::normalizeSource('/Index.php?option=com_content&ID=5'));
        self::assertSame('/vecchia', RequestPath::normalizeSource('/vecchia/'));
        self::assertSame(['a' => '1', 'b' => 'x y'], RequestPath::parseQuery('A=1&b=x+y&c[]=z&&'));
    }

    #[Test]
    public function pathDiUnAlbero(): void
    {
        $slugs = [1 => 'moto', 2 => 'viaggi', 3 => 'foto', 4 => 'sport'];
        $paths = TreePaths::compute([1 => null, 2 => 1, 3 => 2, 4 => null], static fn(int $id, string $parent): string => ContentPath::join($parent, $slugs[$id]));

        self::assertSame([1 => 'moto', 2 => 'moto/viaggi', 3 => 'moto/viaggi/foto', 4 => 'sport'], $paths);
        self::assertSame([1 => 1, 2 => 2, 3 => 3, 4 => 1], TreePaths::depths([1 => null, 2 => 1, 3 => 2, 4 => null]));
    }

    #[Test]
    public function unCicloNellAlberoVieneRifiutato(): void
    {
        $this->expectException(ValidationException::class);
        TreePaths::compute([1 => 2, 2 => 1], static fn(int $id, string $parent): string => ContentPath::join($parent, "n{$id}"));
    }

    #[Test]
    public function terminiDellaRicercaSenzaOperatori(): void
    {
        self::assertSame(['moto', 'città', '2026'], PublicArticles::searchTerms('+Moto -città* "2026" a di ~>moto'));
        self::assertSame([], PublicArticles::searchTerms('a b c +-*'));
        self::assertCount(PublicArticles::SEARCH_MAX_TERMS, PublicArticles::searchTerms(implode(' ', array_map(static fn(int $i): string => "parola{$i}", range(1, 20)))));
    }

    #[Test]
    public function estrattoIntornoAlTermine(): void
    {
        $html = '<p>' . str_repeat('Lorem ipsum dolor sit amet. ', 20) . '</p><p>Il <strong>motore</strong> era caldo.</p>';
        $excerpt = PublicArticles::excerpt($html, ['motore']);

        self::assertStringContainsString('motore era caldo.', $excerpt);
        self::assertStringStartsWith('…', $excerpt);
        self::assertStringNotContainsString('<', $excerpt);
        self::assertSame('Testo breve.', PublicArticles::excerpt('<p>Testo&nbsp;breve.</p>', ['x']));
    }
}
