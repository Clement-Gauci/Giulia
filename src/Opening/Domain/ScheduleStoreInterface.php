<?php
namespace App\Opening\Domain;

/** Port d'écriture des horaires (la lecture publique passe par ScheduleRepositoryInterface). */
interface ScheduleStoreInterface
{
    /** Les horaires actuels, pour pré-remplir l'écran. */
    public function load(): WeeklySchedule;

    /** Remplace toute la semaine. */
    public function save(WeeklySchedule $schedule, \DateTimeImmutable $at, string $by): void;
}
