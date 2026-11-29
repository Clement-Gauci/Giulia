<?php
namespace App\Menu\Domain;

/** Une pizza telle que l'écran la liste et la pré-remplit, active ou non. */
final readonly class PizzaRecord
{
    public function __construct(
        public int $id,
        public string $slug,
        public PizzaDetails $details,
        public bool $active,
        public ?string $photo,
        public int $position,
        /** Dernière modification depuis le dashboard (null : jamais modifiée depuis la reprise). */
        public ?\DateTimeImmutable $updatedAt = null,
    ) {}
}
