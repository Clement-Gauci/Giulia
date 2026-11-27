<?php

namespace App\Maintenance\UI;

use App\Maintenance\Infrastructure\SqliteBackup;
use App\Opening\Infrastructure\Doctrine\DoctrineClosureRepository;
use App\Shared\Domain\Clock;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\PruneableInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Entretien quotidien, à planifier une fois par jour (voir README) :
 * sauvegarde de la base avec rotation, purge des fermetures terminées depuis
 * plus de 30 jours, suppression des entrées expirées du cache (codes de
 * connexion, limiteurs) et remise à zéro du journal WAL de SQLite.
 *
 * Une seule ligne en sortie ; rien avec --quiet, sauf en cas d'erreur.
 */
#[AsCommand(name: 'app:entretien', description: 'Entretien quotidien : sauvegarde, purge et nettoyage (à planifier chaque jour)')]
final readonly class MaintenanceCommand
{
    public const CLOSURE_RETENTION_DAYS = 30;

    public function __construct(
        private SqliteBackup $backup,
        private DoctrineClosureRepository $closures,
        private Connection $connection,
        private Clock $clock,
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
    ) {}

    public function __invoke(
        OutputInterface $output,
        #[Option('Seulement la sauvegarde (avec sa rotation)')] bool $sauvegarde = false,
    ): int {
        $now = $this->clock->now();

        $file = $this->backup->backup($now);
        $rotated = $this->backup->rotate();
        $summary = sprintf('Sauvegarde %s (%d ancienne(s) supprimée(s))', basename($file), $rotated);

        if (!$sauvegarde) {
            $purged = $this->closures->purgeEndedBefore($now->modify(sprintf('-%d days', self::CLOSURE_RETENTION_DAYS)));
            $pruned = $this->cache instanceof PruneableInterface && $this->cache->prune();
            // WAL : lectures du site jamais bloquées par une écriture du
            // dashboard ; le checkpoint ramène le fichier -wal à zéro.
            $this->connection->executeQuery('PRAGMA journal_mode=WAL')->free();
            $this->connection->executeQuery('PRAGMA wal_checkpoint(TRUNCATE)')->free();

            $summary .= sprintf(', %d fermeture(s) purgée(s), cache %s, journal WAL vidé', $purged, $pruned ? 'nettoyé' : 'non nettoyable');
        }

        $output->writeln($summary . '.', OutputInterface::VERBOSITY_NORMAL);

        return Command::SUCCESS;
    }
}
