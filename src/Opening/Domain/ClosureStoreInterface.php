<?php
namespace App\Opening\Domain;

/** Port d'écriture des fermetures (la lecture publique passe par ClosureRepositoryInterface). */
interface ClosureStoreInterface
{
    /** @return list<Closure> */
    public function all(): array;

    public function find(int $id): ?Closure;

    /** Crée (id null) ou met à jour la fermeture ; renvoie son id. */
    public function save(Closure $closure, \DateTimeImmutable $at, string $by): int;

    /** Renvoie false si elle n'existait pas. */
    public function delete(int $id): bool;
}
