<?php

namespace App\Opening\Infrastructure\Doctrine;

use App\Opening\Domain\ScheduleRepositoryInterface;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Shared\Domain\Weekday;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineScheduleRepository implements ScheduleRepositoryInterface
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
}
