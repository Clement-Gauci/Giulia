<?php

namespace App\Shared\Infrastructure\Doctrine;

use App\Shared\Domain\Transaction;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Transaction au niveau de la connexion. Contrairement à wrapInTransaction(),
 * l'EntityManager reste OUVERT après un refus : la page peut se ré-afficher
 * (422) avec ses lectures. Il est vidé, pour relire l'état rétabli.
 */
final readonly class DoctrineTransaction implements Transaction
{
    public function __construct(private EntityManagerInterface $em) {}

    public function run(callable $work): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $result = $work();
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $connection->rollBack();
            $this->em->clear();

            throw $e;
        }
    }
}
