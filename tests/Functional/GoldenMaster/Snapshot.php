<?php

namespace App\Tests\Functional\GoldenMaster;

use PHPUnit\Framework\Assert;

/** Instantanés du golden master : normalisation et comparaison (ou régénération). */
final class Snapshot
{
    /**
     * Neutralise ce qui varie sans que le contenu change : empreintes des
     * assets, date de modification du PDF, jeton anti-spam horodaté et nom du
     * champ leurre (renouvelé chaque jour), année courante du pied de page,
     * profiler.
     */
    public static function normalize(string $html): string
    {
        $html = preg_replace('#(/assets/[^"\'\s]+?)-[A-Za-z0-9_-]{7,}(\.[a-z0-9]+)#', '$1-EMPREINTE$2', $html);
        $html = preg_replace('#(menu\.pdf)\?v=\d+#', '$1?v=MTIME', $html);
        $html = preg_replace('#(name="contact\[ts\]"[^>]*value=")[^"]*"#', '$1JETON"', $html);
        $html = preg_replace('#(value=")[^"]*("[^>]*name="contact\[ts\]")#', '$1JETON$2', $html);
        $html = preg_replace('#site_[0-9a-f]{8}\b#', 'site_LEURRE', $html);
        $html = str_replace('© ' . date('Y') . ' ', '© ANNEE ', $html);
        $html = preg_replace('#<div id="sfwdt.*$#s', '', $html);

        return self::sortImportmap($html);
    }

    /**
     * L'ordre des entrées de l'importmap et des <link rel="modulepreload">
     * dépend de l'ordre de lecture des fichiers d'assets/vendor (copié ou
     * installé) : sans effet pour le navigateur (l'importmap est un objet ; le
     * préchargement ne change que l'ordre des téléchargements). On les trie,
     * et eux seuls, pour que l'instantané n'en dépende pas.
     */
    public static function sortImportmap(string $html): string
    {
        $html = preg_replace_callback(
            '#(<script type="importmap"[^>]*>\s*\{\s*"imports": \{\n)(.*?)(\n\s*\})#s',
            static function (array $m): string {
                $lines = array_map(static fn (string $l): string => rtrim($l, ','), explode("\n", $m[2]));
                sort($lines, SORT_STRING);

                return $m[1] . implode(",\n", $lines) . $m[3];
            },
            $html,
        );

        return preg_replace_callback(
            '#(?:^[ \t]*<link rel="modulepreload"[^>]*>\n)+#m',
            static function (array $m): string {
                $lines = explode("\n", rtrim($m[0], "\n"));
                sort($lines, SORT_STRING);

                return implode("\n", $lines) . "\n";
            },
            $html,
        );
    }

    /** Compare à l'instantané ; GOLDEN_MASTER_UPDATE=1 le réécrit (rendu voulu et validé seulement). */
    public static function assertMatches(string $file, string $actual, string $message): void
    {
        if (getenv('GOLDEN_MASTER_UPDATE') === '1') {
            @mkdir(dirname($file), 0777, true);
            file_put_contents($file, $actual);
            Assert::markTestSkipped('Instantané régénéré : ' . $file);
        }

        Assert::assertFileExists($file, 'Instantané manquant : lancer avec GOLDEN_MASTER_UPDATE=1.');
        Assert::assertSame(file_get_contents($file), $actual, $message);
    }
}
