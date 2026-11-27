<?php

namespace App\Maintenance\Infrastructure;

use App\Content\Infrastructure\YamlContentImporter;
use App\Shared\Domain\Clock;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Mise à niveau automatique de la base après un déploiement, sans console :
 * l'hébergement n'offre ni SSH ni tâche planifiée.
 *
 * Coût d'une requête ordinaire : la lecture d'un petit fichier. Si la
 * dernière migration livrée n'est pas celle enregistrée dans var/, sous
 * verrou : sauvegarde de la base, migrations (toutes additives), reprise des
 * contenus si la base est vide, puis enregistrement de la version. En cas
 * d'échec, la sauvegarde est restaurée et un nouvel essai n'a lieu qu'après
 * RETRY_AFTER secondes (pas une sauvegarde par requête).
 *
 * Le verrou est un flock : il disparaît avec le processus, il ne peut pas
 * rester coincé.
 */
final class SchemaUpgrader
{
    public const RETRY_AFTER = 600;

    public function __construct(
        #[Autowire('%kernel.project_dir%/migrations')]
        private string $migrationsDir,
        #[Autowire('%kernel.project_dir%/migrations/reprise')]
        private string $contentsDir,
        #[Autowire('%kernel.project_dir%/var')]
        private string $varDir,
        private Connection $connection,
        #[Autowire(service: 'doctrine.migrations.dependency_factory')]
        private DependencyFactory $migrations,
        private YamlContentImporter $importer,
        private SqliteBackup $backup,
        private Clock $clock,
        private LoggerInterface $logger,
    ) {}

    /** Dernière migration livrée avec le code (nom de classe, ex. Version20261127225951). */
    public function shippedVersion(): ?string
    {
        $files = glob($this->migrationsDir . '/Version*.php') ?: [];
        if ($files === []) {
            return null;
        }
        sort($files);

        return basename(end($files), '.php');
    }

    public function appliedVersion(): ?string
    {
        $value = @file_get_contents($this->marker());

        return $value === false ? null : trim($value);
    }

    public function isUpToDate(): bool
    {
        return $this->shippedVersion() === null || $this->shippedVersion() === $this->appliedVersion();
    }

    /**
     * @return 'ok'|'busy'|'failed' busy : une autre requête migre en ce moment ;
     *                              failed : échec récent, base restaurée
     */
    public function upgrade(): string
    {
        if ($this->isUpToDate()) {
            return 'ok';
        }
        if (is_file($this->failureMarker()) && time() - (int) filemtime($this->failureMarker()) < self::RETRY_AFTER) {
            return 'failed';
        }

        @mkdir($this->varDir, 0770, true);
        $lock = fopen($this->varDir . '/migration.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return 'busy';
        }

        try {
            if ($this->isUpToDate()) {
                return 'ok'; // une autre requête vient de finir
            }

            return $this->migrate();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function migrate(): string
    {
        $database = (string) ($this->connection->getParams()['path'] ?? '');
        $backup = $database !== '' && is_file($database) && filesize($database) > 0
            ? $this->backup->backup($this->clock->now())
            : null;

        try {
            $this->migrations->getMetadataStorage()->ensureInitialized();
            $target = $this->migrations->getVersionAliasResolver()->resolveVersionAlias('latest');
            $plan = $this->migrations->getMigrationPlanCalculator()->getPlanUntilVersion($target);
            $this->migrations->getMigrator()->migrate($plan, (new MigratorConfiguration())->setAllOrNothing(true));

            if (!$this->importer->hasContent()) {
                $this->importer->import($this->contentsDir);
            }

            file_put_contents($this->marker(), $this->shippedVersion() . "\n");
            @unlink($this->failureMarker());
            $this->backup->rotate();
            $this->logger->notice('Base mise à niveau automatiquement.', ['version' => $this->shippedVersion()]);

            return 'ok';
        } catch (\Throwable $e) {
            $this->logger->critical('Échec de la mise à niveau automatique de la base : restauration de la sauvegarde.', ['exception' => $e]);
            if ($backup !== null) {
                $this->backup->restore($backup, $database);
            }
            touch($this->failureMarker());

            return 'failed';
        }
    }

    private function marker(): string
    {
        return $this->varDir . '/base-version.txt';
    }

    private function failureMarker(): string
    {
        return $this->varDir . '/base-echec.txt';
    }
}
