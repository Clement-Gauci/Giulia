<?php
namespace App\Opening\UI;

use App\Opening\Domain\SpecialDayCalendar;
use App\Opening\Domain\SpecialDayRepositoryInterface;
use App\Shared\Domain\Clock;
use App\Opening\Domain\ClosureRepositoryInterface;
use App\Opening\Domain\OpeningStatus;
use App\Opening\Domain\ScheduleRepositoryInterface;
use App\Shared\Domain\Weekday;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class OpeningStatusExtension extends AbstractExtension
{
    public function __construct(
        private ScheduleRepositoryInterface $schedule,
        private Clock $clock,
        private ClosureRepositoryInterface $closures,
        private ?SpecialDayRepositoryInterface $specialDays = null,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('opening_status', $this->status(...)),
            new TwigFunction('weekly_hours', $this->weeklyHours(...)),
            new TwigFunction('exceptional_hours', $this->exceptionalHours(...)),
        ];
    }

    public function status(): OpeningStatus
    {
        return OpeningStatus::compute($this->schedule->schedule(), $this->clock->now(), $this->closures->closures(), $this->specialDays?->specialDays());
    }

    /** @return list<array{day: string, value: string}> encadré « Horaires exceptionnels » (vide : rien à afficher) */
    public function exceptionalHours(): array
    {
        return ExceptionalHours::rows($this->closures->closures(), $this->specialDays?->specialDays() ?? new SpecialDayCalendar(), $this->clock->now());
    }

    /**
     * Tableau de la semaine. La ligne d'aujourd'hui donne la VRAIE valeur du
     * jour quand il est exceptionnel (« Fermé » pendant une fermeture, ou les
     * créneaux du jour spécial), marquée `exceptional` : elle ne contredit
     * jamais l'encadré « Horaires exceptionnels ». Les autres jours restent
     * l'horaire habituel.
     *
     * @return array<int, array{day: string, hours: string, today: bool, exceptional: bool}>
     */
    public function weeklyHours(): array
    {
        $schedule = $this->schedule->schedule();
        $now = $this->clock->now();
        $today = Weekday::fromDate($now);
        $todayExceptional = null;
        if ($this->closures->closures()->activeOn($now) !== null) {
            $todayExceptional = 'Fermé';
        } elseif (($ranges = $this->specialDays?->specialDays()->rangesOn($now)) !== null) {
            $todayExceptional = self::hours($ranges);
        }
        $rows = [];
        foreach (Weekday::cases() as $day) {
            $isToday = $day === $today;
            $exceptional = $isToday && $todayExceptional !== null;
            $rows[] = [
                'day' => $day->label(),
                'hours' => $exceptional ? $todayExceptional : self::hours($schedule->rangesFor($day)),
                'today' => $isToday,
                'exceptional' => $exceptional,
            ];
        }
        return $rows;
    }

    /** @param list<\App\Opening\Domain\TimeRange> $ranges « 10h – 14h30 · 17h – 21h30 », ou « Fermé » */
    private static function hours(array $ranges): string
    {
        return $ranges === []
            ? 'Fermé'
            : implode(' · ', array_map(static fn ($r) => $r->openLabel() . ' – ' . $r->closeLabel(), $ranges));
    }
}
