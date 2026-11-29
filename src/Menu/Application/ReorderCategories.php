<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\CategoryRejected;
use App\Menu\Domain\CategoryStoreInterface;
use App\Shared\Domain\Clock;

/** Nouvel ordre des catégories sur « Nos pizzas » (toutes, sans en oublier). */
final readonly class ReorderCategories
{
    public function __construct(
        private CategoryStoreInterface $categories,
        private Clock $clock,
    ) {}

    /**
     * @param list<int> $ids toutes les catégories, dans le nouvel ordre
     *
     * @throws CategoryRejected la carte a changé entre-temps
     */
    public function __invoke(array $ids, EmailAddress $by): void
    {
        $given = array_values(array_map('intval', $ids));
        $current = array_map(static fn ($c) => $c->id, $this->categories->all());
        $a = $given;
        $b = $current;
        sort($a);
        sort($b);
        if ($a !== $b) {
            throw new CategoryRejected('La carte a changé entre-temps : rechargez la page avant de réordonner.');
        }
        $this->categories->reorder($given, $this->clock->now(), $by->value);
    }
}
