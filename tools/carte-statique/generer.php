<?php

/**
 * Génère la carte statique de la page contact à partir des tuiles
 * OpenStreetMap (© les contributeurs d'OpenStreetMap, ODbL), une fois pour
 * toutes : le site ne dépend ensuite d'aucun service de cartes.
 *
 * Usage (depuis la racine du projet, poste de développement) :
 *   php tools/carte-statique/generer.php
 *
 * Écrit assets/images/carte/giulia-1x.webp (560×210) et giulia-2x.webp
 * (1120×420). Le centre de l'image est exactement l'établissement : le
 * marqueur, posé en HTML au centre du cadre, tombe donc pile dessus.
 * Nécessite curl et ImageMagick (`magick`) avec WebP.
 */

const LATITUDE = 47.1002191;
const LONGITUDE = -1.3070557;
// Zoom des tuiles pour l'image 2x : équivaut au zoom 16 de l'ancienne carte en 1x.
const ZOOM = 17;
const WIDTH_2X = 1120;
const HEIGHT_2X = 420;
const TILE = 256;
// Politique d'usage des tuiles OSM : un User-Agent identifiable, un usage ponctuel.
const USER_AGENT = 'giulia-pizza-gorges.fr carte statique (generation ponctuelle)';

$root = dirname(__DIR__, 2);
$out = $root . '/assets/images/carte';
$work = sys_get_temp_dir() . '/giulia-carte-' . getmypid();
@mkdir($work, 0700, true);
@mkdir($out, 0755, true);

// Coordonnées en pixels « monde » au zoom choisi (projection Web Mercator).
$scale = TILE * 2 ** ZOOM;
$x = (LONGITUDE + 180) / 360 * $scale;
$sin = sin(deg2rad(LATITUDE));
$y = (0.5 - log((1 + $sin) / (1 - $sin)) / (4 * M_PI)) * $scale;

$left = (int) floor($x - WIDTH_2X / 2);
$top = (int) floor($y - HEIGHT_2X / 2);
$tileX0 = intdiv($left, TILE);
$tileY0 = intdiv($top, TILE);
$tileX1 = intdiv($left + WIDTH_2X - 1, TILE);
$tileY1 = intdiv($top + HEIGHT_2X - 1, TILE);

$rows = [];
for ($ty = $tileY0; $ty <= $tileY1; $ty++) {
    $row = [];
    for ($tx = $tileX0; $tx <= $tileX1; $tx++) {
        $file = sprintf('%s/%d-%d.png', $work, $tx, $ty);
        $url = sprintf('https://tile.openstreetmap.org/%d/%d/%d.png', ZOOM, $tx, $ty);
        run(['curl', '-sSf', '-A', USER_AGENT, '-o', $file, $url]);
        $row[] = $file;
        usleep(300_000); // poli envers les serveurs de tuiles
    }
    $rows[] = $row;
}

// Assemblage des tuiles, recadrage centré sur l'établissement.
$mosaic = $work . '/mosaique.png';
$args = ['magick'];
foreach ($rows as $row) {
    $args = [...$args, '(', ...$row, '+append', ')'];
}
run([...$args, '-append', $mosaic]);

$crop = sprintf('%dx%d+%d+%d', WIDTH_2X, HEIGHT_2X, $left - $tileX0 * TILE, $top - $tileY0 * TILE);
// Tons clairs et chauds, proches de l'ancien fond « Voyager » : couleurs
// adoucies, image éclaircie, légère teinte crème.
$styled = $work . '/carte-2x.png';
run(['magick', $mosaic, '-crop', $crop, '+repage',
    '-modulate', '106,45,100',
    '-fill', '#f4ede1', '-colorize', '12',
    $styled]);

run(['magick', $styled, '-quality', '72', '-define', 'webp:method=6', $out . '/giulia-2x.webp']);
run(['magick', $styled, '-resize', '50%', '-quality', '78', '-define', 'webp:method=6', $out . '/giulia-1x.webp']);

foreach (glob($work . '/*') as $f) {
    unlink($f);
}
rmdir($work);

foreach (['giulia-1x.webp', 'giulia-2x.webp'] as $name) {
    printf("%s : %d octets\n", 'assets/images/carte/' . $name, filesize($out . '/' . $name));
}

/** @param list<string> $command */
function run(array $command): void
{
    $process = proc_open($command, [1 => STDOUT, 2 => STDERR], $pipes);
    if (!is_resource($process) || proc_close($process) !== 0) {
        fwrite(STDERR, 'Échec : ' . implode(' ', $command) . "\n");
        exit(1);
    }
}
