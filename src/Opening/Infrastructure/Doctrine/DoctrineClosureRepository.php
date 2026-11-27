<?php

namespace App\Opening\Infrastructure\Doctrine;

use App\Opening\Domain\ClosureCalendar;
use App\Opening\Domain\ClosurePeriod;
use App\Opening\Domain\ClosureRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineClosureRepository implements ClosureRepositoryInterface
{
    public function __construct(private EntityManagerInterface $em) {}

    public function closures(): ClosureCalendar
    {
        $rows = $this->em->getRepository(ClosureEntity::class)->findBy([], ['startsOn' => 'ASC']);

        return new ClosureCalendar(array_map(
            static fn (ClosureEntity $e) => new ClosurePeriod($e->startsOn, $e->endsOn),
            $rows,
        ));
    }

    /** Supprime les fermetures terminées avant `$before` ; renvoie leur nombre. */
    public function purgeEndedBefore(\DateTimeImmutable $before): int
    {
        return $this->em->createQueryBuilder()
            ->delete(ClosureEntity::class, 'c')
            ->where('c.endsOn < :before')
            ->setParameter('before', $before->format('Y-m-d'))
            ->getQuery()
            ->execute();
    }
}
