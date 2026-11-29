<?php
namespace App\Menu\Application;

/** Une ligne saisie (prix en centimes). */
final readonly class SupplementInput
{
    public function __construct(
        public string $name,
        public int $priceCents,
        public ?string $detail = null,
    ) {}
}
