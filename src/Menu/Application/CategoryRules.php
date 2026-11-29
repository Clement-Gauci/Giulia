<?php
namespace App\Menu\Application;

use App\Menu\Domain\CategoryRejected;
use App\Menu\Domain\CategoryStoreInterface;

/** Règles communes aux services des catégories. */
final class CategoryRules
{
    /** @throws CategoryRejected si la catégorie contient des pizzas */
    public static function assertEmpty(CategoryStoreInterface $store, int $id, string $label): void
    {
        $count = $store->pizzaCount($id);
        if ($count > 0) {
            throw new CategoryRejected(sprintf(
                '« %s » contient %d %s : déplacez-les d’abord dans une autre catégorie (ouvrez chaque pizza, champ « Catégorie »), puis supprimez-la.',
                $label, $count, $count > 1 ? 'pizzas' : 'pizza',
            ));
        }
    }

    public static function key(string $label): string
    {
        return mb_strtolower(trim($label));
    }
}
