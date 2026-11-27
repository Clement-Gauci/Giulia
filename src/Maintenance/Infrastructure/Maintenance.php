<?php

namespace App\Maintenance\Infrastructure;

use App\Opening\Infrastructure\Doctrine\DoctrineClosureRepository;
use App\Shared\Domain\Clock;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\PruneableInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * L'entretien, partagé par la commande app:entretien et le déclenchement
 * automatique (MaintenanceTrigger) : rien ne dépend d'une tâche planifiée.
 */
final readonly class Maintenance
{
    public const CLOSURE_RETENTION_DAYS = 30;
    /** Sauvegardes gardées quand la place manque. */
    public const KEEP_WHEN_SHORT = 2;

    public function __construct(
        private SqliteBackup $backup,
        private DoctrineClosureRepository $closures,
        private Connection $connection,
        private Clock $clock,
        private DiskBudget $disk,
        private LoggerInterface $logger,
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
        #[Autowire('%kernel.project_dir%/var')]
        private string $varDir,
    ) {}

    /** Entretien complet ; renvoie une ligne de compte rendu. */
    public function daily(): string
    {
        $summary = $this->backupWithinBudget();
        $purged = $this->closures->purgeEndedBefore($this->clock->now()->modify(sprintf('-%d days', self::CLOSURE_RETENTION_DAYS)));
        $pruned = $this->pruneCache();
        // Le journal WAL est activé à la connexion (SqlitePragmasMiddleware) ;
        // le checkpoint ramène ici le fichier -wal à zéro.
        $this->connection->executeQuery('PRAGMA wal_checkpoint(TRUNCATE)')->free();
        $size = $this->disk->measure();
        @file_put_contents($this->varDir . '/entretien.last', (string) time());

        return sprintf(
            '%s, %d fermeture(s) purgée(s), cache %s, journal WAL vidé, site : %.1f Mo.',
            $summary, $purged, $pruned ? 'nettoyé' : 'non nettoyable', $size / 1048576,
        );
    }

    /** La sauvegarde seule, avec sa rotation. */
    public function backupOnly(): string
    {
        return $this->backupWithinBudget() . '.';
    }

    /** Entrées expirées du cache (codes de connexion, limiteurs). */
    public function pruneCache(): bool
    {
        return $this->cache instanceof PruneableInterface && $this->cache->prune();
    }

    public function lastRun(): ?int
    {
        $value = @file_get_contents($this->varDir . '/entretien.last');

        return $value === false ? null : (int) $value;
    }

    /**
     * Sauvegarde si la place le permet : sinon on libère d'abord les plus
     * anciennes, et en dernier recours on s'abstient (sans rien casser).
     */
    private function backupWithinBudget(): string
    {
        $needed = (int) (($this->connection->getParams()['path'] ?? null) && is_file($this->connection->getParams()['path'])
            ? filesize($this->connection->getParams()['path'])
            : 0);
        $freed = 0;
        if (!$this->disk->allows($needed)) {
            $before = $this->backup->size();
            $freed = $this->backup->rotate(self::KEEP_WHEN_SHORT);
            $this->disk->account($this->backup->size() - $before);
        }
        if (!$this->disk->allows($needed)) {
            $this->logger->warning('Sauvegarde non faite : place insuffisante sur l\'hébergement.');

            return 'Sauvegarde NON faite (place insuffisante)';
        }

        $file = $this->backup->backup($this->clock->now());
        $rotated = $freed + $this->backup->rotate();
        $this->disk->account((int) filesize($file));

        return sprintf('Sauvegarde %s (%d ancienne(s) supprimée(s))', basename($file), $rotated);
    }
}
