<?php

namespace App\Opening\Domain;

use App\Shared\Domain\CalendarDay;

/**
 * Jour spécial : du `from` au `until` INCLUS, des horaires exceptionnels qui
 * REMPLACENT les horaires habituels de ces jours (un jour férié ouvert le
 * soir seulement…). Les jours fermés restent des fermetures (Closure).
 */
final readonly class SpecialDay
{
    /** Plafond du budget « illimité sans blocage » : jours spéciaux à venir. */
    public const MAX_UPCOMING = 50;

    public \DateTimeImmutable $from;
    public \DateTimeImmutable $until;
    /** @var list<TimeRange> triés, sans chevauchement (ScheduleRules) */
    public array $ranges;
    /** Motif interne (« Lundi de Pâques »), facultatif, jamais affiché sur le site. */
    public ?string $reason;

    /**
     * @param list<TimeRange> $ranges
     *
     * @throws SpecialDayRejected
     */
    public function __construct(
        public ?int $id,
        \DateTimeImmutable $from,
        \DateTimeImmutable $until,
        array $ranges,
        ?string $reason = null,
    ) {
        $this->from = CalendarDay::of($from);
        $this->until = CalendarDay::of($until);
        if (CalendarDay::key($this->from) > CalendarDay::key($this->until)) {
            throw new SpecialDayRejected('La fin du jour spécial doit suivre son début.');
        }
        if ($ranges === []) {
            throw new SpecialDayRejected('Ajoutez au moins un créneau : un jour sans créneau est une fermeture.');
        }
        $reason = $reason === null ? '' : trim($reason);
        if (mb_strlen($reason) > Closure::REASON_MAX_LENGTH) {
            throw new SpecialDayRejected(sprintf('Le motif ne peut pas dépasser %d caractères.', Closure::REASON_MAX_LENGTH));
        }
        $this->reason = $reason === '' ? null : $reason;
        usort($ranges, static fn (TimeRange $a, TimeRange $b) => $a->openMinute() <=> $b->openMinute());
        $this->ranges = array_values($ranges);
    }

    public function withId(int $id): self
    {
        return new self($id, $this->from, $this->until, $this->ranges, $this->reason);
    }

    public function covers(\DateTimeImmutable $date): bool
    {
        $day = CalendarDay::key($date);

        return $day >= CalendarDay::key($this->from) && $day <= CalendarDay::key($this->until);
    }

    public function endsBefore(\DateTimeImmutable $day): bool
    {
        return CalendarDay::key($this->until) < CalendarDay::key($day);
    }

    /** Chevauchement de dates, avec un autre jour spécial ou une fermeture. */
    public function overlapsPeriod(\DateTimeImmutable $from, \DateTimeImmutable $until): bool
    {
        return CalendarDay::key($this->from) <= CalendarDay::key($until) && CalendarDay::key($from) <= CalendarDay::key($this->until);
    }

    /** « du 25 décembre », « du 24 au 26 décembre »… (comme les fermetures) */
    public function periodLabel(): string
    {
        return PeriodLabel::of($this->from, $this->until);
    }
}
