<?php

namespace App\Opening\Domain;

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
    ) {
        $this->from = $from->setTime(0, 0);
        $this->until = $until->setTime(0, 0);
        if ($this->from > $this->until) {
            throw new SpecialDayRejected('La fin du jour spécial doit suivre son début.');
        }
        if ($ranges === []) {
            throw new SpecialDayRejected('Ajoutez au moins un créneau : un jour sans créneau est une fermeture.');
        }
        usort($ranges, static fn (TimeRange $a, TimeRange $b) => $a->openMinute() <=> $b->openMinute());
        $this->ranges = array_values($ranges);
    }

    public function withId(int $id): self
    {
        return new self($id, $this->from, $this->until, $this->ranges);
    }

    public function covers(\DateTimeImmutable $date): bool
    {
        $day = $date->format('Y-m-d');

        return $day >= $this->from->format('Y-m-d') && $day <= $this->until->format('Y-m-d');
    }

    public function endsBefore(\DateTimeImmutable $day): bool
    {
        return $this->until < $day->setTime(0, 0);
    }

    /** Chevauchement de dates, avec un autre jour spécial ou une fermeture. */
    public function overlapsPeriod(\DateTimeImmutable $from, \DateTimeImmutable $until): bool
    {
        return $this->from <= $until->setTime(0, 0) && $from->setTime(0, 0) <= $this->until;
    }

    /** « du 25 décembre », « du 24 au 26 décembre »… (comme les fermetures) */
    public function periodLabel(): string
    {
        return PeriodLabel::of($this->from, $this->until);
    }
}
