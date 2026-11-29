<?php

/*
 * make deploy : envoie le build (var/build/<commit>) sur l'hébergement par
 * SFTP, avec lftp. make simulation fait tout en --dry-run : rien n'est écrit
 * sur le serveur, la liste de ce qui changerait est affichée.
 *
 *   php tools/deploy.php [--simulation] [--hote=ovh-giulia]
 *
 * Séquence réelle :
 *   1. sauvegarde locale complète de www/ (var/deploiements/<date>/), notre
 *      retour arrière ; contrôle de la place : le pic pendant l'envoi doit
 *      tenir sous le quota ;
 *   2. .env.local du serveur : DATABASE_URL passé en SQLite si besoin, clés
 *      manquantes ajoutées ; seuls les noms de clés sont affichés ;
 *   3. maintenance : www/maintenance.html puis le nouveau www/.htaccess ;
 *      toutes les pages répondent 503 avec une page statique, sans PHP :
 *      l'ancien code n'est plus exécuté pendant qu'on le remplace ;
 *   4. envoi, chaque fichier écrit à part puis renommé (jamais de fichier à
 *      moitié écrit), suppression de var/cache/prod, puis de ce qui ne sert
 *      plus ;
 *   5. fin de maintenance : la première visite reconstruit le cache et met
 *      la base à niveau ; contrôle des pages principales ;
 *   6. si tout répond : nettoyage automatique (seuls restent la copie de
 *      retour arrière de ce déploiement et le build courant).
 *   En cas d'erreur après l'étape 3, le site RESTE en maintenance (page
 *   propre) et le retour arrière est indiqué.
 *
 * Jamais touchés : var/ (hors var/cache/prod), public/menu.pdf, public/media/.
 */

declare(strict_types=1);

require __DIR__ . '/../src/Maintenance/Infrastructure/EnvFile.php';
require __DIR__ . '/../src/Maintenance/Infrastructure/EnvSynchronizer.php';

use App\Maintenance\Infrastructure\EnvFile;
use App\Maintenance\Infrastructure\EnvSynchronizer;

const REMOTE = 'www';
const SYNCED_DIRS = ['config', 'migrations', 'src', 'templates', 'vendor', 'public'];
const ROOT_FILES = ['.env', '.env.local.dist', 'composer.json', '.htaccess', '.ovhconfig'];
/** Restes de l'ancien déploiement, hors des dossiers synchronisés. */
const OBSOLETE_DIRS = ['assets', 'bin', 'photos', 'translations'];
const OBSOLETE_FILES = ['importmap.php', 'symfony.lock', 'composer.lock'];
const SQLITE_URL = 'DATABASE_URL="sqlite:///%kernel.project_dir%/var/data_%kernel.environment%.db"';
const SITE = 'https://giulia-pizza-gorges.fr';
const QUOTA = 100 * 1048576;
/** Marge gardée sous le quota pendant l'envoi. */
const MARGIN = 5 * 1048576;

$root = dirname(__DIR__);
$confirm = !in_array('--simulation', $argv, true);
$host = 'ovh-giulia';
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--hote=')) {
        $host = substr($arg, 7);
    }
}

function step(string $title): void
{
    echo "\n── $title\n";
}

$maintenance = false;

function fail(string $message): never
{
    global $maintenance, $work;
    fwrite(STDERR, "✖ $message\n");
    if ($maintenance) {
        fwrite(STDERR, "  Le site reste en maintenance (page « Un instant… »). Retour arrière : renvoyer $work/www tel quel,\n  puis supprimer www/maintenance.html. Ou corriger, puis relancer make deploy.\n");
    }
    exit(1);
}

/** Lance un script lftp ; renvoie sa sortie. */
function lftp(string $host, string $commands): string
{
    $script = tempnam(sys_get_temp_dir(), 'giulia-lftp-');
    // xfer:use-temp-file : chaque fichier est écrit sous un nom temporaire
    // (.in.*) puis renommé ; le site ne lit jamais un fichier à moitié écrit.
    file_put_contents($script, "set cmd:fail-exit yes\nset net:max-retries 2\nset net:timeout 30\nset sftp:auto-confirm no\nset xfer:use-temp-file yes\nset xfer:temp-file-name .in.*\nopen sftp://$host\n$commands\n");
    exec(sprintf('lftp -f %s 2>&1', escapeshellarg($script)), $output, $code);
    unlink($script);
    if ($code !== 0) {
        fail("lftp a échoué :\n" . implode("\n", $output));
    }

    return implode("\n", $output);
}

exec('command -v lftp', $_, $hasLftp);
if ($hasLftp !== 0) {
    fail('lftp est introuvable (sudo pacman -S lftp).');
}

