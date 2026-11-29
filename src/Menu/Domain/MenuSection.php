<?php
namespace App\Menu\Domain;

/** Section de la carte telle que l'écran la liste (« Base sauce tomate »…). */
final readonly class MenuSection
{
    public function __construct(
        public int $id,
        public string $kicker,
        public string $label,
    ) {}
}
