<?php

namespace App\Access\UI;

use App\Shared\Domain\CalendarDay;
use App\Opening\Domain\SpecialDayCalendar;
use App\Opening\Domain\SpecialDayRepositoryInterface;
use App\Menu\Domain\MenuRepositoryInterface;
use App\Menu\Domain\SpecialRepositoryInterface;
use App\Opening\Domain\ClosureCalendar;
use App\Opening\Domain\ClosurePeriod;
use App\Opening\Domain\ClosureRepositoryInterface;
use App\Opening\Domain\OpeningStatus;
use App\Opening\Domain\ScheduleRepositoryInterface;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Month;
use App\Shared\Domain\Weekday;

/**
 * Données des deux blocs vedettes de l'accueil du dashboard (ACC-02 v2) :
 * « Aujourd'hui » (horaires, fermetures, à l'heure de Paris) et « Pizza du
 * moment » (ou, à défaut, la signature).
 */
final readonly class HomeView
{
    /** Frise de la journée : de 8:00 à 24:00. */
    private const DAY_START = 8 * 60;
    private const DAY_END = 24 * 60;

    public function __construct(
        private ScheduleRepositoryInterface $schedules,
        private ClosureRepositoryInterface $closures,
        private SpecialRepositoryInterface $specials,
        private MenuRepositoryInterface $menu,
        private Clock $clock,
        private ?SpecialDayRepositoryInterface $specialDays = null,
    ) {}

    /**
     * @return array{state: 'open'|'closed'|'conges', label: string, title: string, text: string,
     *               slots: list<array{left: float, width: float}>, now: ?float, aria: string}
     */
    public function today(): array
    {
        $now = $this->clock->now();
        $schedule = $this->schedules->schedule();
        $calendar = $this->closures->closures();
        $specials = $this->specialDays?->specialDays() ?? new SpecialDayCalendar();
        $ranges = $specials->rangesFor($schedule, $now);
        $minute = (int) $now->format('G') * 60 + (int) $now->format('i');

        $closure = $calendar->activeOn($now);
        if ($closure !== null) {
            $reopening = $this->reopening($calendar, $schedule, $now, fullDate: true, specials: $specials);

            return [
                'state' => 'conges',
                'label' => sprintf('En congés · du %s au %s', self::shortDate($closure->from()), self::shortDate($closure->until())),
                'title' => sprintf('En congés jusqu’au %s', self::shortDate($closure->until())),
                'text' => $reopening === null
                    ? 'Le site affiche « En congés ».'
                    : sprintf('Le site affiche « En congés » et la réouverture le %s.', $reopening),
                'slots' => [], 'now' => null,
                'aria' => 'En congés',
            ];
        }

        $label = 'Aujourd’hui · ' . self::longDate($now);
        $reopening = $this->reopening($calendar, $schedule, $now, specials: $specials);

        if ($ranges === []) {
            return [
                'state' => 'closed', 'label' => $label,
                'title' => 'Fermé aujourd’hui',
                'text' => sprintf('Fermé le %s, comme chaque semaine.', mb_strtolower(Weekday::fromDate($now)->label()))
                    . ($reopening === null ? '' : sprintf(' Réouverture %s.', $reopening)),
                'slots' => [], 'now' => null,
                'aria' => 'Fermé aujourd’hui',
            ];
        }

        $slots = self::slotsText($ranges);
        $next = self::nextClosureText($calendar->nextAfter($now));
        $timeline = array_map(fn (TimeRange $r) => [
            'left' => self::percent($r->openMinute()),
            'width' => round(self::percent($r->closeMinute()) - self::percent($r->openMinute()), 2),
        ], $ranges);
        $aria = sprintf('Ouvert %s, il est %s', implode(' et ', array_map(static fn (TimeRange $r) => 'de ' . self::hm($r->openMinute()) . ' à ' . self::hm($r->closeMinute()), $ranges)), self::hm($minute));

        $ranges = array_values($ranges);
        $last = end($ranges);

        // Ouvert ou fermé : même verdict que le site public et /api/status.
        if (OpeningStatus::compute($schedule, $now, $calendar, $specials)->isOpen()) {
            $current = $last;
            foreach ($ranges as $range) {
                if ($range->contains($minute)) {
                    $current = $range;
                    break;
                }
            }

            return [
                'state' => 'open', 'label' => $label,
                'title' => 'Ouvert jusqu’à ' . self::hm($current->closeMinute()),
                'text' => $slots . ' ' . $next,
                'slots' => $timeline, 'now' => self::percent($minute), 'aria' => $aria,
            ];
        }

        // Fermé avant l'ouverture ou entre deux créneaux : l'heure du prochain.
        $nextRange = null;
        foreach ($ranges as $range) {
            if ($minute < $range->openMinute()) {
                $nextRange = $range;
                break;
            }
        }
        $title = match (true) {
            $nextRange === null => 'Fermé' . ($reopening === null ? '' : ' · réouverture ' . $reopening),
            $nextRange === $ranges[0] => 'Fermé · ouvre à ' . self::hm($nextRange->openMinute()),
            default => 'Fermé · rouvre à ' . self::hm($nextRange->openMinute()),
        };

        return [
            'state' => 'closed', 'label' => $label, 'title' => $title,
            'text' => $slots . ' ' . $next,
            'slots' => $timeline, 'now' => self::percent($minute), 'aria' => $aria,
        ];
    }

    /**
     * @return array{kind: 'special'|'signature', label: string, name: string, text: string, price: string}|null
     */
    public function special(): ?array
    {
        $special = $this->specials->current();
        if ($special !== null) {
            return [
                'kind' => 'special',
                'label' => 'Pizza du moment' . ($special->period() ? ' · ' . $special->period() : ''),
                'name' => $special->name(),
                'text' => self::ingredients($special->ingredients()),
                'price' => $special->price()->format(),
            ];
        }

        $signature = $this->menu->signature();

        return $signature === null ? null : [
            'kind' => 'signature',
            'label' => 'Pizza signature · aucune pizza du moment active',
            'name' => $signature->name(),
            'text' => self::ingredients($signature->ingredients()),
            'price' => $signature->price()->format(),
        ];
    }

    /** « samedi à 10:00 », « mardi 29 décembre à 10:00 » au-delà d'une semaine. */
    private function reopening(ClosureCalendar $calendar, WeeklySchedule $schedule, \DateTimeImmutable $now, bool $fullDate = false, ?SpecialDayCalendar $specials = null): ?string
    {
        $specials ??= new SpecialDayCalendar();
        $day = $calendar->nextOpeningDay($schedule, $now, specials: $specials);
        if ($day === null) {
            return null;
        }
        $first = $specials->rangesFor($schedule, $day)[0];
        $days = CalendarDay::daysBetween($now, $day);
        $when = match (true) {
            $fullDate => self::longDate($day),
            $days === 1 => 'demain',
            $days < 7 => mb_strtolower(Weekday::fromDate($day)->label()),
            default => self::longDate($day),
        };

        return $when . ' à ' . self::hm($first->openMinute());
    }

    /** @param TimeRange[] $ranges « Midi 10:00 – 14:30 · soir 17:00 – 22:00. » */
    private static function slotsText(array $ranges): string
    {
        $parts = [];
        foreach (array_values($ranges) as $i => $r) {
            $name = count($ranges) === 2 ? ($i === 0 ? 'Midi ' : 'soir ') : '';
            $parts[] = $name . self::hm($r->openMinute()) . ' – ' . self::hm($r->closeMinute());
        }

        return ucfirst(implode(' · ', $parts)) . '.';
    }

    private static function nextClosureText(?ClosurePeriod $next): string
    {
        if ($next === null) {
            return 'Aucune fermeture exceptionnelle prévue.';
        }

        return $next->from()->format('Y-m-d') === $next->until()->format('Y-m-d')
            ? sprintf('Prochaine fermeture le %s.', self::shortDate($next->from()))
            : sprintf('Prochaine fermeture du %s au %s.', self::shortDate($next->from()), self::shortDate($next->until()));
    }

    /** @param string[] $ingredients les quatre premiers, en une phrase */
    private static function ingredients(array $ingredients): string
    {
        $list = array_slice($ingredients, 0, 4);
        if ($list === []) {
            return '';
        }
        $text = implode(', ', array_map(static fn (string $i, int $k) => $k === 0 ? $i : mb_strtolower(mb_substr($i, 0, 1)) . mb_substr($i, 1), $list, array_keys($list)));

        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1) . '.';
    }

    private static function percent(int $minute): float
    {
        $clamped = max(self::DAY_START, min(self::DAY_END, $minute));

        return round(($clamped - self::DAY_START) / (self::DAY_END - self::DAY_START) * 100, 2);
    }

    private static function hm(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60) % 24 + ($minute === 1440 ? 24 : 0), $minute % 60);
    }

    /** « samedi 28 novembre » */
    private static function longDate(\DateTimeImmutable $date): string
    {
        return mb_strtolower(Weekday::fromDate($date)->label()) . ' ' . $date->format('j') . ' ' . Month::fromDate($date)->label();
    }

    /** « 24 décembre » */
    private static function shortDate(\DateTimeImmutable $date): string
    {
        return $date->format('j') . ' ' . Month::fromDate($date)->label();
    }
}
