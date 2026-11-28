<?php
namespace App\Opening\Domain;


final readonly class ClosurePeriod
{
    public function __construct(
        private \DateTimeImmutable $from,
        private \DateTimeImmutable $until,
    ) {
        if ($this->from->format('Y-m-d') > $this->until->format('Y-m-d')) {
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
        $day = $date->format('Y-m-d');
        return $day >= $this->from->format('Y-m-d') && $day <= $this->until->format('Y-m-d');
    }
}
