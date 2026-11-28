<?php

namespace App\Maintenance\Infrastructure;

use App\Access\Infrastructure\SymfonyLoginCodeMailer;
use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Shared\Infrastructure\Doctrine\SiteSettingsEntity;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * État de santé de l'installation, en lecture seule : configuration, PHP,
 * fichiers, base, hébergement. Partagé par app:verifier (console) et la page
 * /admin/systeme du dashboard (l'hébergement n'a pas de console).
 *
 * Chaque contrôle : ok (bon), warning (à surveiller), error (bloquant).
 */
final class HealthCheck
{
    private const PLACEHOLDERS = ['UTILISATEUR', 'MOTDEPASSE', 'HOTE', 'XXXXXXXXXX'];
    private const MIN_UPLOAD_BYTES = 2 * 1024 * 1024;
    private const BACKUP_MAX_AGE_HOURS = 36;

    /** @var list<array{section: string, level: 'ok'|'warning'|'error', message: string}> */
    private array $rows = [];
    private string $section = '';

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
        #[Autowire('%kernel.environment%')]
        private string $environment,
        private EntityManagerInterface $em,
        private AllowedEmailRepositoryInterface $allowedEmails,
        private SqliteBackup $backup,
        #[Autowire(service: 'doctrine.migrations.dependency_factory')]
        private DependencyFactory $migrations,
        private DiskBudget $disk,
        private Maintenance $maintenance,
        private SchemaUpgrader $upgrader,
        private SymfonyLoginCodeMailer $loginMailer,
    ) {}

    /**
     * @param bool $beforeDeploy seulement ce qui doit être prêt AVANT le
     *                           déploiement (la base est créée par lui)
     *
     * @return list<array{section: string, level: 'ok'|'warning'|'error', message: string}>
     */
    public function run(bool $beforeDeploy = false): array
    {
        $this->rows = [];

        $this->section('Configuration (.env.local)');
        $this->checkConfiguration();

        $this->section('PHP ' . PHP_VERSION);
        $this->checkPhp();

        $this->section('Fichiers');
        $this->checkFiles();

        if (!$beforeDeploy) {
            $this->section('Base de données');
            $this->checkDatabase();

            $this->section('Hébergement');
            $this->checkServer();
        }

        return $this->rows;
    }

    private function checkConfiguration(): void
    {
        $localPath = $this->projectDir . '/.env.local';
        if (!is_file($localPath)) {
            $this->error('.env.local absent : le créer avec « make env » puis le renseigner.');

            return;
        }
        $this->ok('.env.local présent.');

        $dist = EnvFile::fromFile($this->projectDir . '/.env.local.dist');
        $local = EnvFile::fromFile($localPath);
        $missing = [];
        $placeholders = [];
        foreach ($dist->entries as $key => $entry) {
            $value = $this->env($key);
            if ($entry['required'] && $value === '') {
                $missing[] = $key;
            }
            foreach (self::PLACEHOLDERS as $placeholder) {
                if (str_contains($value, $placeholder)) {
                    $placeholders[] = $key;
                }
            }
        }
        $missing === [] ? $this->ok('Toutes les clés obligatoires sont renseignées.') : $this->error('Clés obligatoires vides : ' . implode(', ', $missing) . '.');
        $placeholders === [] ? $this->ok('Aucune valeur d\'exemple restante.') : $this->error('Valeurs d\'exemple à remplacer : ' . implode(', ', array_unique($placeholders)) . '.');

        str_starts_with($this->env('DATABASE_URL'), 'sqlite:')
            ? $this->ok('Base SQLite.')
            : $this->error('DATABASE_URL n\'est pas une base SQLite : corriger .env.local (voir .env.local.dist).');

        $obsolete = array_values(array_filter($local->keys(), static fn (string $k) => !$dist->has($k)));
        if ($obsolete !== []) {
            $this->warning('Clés obsolètes dans .env.local : ' . implode(', ', $obsolete) . ' (make env NETTOYER=1).');
        }

        if ($this->environment !== 'prod') {
            $this->ok(sprintf('Environnement « %s » : contrôles de production ignorés.', $this->environment));

            return;
        }
        strlen($this->env('APP_SECRET')) >= 32 ? $this->ok('APP_SECRET assez long.') : $this->error('APP_SECRET trop court (32 caractères au moins) : voir .env.local.dist.');
        $uri = $this->env('DEFAULT_URI');
        str_starts_with($uri, 'https://') && !str_contains($uri, 'localhost')
            ? $this->ok('DEFAULT_URI en https : ' . $uri . '.')
            : $this->error('DEFAULT_URI doit être l\'adresse publique en https (actuellement « ' . $uri . ' »).');
        str_starts_with($this->env('MAILER_DSN'), 'null:')
            ? $this->error('MAILER_DSN vaut null : aucun e-mail ne partirait (ni contact, ni codes de connexion).')
            : $this->ok('MAILER_DSN configuré.');
    }

    private function checkPhp(): void
    {
        $composer = json_decode((string) file_get_contents($this->projectDir . '/composer.json'), true);
        $min = ltrim((string) ($composer['require']['php'] ?? '8.4'), '>=^~ ');
        version_compare(PHP_VERSION, $min, '>=') ? $this->ok("Version ≥ $min.") : $this->error("PHP $min ou plus récent est requis.");

        foreach (['pdo_sqlite' => 'base de données', 'ctype' => 'Symfony', 'iconv' => 'Symfony'] as $ext => $why) {
            extension_loaded($ext) ? $this->ok("Extension $ext.") : $this->error("Extension $ext manquante ($why).");
        }
        // Photos téléversées depuis le dashboard (redimensionnement, WebP, orientation).
        $webp = function_exists('imagewebp') && (gd_info()['WebP Support'] ?? false);
        $webp ? $this->ok('Extension gd avec WebP.') : $this->warning('Extension gd avec WebP absente : nécessaire pour les photos du dashboard.');
        extension_loaded('exif') ? $this->ok('Extension exif.') : $this->warning('Extension exif absente : l\'orientation des photos de téléphone ne serait pas corrigée.');
    }

    private function checkFiles(): void
    {
        $var = $this->projectDir . '/var';
        is_dir($var) && is_writable($var) ? $this->ok('var/ inscriptible.') : $this->error('var/ doit être inscriptible par PHP (base, cache, journaux).');

        $missing = array_filter(
            array_keys(SymfonyLoginCodeMailer::IMAGES),
            fn (string $file) => !is_file($this->loginMailer->imagesDir() . '/' . $file),
        );
        $missing === []
            ? $this->ok('Images de l\'e-mail de connexion présentes.')
            : $this->warning('Images de l\'e-mail de connexion absentes (' . implode(', ', $missing) . ') : le code part quand même, sans le logo.');

        $pdf = $this->projectDir . '/public/menu.pdf';
        if (!is_file($pdf)) {
            $this->warning('public/menu.pdf absent : le lien « Carte » mènerait à une erreur.');
        } elseif (!is_writable($pdf)) {
            $this->warning('public/menu.pdf non inscriptible : il ne pourra pas être remplacé depuis le dashboard.');
        } else {
            $this->ok('public/menu.pdf présent et remplaçable.');
        }
    }

    private function checkDatabase(): void
    {
        try {
            $pending = count($this->migrations->getMigrationStatusCalculator()->getNewMigrations());
        } catch (\Throwable $e) {
            $this->error('Base inaccessible : ' . $e->getMessage());

            return;
        }
        if (is_file($this->projectDir . '/var/base-echec.txt')) {
            $this->error('La dernière mise à niveau automatique de la base a échoué (sauvegarde restaurée) : voir le journal du serveur.');
        }
        if ($pending > 0) {
            $this->error("$pending migration(s) en attente : elles s'appliquent à la prochaine visite en production (make db en local).");
        } else {
            $this->ok('Migrations à jour.');
            $this->checkContents();
        }

        $this->checkBackup();
    }

    private function checkContents(): void
    {
        try {
            $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID) !== null
                ? $this->ok('Contenus du site présents.')
                : $this->error('Contenus du site absents : lancer « make deploy » (reprise automatique).');
            $count = count($this->allowedEmails->all());
            $count > 0
                ? $this->ok("$count adresse(s) autorisée(s) sur le dashboard.")
                : $this->warning('Aucune adresse autorisée sur le dashboard : renseigner ADMIN_BOOTSTRAP_EMAIL (production) ou make acces EMAIL=… (local).');
        } catch (\Throwable $e) {
            $this->error('Lecture de la base impossible : ' . $e->getMessage());
        }
    }

    private function checkBackup(): void
    {
        $latest = $this->backup->latest();
        if ($latest === null) {
            $this->warning('Aucune sauvegarde de la base pour l\'instant (l\'entretien quotidien la fera).');
        } else {
            $age = (time() - filemtime($latest)) / 3600;
            $age <= self::BACKUP_MAX_AGE_HOURS
                ? $this->ok(sprintf('Dernière sauvegarde il y a %d h.', $age))
                : $this->warning(sprintf('Dernière sauvegarde il y a %d h : l\'entretien automatique ne passe plus ?', $age));
        }
    }

    private function checkServer(): void
    {
        $upload = self::bytes((string) ini_get('upload_max_filesize'));
        $post = self::bytes((string) ini_get('post_max_size'));
        $upload >= self::MIN_UPLOAD_BYTES && ($post === 0 || $post >= $upload)
            ? $this->ok(sprintf('Envoi de fichiers : %s par fichier, %s par envoi.', ini_get('upload_max_filesize'), ini_get('post_max_size')))
            : $this->warning(sprintf('Envoi de fichiers limité (upload_max_filesize %s, post_max_size %s) : 2M au moins, post_max_size ≥ upload_max_filesize.', ini_get('upload_max_filesize'), ini_get('post_max_size')));

        $savePath = (string) ini_get('session.save_path');
        $inside = $savePath !== '' && str_starts_with((string) realpath($savePath), (string) realpath($this->projectDir));
        !$inside || (int) ini_get('session.gc_probability') > 0
            ? $this->ok('Sessions : ' . ($inside ? 'nettoyées par PHP.' : 'stockées hors du site (' . ($savePath ?: 'dossier système') . '), hors quota.'))
            : $this->warning('Sessions stockées dans le site et jamais nettoyées (session.gc_probability = 0).');

        $last = $this->maintenance->lastRun();
        if ($last === null) {
            $this->warning('Aucun entretien encore passé (il se déclenche tout seul en production, sinon app:entretien).');
        } else {
            $age = (time() - $last) / 3600;
            $age <= self::BACKUP_MAX_AGE_HOURS
                ? $this->ok(sprintf('Dernier entretien il y a %d h.', $age))
                : $this->warning(sprintf('Dernier entretien il y a %d h.', $age));
        }

        $build = @file_get_contents($this->projectDir . '/config/build.txt');
        $this->ok('Version du site : ' . ($build === false ? 'développement' : trim($build)) . ', base ' . ($this->upgrader->appliedVersion() ?? 'non suivie') . '.');

        if ($this->disk->quota() > 0) {
            $used = $this->disk->lastMeasure()['octets'] ?? $this->disk->measure();
            $line = sprintf('Place utilisée : %.1f Mo sur %d Mo (ménage automatique au-delà de %d Mo).', $used / 1048576, $this->disk->quota() / 1048576, $this->disk->limit() / 1048576);
            if ($used >= $this->disk->warningLevel()) {
                $this->warning($line);
            } else {
                $this->ok($line);
            }
        } else {
            $free = @disk_free_space($this->projectDir . '/var');
            $free === false ? $this->warning('Espace disque libre inconnu.') : $this->ok(sprintf('Espace disque : %.1f Go libres (pas de quota).', $free / 1024 ** 3));
        }
    }

    private function env(string $key): string
    {
        return (string) ($_SERVER[$key] ?? $_ENV[$key] ?? getenv($key) ?: '');
    }

    private static function bytes(string $value): int
    {
        $value = trim($value);
        $unit = strtolower(substr($value, -1));
        $number = (int) $value;

        return match ($unit) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function section(string $title): void
    {
        $this->section = $title;
    }

    private function ok(string $message): void
    {
        $this->rows[] = ['section' => $this->section, 'level' => 'ok', 'message' => $message];
    }

    private function warning(string $message): void
    {
        $this->rows[] = ['section' => $this->section, 'level' => 'warning', 'message' => $message];
    }

    private function error(string $message): void
    {
        $this->rows[] = ['section' => $this->section, 'level' => 'error', 'message' => $message];
    }
}
