<?php
namespace App\Opening\Domain;

use App\Shared\Domain\CalendarDay;
use App\Shared\Domain\Month;
use App\Shared\Domain\Weekday;

final readonly class OpeningStatus
{
    private function __construct(
        private bool $open,
        private string $label,
        private string $detail,
    ) {}

    /** Les jours spéciaux (`$specials`) remplacent l'horaire habituel de leurs dates. */
    public static function compute(WeeklySchedule $schedule, \DateTimeImmutable $now, ?ClosureCalendar $closures = null, ?SpecialDayCalendar $specials = null): self
    {
        $closures ??= new ClosureCalendar([]);
        $specials ??= new SpecialDayCalendar();

        // 0) Fermeture exceptionnelle (congés) en cours : on annonce le premier
        //    jour réellement ouvert, pas le simple lendemain de la fermeture.
        if ($closures->activeOn($now) !== null) {
            $reopening = $closures->nextOpeningDay($schedule, $now, specials: $specials);
            $detail = $reopening === null
                ? ''
                : 'Réouverture le ' . self::dateLabel($reopening) . ' à ' . self::firstOpening($schedule, $specials, $reopening);
            return new self(false, 'En congés', $detail);
        }

        $today = $specials->rangesFor($schedule, $now);
        $minute = ((int) $now->format('G')) * 60 + (int) $now->format('i');

        // 1) Ouvert dans un créneau du jour ?
        foreach ($today as $range) {
            if ($range->contains($minute)) {
                return new self(true, 'Ouvert', 'Ouvert jusqu’à ' . $range->closeLabel());
            }
        }

        // 2) Un créneau plus tard aujourd’hui ?
        foreach ($today as $range) {
            if ($minute < $range->openMinute()) {
                return new self(false, 'Fermé', 'Ouvre aujourd’hui à ' . $range->openLabel());
            }
        }

        // 3) Prochain jour ouvert, fermetures à venir comprises.
        $next = $closures->nextOpeningDay($schedule, $now, specials: $specials);
        if ($next === null) {
            return new self(false, 'Fermé', '');
        }
        $days = CalendarDay::daysBetween($now, $next);
        $when = match (true) {
            $days === 1 => 'demain',
            $days < 7 => strtolower(Weekday::fromDate($next)->label()),
            default => 'le ' . self::dateLabel($next),
        };

        return new self(false, 'Fermé', 'Ouvre ' . $when . ' à ' . self::firstOpening($schedule, $specials, $next));
    }

    /** « mardi 29 décembre » */
    private static function dateLabel(\DateTimeImmutable $date): string
    {
        return strtolower(Weekday::fromDate($date)->label()) . ' ' . $date->format('j') . ' ' . Month::fromDate($date)->label();
    }

    private static function firstOpening(WeeklySchedule $schedule, SpecialDayCalendar $specials, \DateTimeImmutable $date): string
    {
        return $specials->rangesFor($schedule, $date)[0]->openLabel();
    }

    public function isOpen(): bool
    {
        return $this->open;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function detail(): string
    {
        return $this->detail;
    }
}
