<?php

namespace App\Opening\Application;

/** Saisie d'un jour spécial : une date ou une période (incluse) et ses créneaux « HH:MM ». */
final readonly class SpecialDayInput
{
    /** @param list<array{string, string}> $slots */
    public function __construct(
        public ?int $id,
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
        public array $slots,
        public ?string $reason = null,
    ) {}
}
