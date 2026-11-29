<?php

namespace App\Menu\Domain;

use App\Shared\Domain\Money;

/** Supplément commun à toutes les pizzas, à préciser à la commande. */
final readonly class Supplement
{
    public function __construct(
        private string $name,
        private Money $price,
        /** @var list<string> */
        private array $items = [],
    ) {}

    public function name(): string { return $this->name; }
    public function price(): Money { return $this->price; }
    /** @return list<string> */
    public function items(): array { return $this->items; }
}
