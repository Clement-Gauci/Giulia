<?php
namespace App\Tests\Deploy;

use PHPUnit\Framework\TestCase;

/**
 * Page « Un instant… » posée pendant un déploiement (make deploy) : celle du
 * designer, autonome (aucune ressource externe, PHP ne tourne pas), servie
 * en 503 avec Retry-After 15 et Cache-Control no-store.
 */
final class MaintenancePageTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function test_the_page_is_the_designer_one_and_self_contained(): void
    {
        $page = (string) file_get_contents(self::ROOT . '/deploy/maintenance.html');

        self::assertStringContainsString('<title>Un instant… · Giulia, pizzeria à Gorges</title>', $page);
        self::assertStringContainsString('<meta name="robots" content="noindex', $page);
        // Aucune adresse externe : ni police, ni script, ni image hors de la page.
        self::assertDoesNotMatchRegularExpression('#(src|href)\s*=\s*["\']?(https?:)?//#i', $page);
        self::assertDoesNotMatchRegularExpression('#@import|url\(\s*["\']?(https?:)?//#i', $page);
        self::assertStringNotContainsString('<script src', $page);
        self::assertLessThan(100 * 1024, strlen($page));
    }

    public function test_the_503_tells_to_come_back_soon_and_is_never_cached(): void
    {
        $htaccess = (string) file_get_contents(self::ROOT . '/deploy/www/.htaccess');

        self::assertStringContainsString('ErrorDocument 503 /maintenance.html', $htaccess);
        self::assertStringContainsString('Header always set Retry-After "15" "expr=%{REQUEST_STATUS} == 503"', $htaccess);
        self::assertStringContainsString('Header always set Cache-Control "no-store" "expr=%{REQUEST_STATUS} == 503"', $htaccess);
    }
}
