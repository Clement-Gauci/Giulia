<?php
namespace App\Menu\Application;

/** Saisie de la pizza du moment (prix en centimes, étiquettes : valeurs de Tag). */
final readonly class MonthlySpecialInput
{
    /**
     * @param list<string> $ingredients
     * @param list<string> $tags
     */
    public function __construct(
        public bool $active,
        public string $name,
        public int $priceCents,
        public ?string $period = null,
        public ?string $pitch = null,
        public array $ingredients = [],
        public array $tags = [],
    ) {}
}
