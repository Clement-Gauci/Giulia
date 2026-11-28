<?php

namespace App\Shared\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * Réglages SQLite appliqués à l'ouverture de chaque connexion, avant toute
 * requête : SQLite refuse de changer de journal tant qu'une instruction est
 * ouverte (« database table is locked »).
 *
 * - journal WAL : les lectures du site ne sont jamais bloquées par une
 *   écriture du dashboard ; le fichier -wal est vidé par app:entretien ;
 * - busy_timeout : une écriture concurrente attend jusqu'à 5 s au lieu
 *   d'échouer aussitôt.
 */
#[AsMiddleware]
final class SqlitePragmasMiddleware implements Middleware
{
    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(#[\SensitiveParameter] array $params): Connection
            {
                $connection = parent::connect($params);
                if (str_contains((string) ($params['driver'] ?? ''), 'sqlite') && ($params['memory'] ?? false) !== true) {
                    $connection->exec('PRAGMA busy_timeout = 5000');
                    $connection->query('PRAGMA journal_mode = WAL')->free();
                }

                return $connection;
            }
        };
    }
}
