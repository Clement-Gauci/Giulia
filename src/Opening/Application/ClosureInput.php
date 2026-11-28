<?php
namespace App\Opening\Application;

/** Saisie d'une fermeture (création si `id` est null, sinon modification). */
final readonly class ClosureInput
{
    public function __construct(
        public ?int $id,
        public \DateTimeImmutable $from,
        public \DateTimeImmutable $until,
        public ?string $reason = null,
    ) {}
}
