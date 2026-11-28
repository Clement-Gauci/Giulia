<?php
namespace App\Opening\Domain;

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
        $this->from = $from->setTime(0, 0);
        $this->until = $until->setTime(0, 0);
        if ($this->from > $this->until) {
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
        return $this->until < $day->setTime(0, 0);
    }

    public function overlaps(self $other): bool
    {
        return $this->from <= $other->until && $other->from <= $this->until;
    }

    /** Accolée : l'une commence le lendemain de la fin de l'autre. */
    public function touches(self $other): bool
    {
        return $this->until->modify('+1 day') == $other->from || $other->until->modify('+1 day') == $this->from;
    }

    /** « du 24 au 26 décembre », « du 28 décembre 2026 au 3 janvier 2027 », « du 24 décembre ». */
    public function periodLabel(): string
    {
        $day = static fn (\DateTimeImmutable $d, bool $year) => $d->format('j') . ' ' . Month::fromDate($d)->label() . ($year ? ' ' . $d->format('Y') : '');

        if ($this->from == $this->until) {
            return 'du ' . $day($this->from, false);
        }
        $sameYear = $this->from->format('Y') === $this->until->format('Y');
        if ($sameYear && $this->from->format('n') === $this->until->format('n')) {
            return sprintf('du %s au %s', $this->from->format('j'), $day($this->until, false));
        }

        return sprintf('du %s au %s', $day($this->from, !$sameYear), $day($this->until, !$sameYear));
    }
}
