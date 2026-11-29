<?php

namespace App\Maintenance\UI;

use App\Access\Infrastructure\SymfonyLoginCodeMailer;
use App\Maintenance\Infrastructure\DiskBudget;
use App\Maintenance\Infrastructure\Maintenance;
use App\Maintenance\Infrastructure\OpcacheStatus;
use App\Maintenance\Infrastructure\SchemaUpgrader;
use App\Maintenance\Infrastructure\SqliteBackup;
use App\Shared\Domain\Clock;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Modèle de vue de l'écran « Santé du site » (SYS-01) : contrôles groupés
 * (Serveur, Configuration, Données) en mots simples, place utilisée et
 * dernière sauvegarde. Aussi la source de la pastille du menu.
 *
 * La console (app:verifier) garde ses contrôles détaillés (HealthCheck).
 */
final class SiteHealthView
{
    public const BACKUP_MAX_AGE_HOURS = 36;
    public const NOMINAL_QUOTA = 100 * 1048576;

    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly SqliteBackup $backup,
        private readonly Maintenance $maintenance,
        private readonly SchemaUpgrader $upgrader,
        private readonly DiskBudget $disk,
        private readonly SymfonyLoginCodeMailer $loginMailer,
        private readonly Clock $clock,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {}

    /** @return 'ok'|'warn'|'error' */
    public function status(): string
    {
        return $this->build()['status'];
    }

    /**
     * @return array{status: string, title: string, summary: string,
     *               groups: list<array{label: string, checks: list<array{label: string, status: string, value: string, help: string}>}>,
     *               disk: array{used: int, quota: int, warning: int, limit: int, parts: array<string, int>},
     *               backup: ?array{name: string, size: int, date: \DateTimeImmutable}}
     */
    public function build(): array
    {
        return $this->cache ??= $this->compute();
    }

    /** @return array<string, mixed> */
    private function compute(): array
    {
        $groups = [
            ['label' => 'Serveur', 'checks' => $this->server()],
            ['label' => 'Configuration', 'checks' => $this->configuration()],
            ['label' => 'Données', 'checks' => $this->data()],
        ];
        $checks = array_merge(...array_column($groups, 'checks'));
        $disk = $this->disk();
        $bad = array_values(array_filter($checks, static fn (array $c) => $c['status'] !== 'ok'));
        $errors = array_values(array_filter($bad, static fn (array $c) => $c['status'] === 'error'));
        $diskWarn = $disk['used'] >= $disk['warning'];

        $status = $errors !== [] ? 'error' : (($bad !== [] || $diskWarn) ? 'warn' : 'ok');
        $now = $this->clock->now();
        [$title, $summary] = match ($status) {
            'ok' => ['Tout va bien', sprintf('%d contrôles au vert · vérifié aujourd’hui à %s.', count($checks), $now->format('H:i'))],
            'warn' => [
                ($n = count($bad) + ($diskWarn ? 1 : 0)) . ($n > 1 ? ' points à vérifier' : ' point à vérifier'),
                ($bad[0]['help'] ?? 'La place est presque pleine : rien à faire, le site fera le ménage tout seul.') . ' Le reste fonctionne normalement.',
            ],
            'error' => [
                count($errors) . (count($errors) > 1 ? ' problèmes à corriger' : ' problème à corriger'),
                $errors[0]['help'] . ' Prévenez la personne qui s’occupe du site.',
            ],
        };

        $latest = $this->backup->latest();

        return [
            'status' => $status, 'title' => $title, 'summary' => $summary, 'groups' => $groups, 'disk' => $disk,
            'backup' => $latest === null ? null : [
                'name' => basename($latest),
                'size' => (int) filesize($latest),
                'date' => (new \DateTimeImmutable('@' . filemtime($latest)))->setTimezone($now->getTimezone()),
            ],
        ];
    }

