<?php

namespace App\Opening\Infrastructure\Doctrine;

use App\Shared\Domain\CalendarDay;

use App\Opening\Domain\Closure;
use App\Opening\Domain\ClosureCalendar;
use App\Opening\Domain\ClosurePeriod;
use App\Opening\Domain\ClosureRepositoryInterface;
use App\Opening\Domain\ClosureStoreInterface;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineClosureRepository implements ClosureRepositoryInterface, ClosureStoreInterface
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

    public function all(): array
    {
        return array_map(
            self::toDomain(...),
            $this->em->getRepository(ClosureEntity::class)->findBy([], ['startsOn' => 'ASC', 'id' => 'ASC']),
        );
    }

    public function find(int $id): ?Closure
    {
        $entity = $this->em->find(ClosureEntity::class, $id);

        return $entity === null ? null : self::toDomain($entity);
    }

    public function save(Closure $closure, \DateTimeImmutable $at, string $by): int
    {
        $entity = $closure->id === null ? null : $this->em->find(ClosureEntity::class, $closure->id);
        if ($entity === null) {
            $entity = new ClosureEntity($closure->from, $closure->until);
            $this->em->persist($entity);
        }
        $entity->startsOn = $closure->from;
        $entity->endsOn = $closure->until;
        $entity->reason = $closure->reason;
        $entity->updatedAt = $at;
        $entity->updatedBy = $by;
        $this->em->flush();

        return (int) $entity->id;
    }

    public function delete(int $id): bool
    {
        $entity = $this->em->find(ClosureEntity::class, $id);
        if ($entity === null) {
            return false;
        }
        $this->em->remove($entity);
        $this->em->flush();

        return true;
    }

    /** Supprime les fermetures terminées avant `$before` ; renvoie leur nombre. */
    public function purgeEndedBefore(\DateTimeImmutable $before): int
    {
        return $this->em->createQueryBuilder()
            ->delete(ClosureEntity::class, 'c')
            ->where('c.endsOn < :before')
            ->setParameter('before', CalendarDay::key($before))
            ->getQuery()
            ->execute();
    }

    private static function toDomain(ClosureEntity $e): Closure
    {
        return new Closure($e->id, $e->startsOn, $e->endsOn, $e->reason);
    }
}
