<?php

namespace App\Opening\Domain;

use App\Shared\Domain\CalendarDay;

use App\Shared\Domain\Weekday;

/**
 * Les jours spéciaux, pour les calculs publics : créneaux d'une date (le jour
 * spécial remplace l'horaire habituel) et lecture des jours à venir.
 */
final readonly class SpecialDayCalendar
{
    /** @var list<SpecialDay> */
    private array $days;

    /** @param list<SpecialDay> $days */
    public function __construct(array $days = [])
    {
        $this->days = array_values($days);
    }

    /** @return list<TimeRange>|null créneaux du jour spécial qui couvre la date ; null si jour ordinaire */
    public function rangesOn(\DateTimeImmutable $date): ?array
    {
        foreach ($this->days as $day) {
            if ($day->covers($date)) {
                return $day->ranges;
            }
        }

        return null;
    }

    /**
     * Créneaux effectifs d'une date : ceux du jour spécial s'il y en a un,
     * sinon l'horaire habituel du jour de la semaine.
     *
     * @return list<TimeRange>
     */
    public function rangesFor(WeeklySchedule $schedule, \DateTimeImmutable $date): array
    {
        return $this->rangesOn($date) ?? array_values($schedule->rangesFor(Weekday::fromDate($date)));
    }

    /**
     * Jours spéciaux des `$days` prochains jours, aujourd'hui compris, jour
     * par jour (une période est dépliée), pour l'affichage public.
     *
     * @return list<array{date: \DateTimeImmutable, ranges: list<TimeRange>}>
     */
    public function nextDays(\DateTimeImmutable $today, int $days = 14): array
    {
        $out = [];
        $midnight = CalendarDay::of($today);
        for ($i = 0; $i < $days; ++$i) {
            $date = $midnight->modify("+{$i} day");
            $ranges = $this->rangesOn($date);
            if ($ranges !== null) {
                $out[] = ['date' => $date, 'ranges' => $ranges];
            }
        }

        return $out;
    }

    /** @return list<SpecialDay> */
    public function all(): array
    {
        return $this->days;
    }
}