    /** @return list<array{label: string, status: string, value: string, help: string}> */
    private function server(): array
    {
        $webp = function_exists('imagewebp') && (gd_info()['WebP Support'] ?? false);
        $opcache = OpcacheStatus::probe();

        return [
            self::check('Version de PHP', version_compare(PHP_VERSION, '8.4.0', '>=') ? 'ok' : 'error', PHP_VERSION,
                'Le langage qui fait tourner le site, à jour.', 'Version de PHP trop ancienne : le site ne peut pas fonctionner.'),
            self::check('Base de données (pdo_sqlite)', extension_loaded('pdo_sqlite') ? 'ok' : 'error', extension_loaded('pdo_sqlite') ? 'activée' : 'absente',
                'Nécessaire pour enregistrer vos contenus.', 'L’extension de base de données manque chez l’hébergeur.'),
            self::check('Images (gd avec WebP)', $webp ? 'ok' : 'warn', $webp ? 'activée' : 'absente',
                'Pour redimensionner et optimiser vos photos.', 'Les photos ne pourront pas être optimisées.'),
            self::check('Orientation des photos (exif)', extension_loaded('exif') ? 'ok' : 'warn', extension_loaded('exif') ? 'activée' : 'absente',
                'Pour remettre droites les photos prises au téléphone.', 'Les photos prises de travers ne seront pas redressées.'),
            self::check('Accélération PHP (OPcache)', $opcache['enabled'] ? 'ok' : 'warn', $opcache['value'],
                'Le site garde son code prêt en mémoire : les pages s’affichent plus vite.',
                'Le site fonctionne, mais chaque page est un peu plus lente à s’afficher. Activable chez l’hébergeur (environnement « production » dans .ovhconfig).'),
        ];
    }

    /** @return list<array{label: string, status: string, value: string, help: string}> */
    private function configuration(): array
    {
        $params = $this->connection->getParams();
        $path = (string) ($params['path'] ?? '');
        $relative = str_starts_with($path, $this->projectDir . '/') ? substr($path, strlen($this->projectDir) + 1) : $path;
        $database = match (true) {
            !str_contains((string) ($params['driver'] ?? ''), 'sqlite') => self::check('Base SQLite', 'error', 'autre base', '', 'La configuration ne vise pas la base SQLite du site.'),
            !is_file($path) => self::check('Base SQLite', 'error', 'introuvable', '', 'Le fichier de la base est introuvable : vos contenus ne peuvent pas s’afficher.'),
            !is_writable($path) => self::check('Base SQLite', 'error', 'lecture seule', '', 'Le fichier de la base ne peut pas être modifié : vérifiez les droits du dossier var/.'),
            default => self::check('Base SQLite', 'ok', $relative . ' · ' . self::size((int) filesize($path)), 'Vos pizzas, horaires et réglages y sont enregistrés.', ''),
        };

        $uri = self::env('DEFAULT_URI');
        $https = str_starts_with($uri, 'https://') && !str_contains($uri, 'localhost');
        $address = self::check('Adresse du site', $https || $this->environment !== 'prod' ? 'ok' : 'warn', $uri ?: '(non réglée)',
            'Utilisée dans les liens et les e-mails.', 'L’adresse du site devrait commencer par https://.');

        $dsn = self::env('MAILER_DSN');
        $images = array_filter(array_keys(SymfonyLoginCodeMailer::IMAGES), fn (string $f) => !is_file($this->loginMailer->imagesDir() . '/' . $f));
        $mail = match (true) {
            str_starts_with($dsn, 'null:') && $this->environment === 'prod' => self::check('Envoi des e-mails', 'error', 'désactivé', '', 'Aucun e-mail ne part : ni les codes de connexion, ni les messages de contact.'),
            str_starts_with($dsn, 'null:') => self::check('Envoi des e-mails', 'ok', 'désactivé (développement)', 'Les e-mails se lisent dans la barre de débogage.', ''),
            $images !== [] => self::check('Envoi des e-mails', 'warn', 'sans logo', '', 'Le logo de l’e-mail de connexion manque : les codes partent quand même.'),
            default => self::check('Envoi des e-mails', 'ok', 'opérationnel', 'Les codes de connexion partent bien.', ''),
        };

        return [$database, $address, $mail];
    }

