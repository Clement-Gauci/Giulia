#!/usr/bin/env php
<?php

/*
 * make env : synchronise .env.local sur .env.local.dist (voir
 * src/Maintenance/Infrastructure/EnvSynchronizer.php). Aucune valeur
 * existante n'est modifiée. Option --nettoyer : commente les clés obsolètes
 * (après copie dans .env.local.bak).
 *
 * Fonctionne sans les dépendances Composer.
 */

require __DIR__ . '/../src/Maintenance/Infrastructure/EnvFile.php';
require __DIR__ . '/../src/Maintenance/Infrastructure/EnvSynchronizer.php';

use App\Maintenance\Infrastructure\EnvSynchronizer;

$root = dirname(__DIR__);
$clean = false;
$local = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--nettoyer') {
        $clean = true;
    } elseif ($arg === '--local') {
        $local = true;
    } elseif (str_starts_with($arg, '--dossier=')) {
        $root = substr($arg, strlen('--dossier=')); // pour les tests
    } else {
        fwrite(STDERR, "Usage : php bin/env-sync.php [--local] [--nettoyer]\n");
        exit(2);
    }
}

try {
    $lines = (new EnvSynchronizer())->sync("$root/.env.local.dist", "$root/.env.local", "$root/.env", $clean, $local);
} catch (\Throwable $e) {
    fwrite(STDERR, '✖ ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo implode(PHP_EOL, $lines), PHP_EOL;
