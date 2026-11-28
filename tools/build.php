<?php

/*
 * make build : construit le site prêt à envoyer sur l'hébergement (dossier
 * www/ du serveur), à partir du DERNIER COMMIT.
 *
 *   php -d phar.readonly=0 tools/build.php
 *
 * Deux dossiers NEUFS par commit sous var/build/, jamais rien de supprimé :
 * - atelier-<commit>/ : copie de travail (dépendances sans outils de dev,
 *   compilation des assets, source du phar) ;
 * - <commit>/ : le résultat, à partir d'une liste blanche.
 * Les anciens builds peuvent être effacés à la main (var/ n'est pas versionné).
 *
 * vendor/ est livré en un seul fichier vendor.phar, comme le site tourne en
 * production : quelques fichiers à envoyer au lieu de plusieurs milliers.
 */

declare(strict_types=1);

/** Fichiers lus à l'exécution, vérifiés dans chaque build (motifs glob). */
const REQUIRED_RUNTIME_FILES = [
    'public/index.php', 'public/.htaccess', 'public/menu.pdf', 'public/assets/manifest.json',
    'config/giulia/establishment.yaml', 'config/giulia/legal.yaml',
    'migrations/Version*.php', 'migrations/reprise/*.yaml',
    'templates/access/emails/images/giulia-logo-mail.png',
    '.htaccess', '.ovhconfig', '.env', '.env.local.dist', 'composer.json',
];

const RUNTIME_FILES = ['.env', '.env.local.dist', 'composer.json', 'config', 'migrations', 'public', 'src', 'templates'];

$root = dirname(__DIR__);
chdir($root);

function run(string $command): string
{
    exec($command . ' 2>&1', $output, $code);
    if ($code !== 0) {
        fwrite(STDERR, "✖ $command\n" . implode("\n", $output) . "\n");
        exit(1);
    }

    return implode("\n", $output);
}

if (ini_get('phar.readonly')) {
    fwrite(STDERR, "Lancer avec php -d phar.readonly=0 (make build le fait).\n");
    exit(2);
}
if (run('git status --porcelain --untracked-files=no') !== '') {
    echo "⚠ Modifications non commitées : le build part du dernier commit.\n";
}

$commit = run('git rev-parse --short HEAD');
$out = "$root/var/build/$commit";
$workshop = "$root/var/build/atelier-$commit";
if (is_dir($out)) {
    echo "✔ Build déjà prêt pour $commit : $out\n";
    file_put_contents("$root/var/build/dernier", $commit);
    exit(0);
}

// 1. Atelier : code du commit, dépendances de production, assets compilés.
if (is_dir($workshop)) {
    fwrite(STDERR, "✖ $workshop existe déjà (build interrompu ?) : l'effacer, puis relancer.\n");
    exit(1);
}
mkdir($workshop, 0777, true);
run(sprintf('git archive HEAD | tar -x -C %s', escapeshellarg($workshop)));
run(sprintf('cd %s && composer install --no-dev --optimize-autoloader --classmap-authoritative --no-scripts --no-interaction --quiet', escapeshellarg($workshop)));
// Paquets JS de l'importmap : seulement ceux que importmap.php du commit
// déclare (un reste local, paquet retiré, ne repart pas en production).
$importmap = require "$workshop/importmap.php";
foreach ($importmap as $name => $entry) {
    if (!isset($entry['version'])) {
        continue; // fichier du projet
    }
    $package = str_starts_with($name, '@') ? implode('/', array_slice(explode('/', $name), 0, 2)) : explode('/', $name)[0];
    if (!is_dir("$root/assets/vendor/$package")) {
        fwrite(STDERR, "✖ Paquet $package absent de assets/vendor : lancer « php bin/console importmap:install ».\n");
        exit(1);
    }
    @mkdir(dirname("$workshop/assets/vendor/$package"), 0777, true);
    if (!is_dir("$workshop/assets/vendor/$package")) {
        run(sprintf('cp -r %s %s', escapeshellarg("$root/assets/vendor/$package"), escapeshellarg("$workshop/assets/vendor/$package")));
    }
}
copy("$root/assets/vendor/installed.php", "$workshop/assets/vendor/installed.php");
$console = sprintf('cd %s && APP_ENV=prod APP_DEBUG=0 APP_SECRET=build php bin/console', escapeshellarg($workshop));
run("$console asset-map:compile --quiet");

// 2. Résultat neuf : liste blanche du commit, assets compilés, phar.
mkdir("$out/vendor", 0777, true);
run(sprintf('git archive HEAD %s | tar -x -C %s', implode(' ', array_map('escapeshellarg', RUNTIME_FILES)), escapeshellarg($out)));
run(sprintf('git archive HEAD:deploy/www | tar -x -C %s', escapeshellarg($out)));
run(sprintf('cp -r %s/public/assets %s/public/', escapeshellarg($workshop), escapeshellarg($out)));
file_put_contents("$out/config/build.txt", $commit . "\n");

// Le phar : les chemins de l'autoload vers le projet (src/…) deviennent
// \GIULIA_ROOT, défini par vendor/autoload.php hors du phar. Pas de
// compression : opcache est inactif chez l'hébergeur.
$vendor = "$workshop/vendor";
$phar = new Phar("$out/vendor/vendor.phar");
$phar->startBuffering();
$phar->buildFromDirectory($vendor);
foreach (['autoload_static.php', 'autoload_psr4.php', 'autoload_classmap.php', 'autoload_namespaces.php', 'autoload_files.php'] as $file) {
    if (is_file("$vendor/composer/$file")) {
        $code = (string) file_get_contents("$vendor/composer/$file");
        $code = str_replace("__DIR__ . '/../..'", '\GIULIA_ROOT', $code);
        $code = str_replace('$baseDir = dirname($vendorDir);', '$baseDir = \GIULIA_ROOT;', $code);
        $phar->addFromString("composer/$file", $code);
    }
}
$phar->setStub('<?php __HALT_COMPILER(); ?>');
$phar->stopBuffering();
unset($phar);
copy("$vendor/autoload_runtime.php", "$out/vendor/autoload_runtime.php");
file_put_contents("$out/vendor/autoload.php", <<<'PHP'
<?php
\defined('GIULIA_ROOT') || \define('GIULIA_ROOT', \dirname(__DIR__));
return require 'phar://' . __DIR__ . '/vendor.phar/autoload.php';

PHP);

// Le build doit contenir tout ce que le site lit sur le disque à l'exécution
// (un fichier hors liste blanche manquerait en production sans bruit).
foreach (REQUIRED_RUNTIME_FILES as $required) {
    if (glob("$out/$required") === []) {
        fwrite(STDERR, "✖ Build incomplet : $required manque.\n");
        exit(1);
    }
}

// Même date tant que composer.lock ne change pas : lftp ne renvoie pas les
// 35 Mo du phar à chaque déploiement.
touch("$out/vendor/vendor.phar", (int) run('git log -1 --format=%ct -- composer.lock'));

file_put_contents("$root/var/build/dernier", $commit);
printf("✔ Build %s : %s (vendor.phar %.1f Mo)\n", $commit, $out, filesize("$out/vendor/vendor.phar") / 1048576);
