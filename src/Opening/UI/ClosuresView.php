<?php

namespace App\Opening\UI;

use App\Opening\Domain\SpecialDay;
use App\Shared\Domain\CalendarDay;
use App\Opening\Domain\SpecialDayCalendar;
use App\Opening\Domain\SpecialDayRepositoryInterface;
use App\Opening\Domain\SpecialDayStoreInterface;
use App\Opening\Domain\Closure;
use App\Opening\Domain\ClosureRepositoryInterface;
use App\Opening\Domain\ClosureStoreInterface;
use App\Opening\Domain\ScheduleRepositoryInterface;
use App\Opening\Domain\TimeRange;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Month;
use App\Shared\Domain\Weekday;

/**
 * Mise en forme de l'écran Fermetures (CNT-04) : lignes « À venir » (la
 * fermeture en cours en tête) et « Passées », alerte de la fermeture en cours,
 * aperçu « En congés · réouverture le … ».
 */
final readonly class ClosuresView
{
    private const MONTHS_SHORT = [1 => 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    private const DAYS_SHORT = [1 => 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.', 'dim.'];

    public function __construct(
        private ClosureStoreInterface $closures,
        private ClosureRepositoryInterface $calendar,
        private ScheduleRepositoryInterface $schedules,
        private Clock $clock,
        private ?SpecialDayRepositoryInterface $specialDays = null,
        private ?SpecialDayStoreInterface $specialStore = null,
    ) {}

    /**
     * @return array{upcoming: list<array<string, mixed>>, past: list<array<string, mixed>>, ongoing: ?array{until: string, reopening: ?string}}
     */
    public function lists(): array
    {
        $today = CalendarDay::of($this->clock->now());
        $upcoming = [];
        $past = [];
        $current = null;
        // Fermetures et jours spéciaux (CNT-04 v2) : une seule liste, par date.
        $all = [...$this->closures->all(), ...($this->specialStore?->all() ?? [])];
        usort($all, static fn (Closure|SpecialDay $a, Closure|SpecialDay $b) => $a->from <=> $b->from);

        foreach ($all as $closure) {
            $row = $closure instanceof SpecialDay ? $this->specialRow($closure, $today) : $this->row($closure, $today);
            if ($closure instanceof SpecialDay) {
                $row['past'] ? $past[] = $row : $upcoming[] = $row;
                continue;
            }
            if ($row['past']) {
                $past[] = $row;
            } else {
                $upcoming[] = $row;
            }
            if ($row['ongoing']) {
                $current = ['until' => self::longDate($closure->until), 'reopening' => $this->reopening($closure->until, withTime: true)];
            }
        }

        return ['upcoming' => $upcoming, 'past' => array_reverse($past), 'ongoing' => $current];
    }

    /** « En congés · réouverture le dimanche 27 décembre » pour l'aperçu du formulaire. */
    public function preview(\DateTimeImmutable $until): string
    {
        $reopening = $this->reopening(CalendarDay::of($until));

        return $reopening === null ? 'En congés' : 'En congés · réouverture le ' . $reopening;
    }

    /** @return array<string, mixed> */
    private function row(Closure $closure, \DateTimeImmutable $today): array
    {
        $past = $closure->endsBefore($today);
        $ongoing = !$past && $closure->from <= $today;
        $days = CalendarDay::daysBetween($closure->from, $closure->until) + 1;
        $reopening = $past ? null : $this->reopening($closure->until);
        $desc = array_filter([
            $ongoing ? 'En cours' : sprintf('%d %s', $days, $days > 1 ? 'jours' : 'jour'),
            $reopening === null ? null : 'réouverture le ' . $reopening,
            $closure->reason,
        ]);

        return [
            'id' => $closure->id,
            'kind' => 'closed',
            'day' => self::dayNumber($closure->from),
            'month' => self::MONTHS_SHORT[(int) $closure->from->format('n')],
            'title' => $this->title($closure->from, $closure->until, $today),
            'desc' => implode(' · ', $desc),
            'period' => $closure->periodLabel(),
            'past' => $past,
            'ongoing' => $ongoing,
        ];
    }

    /** Ligne d'un jour spécial : « 10:00 – 14:30 · 18:00 – 22:00 · motif ». */
    private function specialRow(SpecialDay $day, \DateTimeImmutable $today): array
    {
        $past = $day->endsBefore($today);
        $ongoing = !$past && $day->from <= $today;
        $slots = array_map(static fn (TimeRange $r) => sprintf('%s – %s', self::hm($r->openMinute()), self::hm($r->closeMinute())), $day->ranges);
        $reason = property_exists($day, 'reason') ? $day->reason : null;

        return [
            'id' => $day->id,
            'kind' => 'special',
            'day' => self::dayNumber($day->from),
            'month' => self::MONTHS_SHORT[(int) $day->from->format('n')],
            'title' => $this->title($day->from, $day->until, $today),
            'desc' => implode(' · ', array_filter([$ongoing ? 'En cours' : null, ...$slots, $reason])),
            'period' => $day->periodLabel(),
            'past' => $past,
            'ongoing' => $ongoing,
        ];
    }

    /**
     * Aperçu d'un jour spécial, au format du site : « Horaires exceptionnels ·
     * jeu. 24 déc. : 12h – 14h · 18h – 22h ».
     *
     * @param list<TimeRange> $ranges
     */
    public function specialPreview(\DateTimeImmutable $from, \DateTimeImmutable $until, array $ranges): string
    {
        $short = static fn (\DateTimeImmutable $d) => self::DAYS_SHORT[(int) $d->format('N')] . ' ' . self::dayNumber($d) . ' ' . self::MONTHS_SHORT[(int) $d->format('n')];
        $when = $from->format('Y-m-d') === $until->format('Y-m-d') ? $short($from) : sprintf('du %s au %s', $short($from), $short($until));
        $hours = implode(' · ', array_map(static fn (TimeRange $r) => $r->openLabel() . ' – ' . $r->closeLabel(), $ranges));

        return sprintf('Horaires exceptionnels · %s : %s', $when, $hours);
    }

    private static function hm(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute % 1440, 60), $minute % 60);
    }

    /** Titre d'une fermeture, comme dans la liste (« Du jeu. 24 au sam. 26 décembre »). */
    public function label(Closure|SpecialDay $closure): string
    {
        return $this->title($closure->from, $closure->until, CalendarDay::of($this->clock->now()));
    }

    /** « Du jeu. 24 au sam. 26 décembre », « Ven. 1er janvier 2027 ». */
    private function title(\DateTimeImmutable $from, \DateTimeImmutable $until, \DateTimeImmutable $today): string
    {
        $c = (object) ['from' => $from, 'until' => $until];
        $year = $c->until->format('Y') !== $today->format('Y') || $c->from->format('Y') !== $today->format('Y');
        $short = static fn (\DateTimeImmutable $d) => self::DAYS_SHORT[(int) $d->format('N')] . ' ' . self::dayNumber($d);
        $month = static fn (\DateTimeImmutable $d) => Month::fromDate($d)->label() . ($year ? ' ' . $d->format('Y') : '');

        if ($c->from == $c->until) {
            return ucfirst($short($c->from) . ' ' . $month($c->from));
        }
        if ($c->from->format('Y-m') === $c->until->format('Y-m')) {
            return sprintf('Du %s au %s %s', $short($c->from), $short($c->until), $month($c->until));
        }

        return sprintf('Du %s %s au %s %s', $short($c->from), $month($c->from), $short($c->until), $month($c->until));
    }

    /** Premier jour réellement ouvert après `$lastClosedDay` : « dimanche 27 décembre » (+ « à 18:00 »). */
    private function reopening(\DateTimeImmutable $lastClosedDay, bool $withTime = false): ?string
    {
        $schedule = $this->schedules->schedule();
        $specials = $this->specialDays?->specialDays() ?? new SpecialDayCalendar();
        $day = $this->calendar->closures()->nextOpeningDay($schedule, $lastClosedDay, specials: $specials);
        if ($day === null) {
            return null;
        }
        $label = self::longDate($day);
        if ($withTime) {
            /** @var TimeRange $first */
            $first = $specials->rangesFor($schedule, $day)[0];
            $label .= sprintf(' à %02d:%02d', intdiv($first->openMinute(), 60), $first->openMinute() % 60);
        }

        return $label;
    }

    /** « mardi 1er décembre » */
    private static function longDate(\DateTimeImmutable $d): string
    {
        return mb_strtolower(Weekday::fromDate($d)->label()) . ' ' . self::dayNumber($d) . ' ' . Month::fromDate($d)->label();
    }

    private static function dayNumber(\DateTimeImmutable $d): string
    {
        return $d->format('j') === '1' ? '1er' : $d->format('j');
    }
}
