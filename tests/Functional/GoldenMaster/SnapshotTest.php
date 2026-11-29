<?php

namespace App\Tests\Functional\GoldenMaster;

use PHPUnit\Framework\TestCase;

/**
 * L'ordre des entrées de l'importmap et des modulepreload dépend de la façon
 * dont assets/vendor a été préparé (copie ou importmap:install) : il ne doit
 * pas changer l'instantané. Le reste de la page, lui, garde son ordre.
 */
final class SnapshotTest extends TestCase
{
    private const REFERENCE = __DIR__ . '/snapshots/actuel/nos-pizzas_diavola.txt';

    public function test_a_different_importmap_order_gives_the_same_snapshot(): void
    {
        $html = (string) file_get_contents(self::REFERENCE);
        $shuffled = self::reverseImportmapAndPreloads($html);

        self::assertNotSame($html, $shuffled, 'le mélange doit vraiment changer l’ordre');
        self::assertSame(Snapshot::normalize($html), Snapshot::normalize($shuffled));
    }

    public function test_the_sorted_importmap_stays_valid_json_with_the_same_entries(): void
    {
        $html = (string) file_get_contents(self::REFERENCE);
        $sorted = Snapshot::sortImportmap(self::reverseImportmapAndPreloads($html));

        self::assertSame(self::imports($html), self::imports($sorted));
        $keys = array_keys(self::imports($sorted, keepOrder: true));
        $expected = $keys;
        sort($expected, SORT_STRING);
        self::assertSame($expected, $keys);
    }

    public function test_only_the_importmap_and_preloads_are_reordered(): void
    {
        $html = "<ul>\n<li>b</li>\n<li>a</li>\n</ul>\n<link rel=\"stylesheet\" href=\"/b.css\">\n<link rel=\"stylesheet\" href=\"/a.css\">\n";

        self::assertSame($html, Snapshot::sortImportmap($html));
    }

    /** @return array<string, string> */
    private static function imports(string $html, bool $keepOrder = false): array
    {
        preg_match('#<script type="importmap"[^>]*>(.*?)</script>#s', $html, $m);
        $imports = json_decode($m[1], true, flags: \JSON_THROW_ON_ERROR)['imports'];
        if (!$keepOrder) {
            ksort($imports, SORT_STRING);
        }

        return $imports;
    }

    private static function reverseImportmapAndPreloads(string $html): string
    {
        $html = preg_replace_callback('#("imports": \{\n)(.*?)(\n\s*\})#s', static function (array $m): string {
            $lines = array_reverse(array_map(static fn (string $l): string => rtrim($l, ','), explode("\n", $m[2])));

            return $m[1] . implode(",\n", $lines) . $m[3];
        }, $html);

        return preg_replace_callback('#(?:^<link rel="modulepreload"[^>]*>\n)+#m', static function (array $m): string {
            return implode("\n", array_reverse(explode("\n", rtrim($m[0], "\n")))) . "\n";
        }, $html);
    }
}
