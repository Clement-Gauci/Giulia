<?php
namespace App\Menu\Domain;

/** Port d'écriture des catégories de la carte (dashboard). */
interface CategoryStoreInterface
{
    /** @return list<MenuSection> dans l'ordre de la carte */
    public function all(): array;

    public function find(int $id): ?MenuSection;

    /** Pizzas de la catégorie, en ligne ou masquées. */
    public function pizzaCount(int $id): int;

    /** Crée en fin de carte ; renvoie l'id. */
    public function create(CategoryDetails $details, \DateTimeImmutable $at, string $by): int;

    public function update(int $id, CategoryDetails $details, \DateTimeImmutable $at, string $by): void;

    /** Supprime une catégorie VIDE (le service l'a vérifié). */
    public function delete(int $id): void;

    /** @param list<int> $ids toutes les catégories, dans le nouvel ordre */
    public function reorder(array $ids, \DateTimeImmutable $at, string $by): void;

    /**
     * Exécute $work d'un bloc : tout est enregistré, ou rien.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed;
}
