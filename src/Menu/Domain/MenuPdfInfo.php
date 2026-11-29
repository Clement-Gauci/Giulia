<?php
namespace App\Menu\Domain;

/** La carte PDF en ligne, pour l'écran. */
final readonly class MenuPdfInfo
{
    public function __construct(
        public bool $exists,
        public int $bytes,
        public ?\DateTimeImmutable $updatedAt,
        public ?string $updatedBy,
    ) {}
}
