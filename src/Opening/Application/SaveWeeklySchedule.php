<?php
namespace App\Opening\Application;

use App\Access\Domain\EmailAddress;
use App\Opening\Domain\ScheduleRejected;
use App\Opening\Domain\ScheduleRules;
use App\Opening\Domain\ScheduleStoreInterface;
use App\Shared\Domain\Clock;

/** Enregistre les horaires de la semaine (le statut ouvert / fermé et la réouverture suivent seuls). */
final readonly class SaveWeeklySchedule
{
    public function __construct(
        private ScheduleStoreInterface $schedules,
        private Clock $clock,
    ) {}

    /** @throws ScheduleRejected */
    public function __invoke(WeeklyScheduleInput $input, EmailAddress $by): void
    {
        $this->schedules->save(ScheduleRules::build($input->days), $this->clock->now(), $by->value);
    }
}
