<?php
namespace App\Opening\Domain;

use App\Shared\Domain\CalendarDay;


final readonly class ClosurePeriod
{
    public function __construct(
        private \DateTimeImmutable $from,
        private \DateTimeImmutable $until,
    ) {
        if (CalendarDay::key($this->from) > CalendarDay::key($this->until)) {
            throw new \InvalidArgumentException('Période de fermeture invalide : la fin précède le début.');
        }
    }

    public function from(): \DateTimeImmutable
    {
        return $this->from;
    }

    /** Dernier jour fermé (inclus). */
    public function until(): \DateTimeImmutable
    {
        return $this->until;
    }

    public function covers(\DateTimeImmutable $date): bool
    {
        $day = CalendarDay::key($date);
        return $day >= CalendarDay::key($this->from) && $day <= CalendarDay::key($this->until);
    }
}
