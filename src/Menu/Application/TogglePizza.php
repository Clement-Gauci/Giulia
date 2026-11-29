<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\PizzaNotFound;
use App\Menu\Domain\PizzaStoreInterface;
use App\Shared\Domain\Clock;

/** Affiche ou retire une pizza de la carte publique, sans la supprimer. */
final readonly class TogglePizza
{
    public function __construct(
        private PizzaStoreInterface $pizzas,
        private Clock $clock,
    ) {}

    /** @throws PizzaNotFound */
    public function __invoke(int $id, bool $active, EmailAddress $by): void
    {
        if ($this->pizzas->find($id) === null) {
            throw new PizzaNotFound();
        }
        $this->pizzas->setActive($id, $active, $this->clock->now(), $by->value);
    }
}
