<?php

namespace App\Opening\Infrastructure\Doctrine;

use App\Shared\Domain\CalendarDay;

use App\Opening\Domain\SpecialDay;
use App\Opening\Domain\SpecialDayCalendar;
use App\Opening\Domain\SpecialDayRepositoryInterface;
use App\Opening\Domain\SpecialDayStoreInterface;
use App\Opening\Domain\TimeRange;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineSpecialDayRepository implements SpecialDayRepositoryInterface, SpecialDayStoreInterface
{
    public function __construct(private EntityManagerInterface $em) {}

    public function specialDays(): SpecialDayCalendar
    {
        return new SpecialDayCalendar($this->all());
    }

    public function all(): array
    {
        return array_map(
            self::toDomain(...),
            $this->em->getRepository(SpecialDayEntity::class)->findBy([], ['startsOn' => 'ASC', 'id' => 'ASC']),
        );
    }

    public function find(int $id): ?SpecialDay
    {
        $entity = $this->em->find(SpecialDayEntity::class, $id);

        return $entity === null ? null : self::toDomain($entity);
    }

    public function save(SpecialDay $day, \DateTimeImmutable $at, string $by): int
    {
        $entity = $day->id === null ? null : $this->em->find(SpecialDayEntity::class, $day->id);
        if ($entity === null) {
            $entity = new SpecialDayEntity($day->from, $day->until, []);
            $this->em->persist($entity);
        }
        $entity->startsOn = $day->from;
        $entity->endsOn = $day->until;
        $entity->slots = array_map(static fn (TimeRange $r) => [$r->openMinute(), $r->closeMinute()], $day->ranges);
        $entity->reason = $day->reason;
        $entity->updatedAt = $at;
        $entity->updatedBy = $by;
        $this->em->flush();

        return (int) $entity->id;
    }

    public function delete(int $id): bool
    {
        $entity = $this->em->find(SpecialDayEntity::class, $id);
        if ($entity === null) {
            return false;
        }
        $this->em->remove($entity);
        $this->em->flush();

        return true;
    }

    /** Supprime les jours spéciaux terminés avant `$before` ; renvoie leur nombre. */
    public function purgeEndedBefore(\DateTimeImmutable $before): int
    {
        return $this->em->createQueryBuilder()
            ->delete(SpecialDayEntity::class, 'd')
            ->where('d.endsOn < :before')
            ->setParameter('before', CalendarDay::key($before))
            ->getQuery()
            ->execute();
    }

    private static function toDomain(SpecialDayEntity $e): SpecialDay
    {
        return new SpecialDay($e->id, $e->startsOn, $e->endsOn, array_map(
            static fn (array $slot) => TimeRange::fromMinutes((int) $slot[0], (int) $slot[1]),
            array_values($e->slots),
        ), $e->reason);
    }
}
