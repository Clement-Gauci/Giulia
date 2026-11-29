<?php
namespace App\Menu\Domain;

/** Port d'écriture de la carte (la lecture publique passe par MenuRepositoryInterface). */
interface PizzaStoreInterface
{
    /** @return list<MenuSection> dans l'ordre de la carte */
    public function sections(): array;

    /** @return list<PizzaRecord> toutes, actives ou non, dans l'ordre de la carte */
    public function pizzas(): array;

    public function find(int $id): ?PizzaRecord;

    public function slugExists(string $slug): bool;

    /** Crée la pizza (active, en fin de sa section) ; renvoie son id. */
    public function create(string $slug, PizzaDetails $details, \DateTimeImmutable $at, string $by): int;

    /** Met à jour ; un changement de section la place en fin de la nouvelle. */
    public function update(int $id, PizzaDetails $details, \DateTimeImmutable $at, string $by): void;

    /** Retire la signature à toutes les autres pizzas. */
    public function clearSignatureExcept(int $id, \DateTimeImmutable $at, string $by): void;

    public function setActive(int $id, bool $active, \DateTimeImmutable $at, string $by): void;

    public function setPhoto(int $id, ?string $photo, \DateTimeImmutable $at, string $by): void;

    /** @param list<int> $ids les pizzas de la section, dans le nouvel ordre */
    public function reorder(int $sectionId, array $ids, \DateTimeImmutable $at, string $by): void;

    /** Supprime la pizza ; son slug est gardé pour rediriger son ancienne adresse vers la carte. */
    public function delete(int $id): void;

    /** Slug d'une pizza masquée ou supprimée (son ancienne fiche redirige vers la carte). */
    public function isRetiredSlug(string $slug): bool;
}
