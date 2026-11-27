<?php
namespace App\Opening\Domain;

use App\Shared\Domain\Weekday;

final readonly class ClosureCalendar
{
    /** @var ClosurePeriod[] */
    private array $periods;

    /** @param ClosurePeriod[] $periods */
    public function __construct(array $periods)
    {
        $this->periods = array_values($periods);
    }

    public function activeOn(\DateTimeImmutable $date): ?ClosurePeriod
    {
        foreach ($this->periods as $period) {
            if ($period->covers($date)) {
                return $period;
            }
        }
        return null;
    }

    /**
     * Premier jour qui suit `$after`, hors fermeture, où l'établissement a au
     * moins un créneau ; null si aucun dans l'horizon (horaires vides ou
     * fermeture sans fin prévue).
     */
    public function nextOpeningDay(WeeklySchedule $schedule, \DateTimeImmutable $after, int $horizonDays = 366): ?\DateTimeImmutable
    {
        $midnight = $after->setTime(0, 0);
        for ($i = 1; $i <= $horizonDays; $i++) {
            $day = $midnight->modify("+{$i} day");
            if ($schedule->rangesFor(Weekday::fromDate($day)) !== [] && $this->activeOn($day) === null) {
                return $day;
            }
        }
        return null;
    }
}
