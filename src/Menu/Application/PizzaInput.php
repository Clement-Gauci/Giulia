<?php
namespace App\Menu\Application;

/**
 * Saisie d'une pizza (création si `id` est null). Prix en centimes ;
 * étiquettes : valeurs de Tag ; allergènes : valeurs de Allergen ;
 * diamètre null : diamètre standard de la carte (33 cm).
 */
final readonly class PizzaInput
{
    /**
     * @param list<string> $ingredients
     * @param list<string> $tags
     * @param list<string> $allergens
     */
    public function __construct(
        public ?int $id,
        public int $sectionId,
        public string $name,
        public int $priceCents,
        public array $ingredients,
        public array $tags = [],
        public array $allergens = [],
        public bool $signature = false,
        public ?int $diameterCm = null,
    ) {}
}
