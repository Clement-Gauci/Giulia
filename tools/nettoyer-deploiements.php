<?php

/*
 * make nettoyer-deploiements : ne garde, sous var/, que le dernier build
 * (var/build/<commit> et son atelier) et la dernière copie de retour arrière
 * (var/deploiements/<date>). Tout le reste de ces deux dossiers est effacé.
 *
 *   php tools/nettoyer-deploiements.php [--racine=<dossier du projet>]
 */

declare(strict_types=1);

$root = dirname(__DIR__);
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--racine=')) {
        $root = substr($arg, strlen('--racine=')); // pour les tests
    }
}
$root = realpath($root) ?: exit("✖ Dossier introuvable.\n");

/** Efface un dossier, seulement s'il est bien sous var/build ou var/deploiements du projet. */
function remove(string $root, string $path): int
{
    $real = realpath($path);
    $allowed = [realpath("$root/var/build"), realpath("$root/var/deploiements")];
    if ($real === false || !in_array(dirname($real), array_filter($allowed), true)) {
        fwrite(STDERR, "✖ Refus d'effacer $path (hors de var/build et var/deploiements).\n");
        exit(1);
    }
    $bytes = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $item) {
        if ($item->isDir() && !$item->isLink()) {
            rmdir($item->getPathname());
        } else {
            $bytes += $item->isLink() ? 0 : $item->getSize();
            unlink($item->getPathname());
        }
    }
    rmdir($real);

    return $bytes;
}

/** @return list<string> sous-dossiers, du plus ancien au plus récent */
function dirsByAge(string $dir, string $pattern = '*'): array
{
    $dirs = array_filter(glob("$dir/$pattern", GLOB_ONLYDIR) ?: [], static fn (string $d) => !is_link($d));
    usort($dirs, static fn (string $a, string $b) => filemtime($a) <=> filemtime($b));

    return array_values($dirs);
}

$freed = 0;
$removed = [];

// Builds : le dernier (fichier var/build/dernier, sinon le plus récent) et son atelier.
$builds = array_values(array_filter(dirsByAge("$root/var/build"), static fn (string $d) => !str_starts_with(basename($d), 'atelier-')));
$last = trim((string) @file_get_contents("$root/var/build/dernier")) ?: ($builds === [] ? '' : basename(end($builds)));
foreach (dirsByAge("$root/var/build") as $dir) {
    if (basename($dir) !== $last && basename($dir) !== "atelier-$last") {
        $freed += remove($root, $dir);
        $removed[] = 'var/build/' . basename($dir);
    }
}

// Copies de retour arrière : la plus récente.
$copies = dirsByAge("$root/var/deploiements");
array_pop($copies);
foreach ($copies as $dir) {
    $freed += remove($root, $dir);
    $removed[] = 'var/deploiements/' . basename($dir);
}

echo $removed === []
    ? "✔ Rien à nettoyer.\n"
    : sprintf("✔ %d dossier(s) effacé(s), %.1f Mo libérés : %s\n", count($removed), $freed / 1048576, implode(', ', $removed));
