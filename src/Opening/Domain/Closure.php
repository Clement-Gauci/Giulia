<?php
namespace App\Opening\Domain;

use App\Shared\Domain\CalendarDay;

use App\Shared\Domain\Month;

/**
 * Fermeture exceptionnelle telle qu'on l'édite : du `from` au `until` INCLUS,
 * jours entiers, avec un motif interne facultatif (jamais affiché).
 */
final readonly class Closure
{
    public const REASON_MAX_LENGTH = 120;
    /** Plafond du budget « illimité sans blocage » : fermetures à venir. */
    public const MAX_UPCOMING = 50;

    public \DateTimeImmutable $from;
    public \DateTimeImmutable $until;
    public ?string $reason;

    /**
     * @throws InvalidClosurePeriod
     * @throws InvalidClosureReason
     */
    public function __construct(
        public ?int $id,
        \DateTimeImmutable $from,
        \DateTimeImmutable $until,
        ?string $reason = null,
    ) {
        // Jours du calendrier de Paris, jamais des instants (CalendarDay).
        $this->from = CalendarDay::of($from);
        $this->until = CalendarDay::of($until);
        if (CalendarDay::key($this->from) > CalendarDay::key($this->until)) {
            throw new InvalidClosurePeriod();
        }

        $reason = $reason === null ? '' : trim($reason);
        if (mb_strlen($reason) > self::REASON_MAX_LENGTH) {
            throw new InvalidClosureReason();
        }
        $this->reason = $reason === '' ? null : $reason;
    }

    public function withId(int $id): self
    {
        return new self($id, $this->from, $this->until, $this->reason);
    }

    public function endsBefore(\DateTimeImmutable $day): bool
    {
        return CalendarDay::key($this->until) < CalendarDay::key($day);
    }

    public function overlaps(self $other): bool
    {
        return CalendarDay::key($this->from) <= CalendarDay::key($other->until) && CalendarDay::key($other->from) <= CalendarDay::key($this->until);
    }

    /** Accolée : l'une commence le lendemain de la fin de l'autre. */
    public function touches(self $other): bool
    {
        return CalendarDay::key($this->until->modify('+1 day')) === CalendarDay::key($other->from)
            || CalendarDay::key($other->until->modify('+1 day')) === CalendarDay::key($this->from);
    }

    /** « du 24 au 26 décembre », « du 28 décembre 2026 au 3 janvier 2027 », « du 24 décembre ». */
    public function periodLabel(): string
    {
        return PeriodLabel::of($this->from, $this->until);
    }
}
