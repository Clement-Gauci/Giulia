<?php

namespace App\Shared\Infrastructure\Photo;

use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoStorageInterface;
use Doctrine\DBAL\Connection;

/**
 * Supprime les photos envoyées qui ne sont plus utilisées : photo remplacée
 * dont la suppression a échoué, ou envoi jamais enregistré. Une photo récente
 * est épargnée (un envoi peut être en cours d'enregistrement).
 */
final readonly class OrphanPhotoPurger
{
    public const GRACE_HOURS = 24;

    public function __construct(
        private PhotoStorageInterface $storage,
        private Connection $connection,
    ) {}

    /** Renvoie le nombre de photos supprimées. */
    public function purge(\DateTimeImmutable $now): int
    {
        $limit = $now->modify(sprintf('-%d hours', self::GRACE_HOURS));
        $purged = 0;

        foreach (PhotoKind::cases() as $kind) {
            $used = array_flip($this->usedKeys($kind));
            foreach ($this->storage->keys($kind) as $key => $writtenAt) {
                if (!isset($used[$key]) && $writtenAt < $limit) {
                    $this->storage->delete($kind, $key);
                    ++$purged;
                }
            }
        }

        return $purged;
    }

    /** @return list<string> */
    private function usedKeys(PhotoKind $kind): array
    {
        $table = match ($kind) {
            PhotoKind::Pizza => 'pizza',
            PhotoKind::Special => 'monthly_special',
        };

        return array_values(array_filter(
            $this->connection->fetchFirstColumn(sprintf('SELECT photo FROM %s WHERE photo IS NOT NULL', $table)),
            'is_string',
        ));
    }
}
