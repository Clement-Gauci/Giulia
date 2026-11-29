<?php

namespace App\Tests\Deploy;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * public/.htaccess : cache d'un an « immutable » pour les seuls assets à
 * empreinte d'AssetMapper. Jamais pour les photos /media, menu.pdf ou les
 * pages, dont l'adresse reste la même quand le contenu change.
 * (Vérifié aussi sur un Apache local qui imite OVH : max-age=900 écrasé.)
 */
final class AssetCacheRuleTest extends TestCase
{
    private static function pattern(): string
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/public/.htaccess');
        self::assertSame(1, preg_match('/<If "%\{REQUEST_URI\} =~ m#(.+)#">/', $htaccess, $m), 'règle <If> des assets introuvable');
        self::assertStringContainsString('Header set Cache-Control "public, max-age=31536000, immutable"', $htaccess);
        self::assertStringContainsString('AddType font/woff2 .woff2', $htaccess);

        return '#' . $m[1] . '#';
    }

    /** @return iterable<string, array{string}> */
    public static function immutable(): iterable
    {
        yield 'js' => ['/assets/app-lxWVndF.js'];
        yield 'css' => ['/assets/styles/app-R8a_Ncs.css'];
        yield 'police' => ['/assets/fonts/dmsans-400-Bs9sP8w.woff2'];
        yield 'photo de la carte' => ['/assets/images/pizzas/quattro-formaggi-sm--GbQ4Gs.webp'];
        yield 'flou' => ['/assets/images/pizzas/margherita-blur-yS1-gDK.jpg'];
        yield 'via public/ (réécriture OVH)' => ['/public/assets/app-lxWVndF.js'];
    }

    /** @return iterable<string, array{string}> */
    public static function revalidated(): iterable
    {
        yield 'photo /media' => ['/media/pizzas/tartufata-1a2b3c4d.webp'];
        yield 'photo /media réduite' => ['/media/pizzas/tartufata-1a2b3c4d-sm.webp'];
        yield 'carte PDF' => ['/menu.pdf'];
        yield 'page' => ['/nos-pizzas/margherita'];
        yield 'asset sans empreinte' => ['/assets/manifest.json'];
        yield 'robots' => ['/robots.txt'];
    }

    #[DataProvider('immutable')]
    public function test_fingerprinted_assets_are_cached_for_a_year(string $uri): void
    {
        self::assertMatchesRegularExpression(self::pattern(), $uri);
    }

    #[DataProvider('revalidated')]
    public function test_anything_else_keeps_the_default_cache(string $uri): void
    {
        self::assertDoesNotMatchRegularExpression(self::pattern(), $uri);
    }
}
