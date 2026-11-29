<?php
namespace App\Menu\Application;

/** Une ligne saisie : une catégorie de prix et ses éléments (prix en centimes). */
final readonly class SupplementInput
{
    public function __construct(
        public string $name,
        public int $priceCents,
        /** @var list<string> */
        public array $items = [],
    ) {}
}
