<?php

namespace App\Opening\Infrastructure\Doctrine;

use App\Opening\Domain\ScheduleRepositoryInterface;
use App\Opening\Domain\ScheduleStoreInterface;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Shared\Domain\Weekday;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineScheduleRepository implements ScheduleRepositoryInterface, ScheduleStoreInterface
{
    public function __construct(private EntityManagerInterface $em) {}

    public function schedule(): WeeklySchedule
    {
        $ranges = [];
        foreach (Weekday::cases() as $day) {
            $ranges[$day->value] = [];
        }
        foreach ($this->em->getRepository(OpeningSlotEntity::class)->findAll() as $slot) {
            $ranges[$slot->weekday][] = TimeRange::fromMinutes($slot->opensAt, $slot->closesAt);
        }

        return new WeeklySchedule($ranges);
    }

    public function load(): WeeklySchedule
    {
        return $this->schedule();
    }

    public function save(WeeklySchedule $schedule, \DateTimeImmutable $at, string $by): void
    {
        $this->em->wrapInTransaction(function () use ($schedule, $at, $by): void {
            $this->em->createQueryBuilder()->delete(OpeningSlotEntity::class, 's')->getQuery()->execute();
            foreach (Weekday::cases() as $day) {
                foreach ($schedule->rangesFor($day) as $range) {
                    $this->em->persist(new OpeningSlotEntity($day->value, $range->openMinute(), $range->closeMinute(), $at, $by));
                }
            }
        });
    }
}