    /** @return list<array{label: string, status: string, value: string, help: string}> */
    private function data(): array
    {
        $now = $this->clock->now();
        $latest = $this->backup->latest();
        $backup = $latest === null
            ? self::check('Dernière sauvegarde', 'warn', 'aucune', '', 'Aucune sauvegarde pour l’instant : la première sera faite à la prochaine visite du site.')
            : self::check(
                'Dernière sauvegarde',
                (time() - (int) filemtime($latest)) / 3600 <= self::BACKUP_MAX_AGE_HOURS ? 'ok' : 'warn',
                self::when((int) filemtime($latest), $now),
                'Une sauvegarde complète chaque jour, gardée 7 jours.',
                'Plus de 36 h sans sauvegarde : la tâche automatique ne tourne peut-être plus. Téléchargez la dernière par précaution.',
            );

        $last = $this->maintenance->lastRun();
        $upkeep = $last === null
            ? self::check('Dernier entretien', 'warn', 'jamais', '', 'L’entretien automatique n’est pas encore passé.')
            : self::check('Dernier entretien', (time() - $last) / 3600 <= self::BACKUP_MAX_AGE_HOURS ? 'ok' : 'warn', self::when($last, $now),
                'Nettoyages automatiques (fermetures passées, journaux anciens).', 'L’entretien automatique ne passe plus depuis plus de 36 h.');

        $failed = is_file($this->projectDir . '/var/base-echec.txt');
        $marker = $this->projectDir . '/var/base-version.txt';
        $upgrade = match (true) {
            $failed => self::check('Dernière mise à jour de la base', 'error', 'échouée', '', 'La dernière mise à jour de la base a échoué : la sauvegarde a été remise en place.'),
            !is_file($marker) => self::check('Dernière mise à jour de la base', 'ok', 'aucune', 'Appliquée automatiquement à chaque mise en ligne.', ''),
            default => self::check('Dernière mise à jour de la base', 'ok', self::when((int) filemtime($marker), $now) . ' · réussie', 'Appliquée automatiquement à la dernière mise en ligne.', ''),
        };

        return [$backup, $upkeep, $upgrade];
    }

    /** @return array{used: int, quota: int, warning: int, limit: int, parts: array<string, int>} */
    private function disk(): array
    {
        $measure = $this->disk->lastMeasure();
        if ($measure === null) {
            $this->disk->measure();
            $measure = $this->disk->lastMeasure();
        }
        $quota = $this->disk->quota() > 0 ? $this->disk->quota() : self::NOMINAL_QUOTA;

        return [
            'used' => (int) ($measure['octets'] ?? 0),
            'quota' => $quota,
            'warning' => (int) ($quota * DiskBudget::WARNING),
            'limit' => (int) ($quota * DiskBudget::THRESHOLD),
            'parts' => ($measure['repartition'] ?? []) + ['code' => 0, 'photos' => 0, 'pdf' => 0, 'sauvegardes' => 0, 'journaux' => 0],
        ];
    }

    /** @return array{label: string, status: string, value: string, help: string} */
    private static function check(string $label, string $status, string $value, string $okHelp, string $badHelp): array
    {
        return ['label' => $label, 'status' => $status, 'value' => $value, 'help' => $status === 'ok' ? $okHelp : $badHelp];
    }

    /** « aujourd'hui, 03:00 », « hier, 03:00 », « 25/11, 03:00 » */
    private static function when(int $timestamp, \DateTimeImmutable $now): string
    {
        $at = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($now->getTimezone());
        $day = match ($at->format('Y-m-d')) {
            $now->format('Y-m-d') => 'aujourd’hui',
            $now->modify('-1 day')->format('Y-m-d') => 'hier',
            default => $at->format('d/m'),
        };

        return $day . ', ' . $at->format('H:i');
    }

    private static function size(int $bytes): string
    {
        return $bytes >= 1048576
            ? str_replace('.', ',', (string) round($bytes / 1048576, 1)) . ' Mo'
            : max(1, (int) round($bytes / 1024)) . ' Ko';
    }

    private static function env(string $key): string
    {
        return (string) ($_SERVER[$key] ?? $_ENV[$key] ?? getenv($key) ?: '');
    }
}
