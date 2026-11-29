<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\PizzaRejected;
use App\Menu\Domain\PizzaStoreInterface;
use App\Shared\Domain\Clock;

/** Nouvel ordre des pizzas d'une section (glisser-déposer de l'écran). */
final readonly class ReorderPizzas
{
    public function __construct(
        private PizzaStoreInterface $pizzas,
        private Clock $clock,
    ) {}

    /**
     * @param list<int> $ids toutes les pizzas de la section, dans le nouvel ordre
     *
     * @throws PizzaRejected la carte a changé entre-temps
     */
    public function __invoke(int $sectionId, array $ids, EmailAddress $by): void
    {
        $current = [];
        foreach ($this->pizzas->pizzas() as $pizza) {
            if ($pizza->details->sectionId === $sectionId) {
                $current[] = $pizza->id;
            }
        }
        $given = array_values(array_map('intval', $ids));
        $sortedGiven = $given;
        sort($sortedGiven);
        sort($current);
        if ($current === [] || $sortedGiven !== $current) {
            throw new PizzaRejected('La carte a changé entre-temps : rechargez la page avant de réordonner.');
        }

        $this->pizzas->reorder($sectionId, $given, $this->clock->now(), $by->value);
    }
}