// 0. Le build du dernier commit.
exec('git -C ' . escapeshellarg($root) . ' rev-parse --short HEAD', $head);
$commit = $head[0] ?? '';
// Un vrai déploiement part du commit de main : depuis main, ou depuis un
// worktree détaché sur ce commit (règle : jamais de tests dans l'arbre de main).
exec('git -C ' . escapeshellarg($root) . ' rev-parse HEAD main', $revs);
if ($confirm && (count($revs) !== 2 || $revs[0] !== $revs[1])) {
    fail('Un vrai déploiement part du commit de main (git worktree add --detach … main).');
}
$build = "$root/var/build/$commit";
if (!is_dir($build)) {
    fail("Pas de build pour le commit $commit : lancer « make build ».");
}
echo ($confirm ? 'DÉPLOIEMENT RÉEL' : 'Simulation (aucune écriture sur le serveur)') . " du build $commit vers $host:" . REMOTE . "\n";

$stamp = date('Y-m-d-His');
$work = "$root/var/deploiements/$stamp";
mkdir($work, 0700, true);

// 1. Sauvegarde locale de www/.
step('1. Sauvegarde locale de ' . REMOTE . '/');
if ($confirm) {
    lftp($host, sprintf('mirror --no-perms --parallel=4 %s %s', REMOTE, escapeshellarg("$work/www")));
    echo "✔ Copie complète dans $work/www (retour arrière : la renvoyer telle quelle).\n";
} else {
    echo "· serait copié dans $work/www\n";
}

// Place : pendant l'envoi, le nouveau phar (temporaire) coexiste un instant
// avec l'ancien, et les nouveaux fichiers avec les anciens.
$used = (int) trim(explode("\t", trim(lftp($host, 'du -s -b .')))[0]);
$added = (int) filesize("$build/vendor/vendor.phar") + 5 * 1048576;
$peak = $used + $added;
printf("· place du compte : %.1f Mo ; pic estimé pendant l'envoi : %.1f Mo sur %d Mo\n", $used / 1048576, $peak / 1048576, QUOTA / 1048576);
if ($peak > QUOTA - MARGIN) {
    fail(sprintf('Pas assez de marge sur le quota pour envoyer sans risque (%.1f Mo estimés).', $peak / 1048576));
}

// 2. .env.local du serveur.
step('2. .env.local du serveur');
$envLocal = "$work/env.local";
lftp($host, sprintf('get %s/.env.local -o %s', REMOTE, escapeshellarg($envLocal)));
chmod($envLocal, 0600);
$before = EnvFile::fromFile($envLocal);
$content = (string) file_get_contents($envLocal);
$scheme = static fn (EnvFile $f): string => explode(':', $f->entries['DATABASE_URL']['value'] ?? '')[0] ?: '(absente)';
echo '· clés : ' . implode(', ', $before->keys()) . "\n";
echo '· DATABASE_URL : ' . $scheme($before) . "\n";
if (!str_starts_with($before->entries['DATABASE_URL']['value'] ?? '', 'sqlite:')) {
    $content = (string) preg_replace('/^\s*DATABASE_URL\s*=.*$/m', SQLITE_URL, $content, -1, $replaced);
    if ($replaced === 0) {
        $content = rtrim($content) . "\n" . SQLITE_URL . "\n";
    }
    file_put_contents($envLocal, $content);
    echo "· DATABASE_URL passée en sqlite (seule ligne modifiée)\n";
}
foreach ((new EnvSynchronizer())->sync("$build/.env.local.dist", $envLocal, "$build/.env") as $line) {
    echo "· $line\n";
}
$after = EnvFile::fromFile($envLocal);
echo '· après : clés ' . implode(', ', $after->keys()) . ' ; DATABASE_URL ' . $scheme($after) . "\n";
if (!str_starts_with($after->entries['DATABASE_URL']['value'] ?? '', 'sqlite:')) {
    fail('DATABASE_URL n\'est toujours pas SQLite : arrêt.');
}

// 3 à 5. Maintenance, envoi en deux passes, fin de maintenance.
$dry = $confirm ? '' : ' --dry-run';
$mirror = static function (bool $delete) use ($build, $dry): string {
    $commands = [];
    foreach (SYNCED_DIRS as $dir) {
        $excludes = $dir === 'public' ? " -x '^menu\\.pdf$' -x '^media/'" : '';
        $commands[] = sprintf('mirror -R --verbose=1 --no-perms --parallel=4%s%s%s %s %s/%s', $dry, $delete ? ' --delete' : '', $excludes, escapeshellarg("$build/$dir"), REMOTE, $dir);
    }

    return implode("\n", $commands);
};

