<?php

namespace App\Tests\Access\UI;

use PHPUnit\Framework\TestCase;

/** Le dashboard ne charge rien depuis un service externe (polices comprises). */
final class AdminStylesTest extends TestCase
{
    public function test_no_admin_stylesheet_references_an_external_url(): void
    {
        $files = glob(dirname(__DIR__, 3) . '/assets/styles/admin/*.css');
        self::assertNotEmpty($files);

        foreach ($files as $file) {
            $css = (string) file_get_contents($file);
            self::assertDoesNotMatchRegularExpression('#(?:url\(|@import)\s*["\']?\s*(?:https?:)?//#i', $css, basename($file) . ' charge une ressource externe.');
            self::assertStringNotContainsStringIgnoringCase('fonts.googleapis', $css, basename($file));
        }
    }
}
