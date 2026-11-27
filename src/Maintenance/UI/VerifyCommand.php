<?php

namespace App\Maintenance\UI;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Maintenance\Infrastructure\EnvFile;
use App\Maintenance\Infrastructure\SqliteBackup;
use App\Shared\Infrastructure\Doctrine\SiteSettingsEntity;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Diagnostic de l'installation, en lecture seule : configuration, PHP,
 * fichiers, base, serveur. Une ligne par contrôle :
 *   ✔ bon · ⚠ à surveiller (n'empêche rien) · ✖ bloquant (code de sortie 1).
 *
 * --avant-deploiement : seulement ce qui doit être prêt AVANT make deploy
 * (la base et les contenus sont créés par le déploiement lui-même).
 */
#[AsCommand(name: 'app:verifier', description: 'Vérifie la configuration, PHP, les fichiers, la base et le serveur')]
final class VerifyCommand
{
    private const PLACEHOLDERS = ['UTILISATEUR', 'MOTDEPASSE', 'HOTE', 'XXXXXXXXXX'];
    private const MIN_UPLOAD_BYTES = 2 * 1024 * 1024;
    private const BACKUP_MAX_AGE_HOURS = 48;

    private int $errors = 0;
    private int $warnings = 0;
    private OutputInterface $output;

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
    ) {}

    public function __invoke(
        OutputInterface $output,
        #[Option('Seulement les contrôles nécessaires avant make deploy', name: 'avant-deploiement')] bool $beforeDeploy = false,
    ): int {
        $this->output = $output;

        $this->section('Configuration (.env.local)');
        $this->checkConfiguration();

        $this->section('PHP ' . PHP_VERSION);
        $this->checkPhp();

        $this->section('Fichiers');
        $this->checkFiles();

        if (!$beforeDeploy) {
            $this->section('Base de données');
            $this->checkDatabase();

            $this->section('Serveur');
            $this->checkServer();
        }

        $output->writeln('');
        if ($this->errors > 0) {
            $output->writeln(sprintf('✖ %d problème(s) bloquant(s), %d avertissement(s).', $this->errors, $this->warnings));

            return Command::FAILURE;
        }
        $output->writeln($this->warnings > 0 ? sprintf('✔ Rien de bloquant, %d avertissement(s).', $this->warnings) : '✔ Tout est en ordre.');

        return Command::SUCCESS;
    }

    private function checkConfiguration(): void
    {
        $localPath = $this->projectDir . '/.env.local';
        if (!is_file($localPath)) {
            $this->error('.env.local absent : lancer « make env » puis le renseigner.');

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
        if ($pending > 0) {
            $this->error("$pending migration(s) en attente : lancer « make deploy ».");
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
                : $this->warning('Aucune adresse autorisée sur le dashboard : make acces EMAIL=prenom@exemple.fr');
        } catch (\Throwable $e) {
            $this->error('Lecture de la base impossible : ' . $e->getMessage());
        }
    }

    private function checkBackup(): void
    {
        $latest = $this->backup->latest();
        if ($latest === null) {
            $this->warning('Aucune sauvegarde de la base : planifier app:entretien (voir README).');
        } else {
            $age = (time() - filemtime($latest)) / 3600;
            $age <= self::BACKUP_MAX_AGE_HOURS
                ? $this->ok(sprintf('Dernière sauvegarde il y a %d h.', $age))
                : $this->warning(sprintf('Dernière sauvegarde il y a %d h : la tâche planifiée app:entretien tourne-t-elle ?', $age));
        }
    }

    private function checkServer(): void
    {
        $upload = self::bytes((string) ini_get('upload_max_filesize'));
        $post = self::bytes((string) ini_get('post_max_size'));
        $upload >= self::MIN_UPLOAD_BYTES && ($post === 0 || $post >= $upload)
            ? $this->ok(sprintf('Envoi de fichiers : %s par fichier, %s par envoi.', ini_get('upload_max_filesize'), ini_get('post_max_size')))
            : $this->warning(sprintf('Envoi de fichiers limité (upload_max_filesize %s, post_max_size %s) : 2M au moins, post_max_size ≥ upload_max_filesize.', ini_get('upload_max_filesize'), ini_get('post_max_size')));

        // Valeurs de PHP en ligne de commande : PHP-FPM peut avoir les siennes.
        (int) ini_get('session.gc_probability') > 0 || is_file('/etc/cron.d/php')
            ? $this->ok('Ramasse-miettes des sessions actif.')
            : $this->warning('Sessions jamais nettoyées (session.gc_probability = 0, sans tâche système) : régler php.ini.');

        $crontab = function_exists('shell_exec') ? (string) @shell_exec('crontab -l 2>/dev/null') : '';
        str_contains($crontab, 'app:entretien')
            ? $this->ok('Tâche planifiée app:entretien présente.')
            : $this->warning('Tâche planifiée app:entretien introuvable dans la crontab de cet utilisateur (voir README).');

        $free = @disk_free_space($this->projectDir . '/var');
        if ($free === false) {
            $this->warning('Espace disque libre inconnu.');
        } elseif ($free < 100 * 1024 ** 2) {
            $this->error(sprintf('Disque presque plein : %d Mo libres.', $free / 1024 ** 2));
        } elseif ($free < 500 * 1024 ** 2) {
            $this->warning(sprintf('Peu d\'espace disque : %d Mo libres.', $free / 1024 ** 2));
        } else {
            $this->ok(sprintf('Espace disque : %.1f Go libres.', $free / 1024 ** 3));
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
        $this->output->writeln(['', $title]);
    }

    private function ok(string $message): void
    {
        $this->output->writeln('  ✔ ' . $message);
    }

    private function warning(string $message): void
    {
        ++$this->warnings;
        $this->output->writeln('  ⚠ ' . $message);
    }

    private function error(string $message): void
    {
        ++$this->errors;
        $this->output->writeln('  ✖ ' . $message);
    }
}