step('3. Maintenance');
if ($confirm) {
    // La page d'abord, puis la règle qui l'active (nouveau .htaccess).
    lftp($host, sprintf("put %s -o %s/maintenance.html\nput %s -o %s/.htaccess", escapeshellarg(dirname(__DIR__) . '/deploy/maintenance.html'), REMOTE, escapeshellarg("$build/.htaccess"), REMOTE));
    $maintenance = true;
    // L'hébergeur met quelques secondes à prendre en compte les nouveaux
    // fichiers : on attend la maintenance jusqu'à une minute.
    $code = 0;
    for ($try = 0; $try < 20 && $code !== 503; ++$try) {
        $try > 0 && sleep(3);
        $res = [];
        exec(sprintf('curl -s -o /dev/null -w %%{http_code} %s', escapeshellarg(SITE . '/')), $res);
        $code = (int) end($res);
    }
    if ($code !== 503) {
        // Rien n'a été envoyé : on retire la page pour ne pas laisser le site en maintenance.
        lftp($host, sprintf('rm -f %s/maintenance.html', REMOTE));
        $maintenance = false;
        fail("La maintenance ne s'active pas (code $code au bout d'une minute) : arrêt avant tout envoi, site laissé en service.");
    }
    echo "✔ Site en maintenance (503, page statique).\n";
    // Contrôle non bloquant : revenir vite, jamais en cache.
    $headers = [];
    exec(sprintf('curl -s -o /dev/null -D - %s', escapeshellarg(SITE . '/')), $headers);
    $headers = strtolower(implode("\n", $headers));
    echo (str_contains($headers, 'retry-after: 15') && str_contains($headers, 'cache-control: no-store'))
        ? "· 503 avec Retry-After 15 et Cache-Control no-store\n"
        : "⚠ En-têtes du 503 inattendus (Retry-After 15, Cache-Control no-store attendus) : le site reste correct, à vérifier.\n";
} else {
    echo "· www/maintenance.html puis le nouveau www/.htaccess seraient posés : 503 partout\n";
}

step('4. Envoi');
$commands = $mirror(false);
if ($confirm) {
    foreach (ROOT_FILES as $file) {
        if ($file !== '.htaccess') {
            $commands .= sprintf("\nput %s -o %s/%s", escapeshellarg("$build/$file"), REMOTE, $file);
        }
    }
    $commands .= sprintf("\nput %s -o %s/.env.local", escapeshellarg($envLocal), REMOTE);
    $commands .= sprintf("\nrm -r -f %s/var/cache/prod", REMOTE);
}
$out = lftp($host, $commands);
// --verbose=1 : lftp annonce chaque envoi (« Transferring file ») et chaque
// suppression (« Removing old … »), en simulation comme en réel.
$sent = substr_count($out, 'Transferring file');
printf("· %d fichier(s) envoyé(s)%s\n", $sent, $confirm ? '' : ' (simulation)');
echo '· fichiers de la racine : ' . implode(', ', ROOT_FILES) . ", .env.local\n";
echo $confirm ? "✔ var/cache/prod supprimé\n" : "· var/cache/prod serait supprimé\n";
file_put_contents("$work/journal-envoi.txt", $out);

$commands = $mirror(true);
if ($confirm) {
    foreach (OBSOLETE_DIRS as $dir) {
        $commands .= sprintf("\nrm -r -f %s/%s", REMOTE, $dir);
    }
    foreach (OBSOLETE_FILES as $file) {
        $commands .= sprintf("\nrm -f %s/%s", REMOTE, $file);
    }
}
$out = lftp($host, $commands);
printf("· %d élément(s) supprimé(s) dans les dossiers synchronisés%s\n", preg_match_all('/^Removing old (file|directory)/m', $out), $confirm ? '' : ' (simulation)');
echo '· restes supprimés : ' . implode(', ', [...OBSOLETE_DIRS, ...OBSOLETE_FILES]) . "\n";
file_put_contents("$work/journal.txt", $out);

step('5. Fin de maintenance');
if ($confirm) {
    lftp($host, sprintf('rm %s/maintenance.html', REMOTE));
    $maintenance = false;
    echo "✔ Maintenance levée : la première visite reconstruit le cache et met la base à niveau.\n";
} else {
    echo "· www/maintenance.html serait supprimé\n";
}

// 6. Contrôle.
step('6. Contrôle');
if (!$confirm) {
    unlink($envLocal); // la copie de .env.local (secrets) ne reste pas sur le poste
    echo "· (après un vrai déploiement : /, /nos-pizzas, /contact, /admin/connexion, /api/status)\n";
    echo "\nSimulation terminée. Détail dans $work/journal.txt\n";
    exit(0);
}
$ok = true;
foreach (['/', '/nos-pizzas', '/contact', '/admin/connexion', '/api/status'] as $path) {
    $code = 0;
    for ($try = 0; $try < 6; ++$try) { // 503 le temps de la mise à niveau
        exec(sprintf('curl -s -o /dev/null -w %%{http_code} %s', escapeshellarg(SITE . $path)), $res);
        $code = (int) end($res);
        if ($code !== 503) {
            break;
        }
        sleep(10);
    }
    printf("%s %s %d\n", $code === 200 ? '✔' : '✖', $path, $code);
    $ok = $ok && $code === 200;
}
if (!$ok) {
    // Échec : rien n'est nettoyé, toutes les copies de retour arrière restent.
    echo "\n✖ Une page ne répond pas : retour arrière possible depuis $work/www.\n";
    exit(1);
}

// Succès : on ne garde que la copie de retour arrière de CE déploiement et le
// build courant ; copies, simulations et builds plus anciens sont effacés.
step('7. Nettoyage');
passthru(sprintf('%s %s --garder=%s', escapeshellarg(PHP_BINARY), escapeshellarg(__DIR__ . '/nettoyer-deploiements.php'), escapeshellarg($stamp)));
echo "\n✔ Déploiement terminé. Vérifier la version de PHP et l'état sur /admin/systeme.\n";
exit(0);
