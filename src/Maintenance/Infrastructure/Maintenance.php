<?php

namespace App\Maintenance\Infrastructure;

use App\Opening\Infrastructure\Doctrine\DoctrineClosureRepository;
use App\Opening\Infrastructure\Doctrine\DoctrineSpecialDayRepository;
use App\Shared\Domain\Clock;
use App\Shared\Infrastructure\Photo\OrphanPhotoPurger;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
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
    /** Durée de « Rester connecté » (security.yaml, remember_me.lifetime). */
    public const REMEMBER_ME_DAYS = 90;
    /** Sauvegardes gardées quand la place manque. */
    public const KEEP_WHEN_SHORT = 3;

    public function __construct(
        private SqliteBackup $backup,
        private DoctrineClosureRepository $closures,
        private Connection $connection,
        private Clock $clock,
        private DiskBudget $disk,
        private OrphanPhotoPurger $photos,
        private LoggerInterface $logger,
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
        #[Autowire('%kernel.project_dir%/var')]
        private string $varDir,
        private ?DoctrineSpecialDayRepository $specialDays = null,
    ) {}

    /** Entretien complet ; renvoie une ligne de compte rendu. */
    public function daily(): string
    {
        $summary = $this->backupWithinBudget();
        $limit = $this->clock->now()->modify(sprintf('-%d days', self::CLOSURE_RETENTION_DAYS));
        $purged = $this->closures->purgeEndedBefore($limit);
        $specials = $this->specialDays?->purgeEndedBefore($limit) ?? 0;
        $pruned = $this->pruneCache();
        $photos = $this->photos->purge($this->clock->now());
        $tokens = $this->purgeRememberMeTokens();
        // Le journal WAL est activé à la connexion (SqlitePragmasMiddleware) ;
        // le checkpoint ramène ici le fichier -wal à zéro.
        $this->connection->executeQuery('PRAGMA wal_checkpoint(TRUNCATE)')->free();
        $size = $this->disk->measure();
        @file_put_contents($this->varDir . '/entretien.last', (string) time());

        return sprintf(
            '%s, %d fermeture(s) et %d jour(s) spécial(aux) purgé(s), %d photo(s) orpheline(s) supprimée(s), %d jeton(s) « Rester connecté » expiré(s) supprimé(s), cache %s, journal WAL vidé, site : %.1f Mo.',
            $summary, $purged, $specials, $photos, $tokens, $pruned ? 'nettoyé' : 'non nettoyable', $size / 1048576,
        );
    }

    /**
     * Jetons « Rester connecté » inutilisés depuis plus de 90 jours : leur
     * cookie a expiré, ils ne servent plus. Rien ne s'accumule.
     */
    public function purgeRememberMeTokens(): int
    {
        return (int) $this->connection->executeStatement(
            'DELETE FROM rememberme_token WHERE lastUsed < ?',
            [$this->clock->now()->modify(sprintf('-%d days', self::REMEMBER_ME_DAYS))],
            [Types::DATETIME_IMMUTABLE],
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
     * Fait de la place si le site dépasse le seuil de ménage, sans jamais
     * rien refuser, par étapes et en s'arrêtant dès que c'est suffisant :
     * sauvegardes réduites (3, puis la plus récente), journaux vidés, cache
     * expiré, fichiers temporaires. Le cache de l'application n'est PAS
     * vidé : le reconstruire demanderait justement de la place.
     *
     * @return list<string> ce qui a été fait
     */
    public function makeRoom(): array
    {
        $done = [];
        if (!$this->disk->needsRoom()) {
            return $done;
        }
        $steps = [
            'sauvegardes réduites à 3' => fn () => $this->backup->rotate(self::KEEP_WHEN_SHORT),
            'sauvegardes réduites à la plus récente' => fn () => $this->backup->rotate(1),
            'journaux vidés' => fn () => $this->emptyLogs(),
            'cache expiré supprimé' => fn () => $this->pruneCache(),
            'fichiers temporaires supprimés' => fn () => $this->removeTemporaryFiles(),
        ];
        foreach ($steps as $label => $step) {
            $step();
            $done[] = $label;
            $this->disk->measure();
            if (!$this->disk->needsRoom()) {
                break;
            }
        }
        $this->logger->warning('Ménage automatique : place presque épuisée sur l\'hébergement.', ['fait' => $done]);

        return $done;
    }

    /**
     * La sauvegarde du jour est toujours faite ; s'il faut de la place
     * ensuite, le ménage la fait (les anciennes sauvegardes partent d'abord).
     */
    private function backupWithinBudget(): string
    {
        $file = $this->backup->backup($this->clock->now());
        $rotated = $this->backup->rotate();
        $this->disk->account((int) filesize($file));
        $room = $this->makeRoom();

        return sprintf('Sauvegarde %s (%d ancienne(s) supprimée(s))', basename($file), $rotated)
            . ($room === [] ? '' : ', ménage : ' . implode(', ', $room));
    }

    private function emptyLogs(): void
    {
        foreach (glob($this->varDir . '/log/*') ?: [] as $file) {
            if (is_file($file)) {
                @file_put_contents($file, '');
            }
        }
    }

    private function removeTemporaryFiles(): void
    {
        foreach ([...(glob($this->varDir . '/*.tmp') ?: []), ...(glob($this->varDir . '/sauvegardes/*.tmp') ?: []), ...(glob($this->varDir . '/sauvegardes/*.part') ?: [])] as $file) {
            @unlink($file);
        }
    }
}
