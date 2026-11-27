<?php

/*
 * Diagnostic autonome de l'hébergement (sans Symfony), à envoyer par FTP,
 * à ouvrir une fois dans le navigateur, puis à SUPPRIMER.
 *
 * Il lit l'environnement PHP et fait de vrais essais (écriture, SQLite,
 * WebP, verrou) dans des fichiers temporaires qu'il efface aussitôt. Il
 * n'affiche aucune variable d'environnement ni aucun secret.
 *
 * Copie au nom aléatoire : make diagnostic (dans var/, non versionné).
 */

declare(strict_types=1);

if (isset($_POST['supprimer'])) {
    $ok = @unlink(__FILE__);
    header('Content-Type: text/plain; charset=utf-8');
    echo $ok ? "Fichier de diagnostic supprimé.\n" : "Suppression impossible : effacez " . basename(__FILE__) . " par FTP.\n";
    exit;
}

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');

$rows = [];
/** @param 'ok'|'warn'|'ko'|'info' $level */
function row(string $section, string $label, string $value, string $level = 'info'): void
{
    $GLOBALS['rows'][$section][] = [$label, $value, $level];
}
function yes(bool $b): string
{
    return $b ? 'oui' : 'non';
}
function bytes(string $v): int
{
    $n = (int) $v;
    return match (strtolower(substr(trim($v), -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
}
function attempt(callable $fn): array
{
    try {
        return [true, (string) $fn()];
    } catch (\Throwable $e) {
        return [false, get_class($e) . ' : ' . $e->getMessage()];
    }
}

$dir = __DIR__;
$tag = bin2hex(random_bytes(4));

// --- PHP -----------------------------------------------------------------
row('PHP', 'Version', PHP_VERSION, version_compare(PHP_VERSION, '8.4.0', '>=') ? 'ok' : 'ko');
row('PHP', 'SAPI', PHP_SAPI);
row('PHP', 'Système', PHP_OS_FAMILY . ' ' . php_uname('r'));
row('PHP', 'Serveur', (string) ($_SERVER['SERVER_SOFTWARE'] ?? '?'));

foreach (['pdo_sqlite' => 'ko', 'sqlite3' => 'info', 'gd' => 'ko', 'exif' => 'warn', 'intl' => 'info', 'fileinfo' => 'warn', 'mbstring' => 'info', 'ctype' => 'ko', 'iconv' => 'ko', 'openssl' => 'ko'] as $ext => $ifMissing) {
    row('Extensions', $ext, yes(extension_loaded($ext)), extension_loaded($ext) ? 'ok' : $ifMissing);
}
$gd = function_exists('gd_info') ? gd_info() : [];
row('Extensions', 'gd : WebP', yes((bool) ($gd['WebP Support'] ?? false)), ($gd['WebP Support'] ?? false) ? 'ok' : 'ko');
row('Extensions', 'gd : JPEG / PNG', yes((bool) ($gd['JPEG Support'] ?? false)) . ' / ' . yes((bool) ($gd['PNG Support'] ?? false)));
$opcache = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
row('Extensions', 'opcache actif', yes(is_array($opcache) && ($opcache['opcache_enabled'] ?? false)), is_array($opcache) && ($opcache['opcache_enabled'] ?? false) ? 'ok' : 'warn');
row('Extensions', 'fastcgi_finish_request', yes(function_exists('fastcgi_finish_request')), function_exists('fastcgi_finish_request') ? 'ok' : 'warn');

// --- Réglages ------------------------------------------------------------
$upload = (string) ini_get('upload_max_filesize');
$post = (string) ini_get('post_max_size');
row('Réglages', 'upload_max_filesize', $upload, bytes($upload) >= 2 << 20 ? 'ok' : 'warn');
row('Réglages', 'post_max_size', $post, bytes($post) === 0 || bytes($post) >= bytes($upload) ? 'ok' : 'warn');
row('Réglages', 'memory_limit', (string) ini_get('memory_limit'), ini_get('memory_limit') === '-1' || bytes((string) ini_get('memory_limit')) >= 128 << 20 ? 'ok' : 'warn');
row('Réglages', 'max_execution_time', (string) ini_get('max_execution_time') . ' s');
row('Réglages', 'open_basedir', (string) (ini_get('open_basedir') ?: '(aucun)'));
row('Réglages', 'disable_functions', (string) (ini_get('disable_functions') ?: '(aucune)'));
row('Réglages', 'allow_url_fopen', yes((bool) ini_get('allow_url_fopen')));
row('Réglages', 'display_errors', (string) ini_get('display_errors'));
row('Réglages', 'date.timezone', (string) (ini_get('date.timezone') ?: '(non défini)'));
row('Réglages', 'session.save_handler / save_path', ini_get('session.save_handler') . ' / ' . (ini_get('session.save_path') ?: '(défaut)'));
$gcProbability = (int) ini_get('session.gc_probability');
row('Réglages', 'session.gc (probabilité / durée)', $gcProbability . '/' . ini_get('session.gc_divisor') . ' · ' . ini_get('session.gc_maxlifetime') . ' s', $gcProbability > 0 ? 'ok' : 'warn');

// --- Arborescence --------------------------------------------------------
$docRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
row('Arborescence', 'DOCUMENT_ROOT', $docRoot ?: '?');
row('Arborescence', '__DIR__', $dir);
row('Arborescence', 'SCRIPT_NAME', (string) ($_SERVER['SCRIPT_NAME'] ?? '?'));
foreach (array_unique(array_filter([$docRoot, dirname($docRoot ?: $dir)])) as $d) {
    $entries = @scandir($d);
    row('Arborescence', 'Contenu de ' . $d, $entries === false ? '(illisible)' : implode('  ', array_diff($entries, ['.', '..'])));
}
foreach (array_unique([$dir, $docRoot]) as $d) {
    if ($d !== '' && is_file($d . '/.htaccess')) {
        $ht = (string) @file_get_contents($d . '/.htaccess');
        row('Arborescence', '.htaccess dans ' . $d, 'présent, RewriteEngine : ' . yes(stripos($ht, 'RewriteEngine On') !== false));
    }
}
row('Arborescence', 'mod_rewrite', function_exists('apache_get_modules') ? yes(in_array('mod_rewrite', apache_get_modules(), true)) : 'inconnu (apache_get_modules indisponible) ; le site Symfony actuel en dépend');
$ovh = null;
for ($d = $dir, $i = 0; $i < 4 && $d !== dirname($d); $d = dirname($d), ++$i) {
    if (is_file($d . '/.ovhconfig')) {
        $ovh = $d . '/.ovhconfig';
        break;
    }
}
row('Arborescence', '.ovhconfig', $ovh === null ? '(introuvable)' : $ovh . "\n" . trim((string) @file_get_contents($ovh)));

// --- Essais réels --------------------------------------------------------
[$ok, $msg] = attempt(static function () use ($dir, $tag): string {
    $f = "$dir/diag-ecriture-$tag.txt";
    if (@file_put_contents($f, 'giulia') !== 6 || @file_get_contents($f) !== 'giulia') {
        throw new \RuntimeException('écriture ou relecture impossible');
    }
    unlink($f);
    return 'écriture, relecture et suppression réussies';
});
row('Essais', 'Écriture dans le dossier', $msg, $ok ? 'ok' : 'ko');
row('Essais', 'Dossier temporaire ' . sys_get_temp_dir(), yes(is_writable(sys_get_temp_dir())) . ' (inscriptible)');

[$ok, $msg] = attempt(static function () use ($dir, $tag): string {
    $f = "$dir/diag-$tag.sqlite";
    $copy = "$dir/diag-$tag-copie.sqlite";
    try {
        $pdo = new \PDO('sqlite:' . $f, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $version = $pdo->query('SELECT sqlite_version()')->fetchColumn();
        $wal = $pdo->query('PRAGMA journal_mode=WAL')->fetchColumn();
        $pdo->exec('CREATE TABLE t (id INTEGER PRIMARY KEY, v TEXT)');
        $pdo->exec("INSERT INTO t (v) VALUES ('pizza')");
        $read = $pdo->query('SELECT v FROM t')->fetchColumn();
        $pdo->exec('VACUUM INTO ' . $pdo->quote($copy));
        $copyOk = is_file($copy) && filesize($copy) > 0;
        $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        $pdo = null;
        if ($read !== 'pizza') {
            throw new \RuntimeException('relecture incorrecte');
        }
        return "SQLite $version · journal $wal · VACUUM INTO : " . yes($copyOk);
    } finally {
        foreach ([$f, "$f-wal", "$f-shm", $copy] as $x) {
            @unlink($x);
        }
    }
});
row('Essais', 'Base SQLite (création, écriture, lecture, copie)', $msg, $ok ? 'ok' : 'ko');

[$ok, $msg] = attempt(static function (): string {
    $img = imagecreatetruecolor(64, 64);
    imagefill($img, 0, 0, imagecolorallocate($img, 200, 80, 40));
    ob_start();
    $done = imagewebp($img, null, 80);
    $data = (string) ob_get_clean();
    imagedestroy($img);
    if (!$done || !str_starts_with($data, 'RIFF') || substr($data, 8, 4) !== 'WEBP') {
        throw new \RuntimeException('encodage WebP impossible');
    }
    $back = imagecreatefromstring($data);
    return sprintf('WebP %d octets, relu : %s', strlen($data), yes($back !== false));
});
row('Essais', 'Encodage WebP en mémoire', $msg, $ok ? 'ok' : 'ko');

[$ok, $msg] = attempt(static function () use ($dir, $tag): string {
    $f = "$dir/diag-$tag.lock";
    $h = fopen($f, 'c');
    $locked = flock($h, LOCK_EX | LOCK_NB);
    flock($h, LOCK_UN);
    fclose($h);
    unlink($f);
    return 'verrou exclusif : ' . yes($locked);
});
row('Essais', 'Verrou de fichier (flock)', $msg, $ok && str_ends_with($msg, 'oui') ? 'ok' : 'warn');

$free = @disk_free_space($dir);
$total = @disk_total_space($dir);
row('Essais', 'Espace disque (vu par PHP)', $free === false ? 'non disponible' : sprintf('%.1f Mo libres sur %.1f Mo (sur mutualisé : le disque entier, pas le quota)', $free / 1048576, (float) $total / 1048576), 'info');

// --- Affichage ------------------------------------------------------------
$icons = ['ok' => '✔', 'warn' => '⚠', 'ko' => '✖', 'info' => '·'];
$counts = ['ko' => 0, 'warn' => 0];
foreach ($rows as $section) {
    foreach ($section as [, , $level]) {
        if (isset($counts[$level])) {
            ++$counts[$level];
        }
    }
}
$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Diagnostic de l'hébergement</title>
<style>
:root { color-scheme: light dark; --bg: #fff; --fg: #1a1a1a; --muted: #666; --line: #e5e5e5; --ok: #15803d; --warn: #b45309; --ko: #b91c1c; }
@media (prefers-color-scheme: dark) { :root { --bg: #111; --fg: #eee; --muted: #999; --line: #333; --ok: #4ade80; --warn: #fbbf24; --ko: #f87171; } }
body { margin: 0; padding: 16px; background: var(--bg); color: var(--fg); font: 15px/1.45 system-ui, sans-serif; }
main { max-width: 880px; margin: 0 auto; }
.alert { border: 2px solid var(--ko); padding: 12px 16px; border-radius: 8px; margin: 16px 0; }
h2 { font-size: 15px; margin: 24px 0 4px; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); }
table { width: 100%; border-collapse: collapse; }
td { padding: 6px 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
td:first-child { width: 2ch; } td:nth-child(2) { width: 38%; }
td:last-child { white-space: pre-wrap; word-break: break-word; font-family: ui-monospace, monospace; font-size: 13px; }
.ok { color: var(--ok); } .warn { color: var(--warn); } .ko { color: var(--ko); } .info { color: var(--muted); }
button { font: inherit; padding: 8px 14px; border-radius: 6px; border: 1px solid var(--ko); background: transparent; color: var(--ko); cursor: pointer; }
</style>
</head>
<body>
<main>
<h1>Diagnostic de l'hébergement</h1>
<p><strong><?= $counts['ko'] ?> bloquant(s)</strong>, <?= $counts['warn'] ?> avertissement(s) — <?= $h(date('Y-m-d H:i:s T')) ?></p>
<div class="alert">
    <strong>À supprimer dès la lecture terminée.</strong> Copiez cette page (Ctrl+A puis Ctrl+C) et envoyez-la, puis
    supprimez <code><?= $h(basename(__FILE__)) ?></code> :
    <form method="post" style="display:inline"><button name="supprimer" value="1">Supprimer ce fichier maintenant</button></form>
    (ou effacez-le par FTP).
</div>
<?php foreach ($rows as $section => $items): ?>
<h2><?= $h($section) ?></h2>
<table>
<?php foreach ($items as [$label, $value, $level]): ?>
<tr><td class="<?= $level ?>"><?= $icons[$level] ?></td><td><?= $h($label) ?></td><td><?= $h($value) ?></td></tr>
<?php endforeach ?>
</table>
<?php endforeach ?>
</main>
</body>
</html>
