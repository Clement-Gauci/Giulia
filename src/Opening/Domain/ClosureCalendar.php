<?php
namespace App\Opening\Domain;

use App\Shared\Domain\CalendarDay;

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

    /** @return list<ClosurePeriod> */
    public function periods(): array
    {
        return $this->periods;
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

    /** Prochaine fermeture qui commence après `$date` (jour exclu), la plus proche. */
    public function nextAfter(\DateTimeImmutable $date): ?ClosurePeriod
    {
        $day = CalendarDay::key($date);
        $next = null;
        foreach ($this->periods as $period) {
            if (CalendarDay::key($period->from()) > $day && ($next === null || CalendarDay::key($period->from()) < CalendarDay::key($next->from()))) {
                $next = $period;
            }
        }

        return $next;
    }

    /**
     * Premier jour qui suit `$after`, hors fermeture, où l'établissement a au
     * moins un créneau (celui d'un jour spécial s'il y en a un) ; null si aucun
     * dans l'horizon (horaires vides ou fermeture sans fin prévue).
     */
    public function nextOpeningDay(WeeklySchedule $schedule, \DateTimeImmutable $after, int $horizonDays = 366, ?SpecialDayCalendar $specials = null): ?\DateTimeImmutable
    {
        $specials ??= new SpecialDayCalendar();
        $midnight = CalendarDay::of($after);
        for ($i = 1; $i <= $horizonDays; $i++) {
            $day = $midnight->modify("+{$i} day");
            if ($specials->rangesFor($schedule, $day) !== [] && $this->activeOn($day) === null) {
                return $day;
            }
        }
        return null;
    }
}
