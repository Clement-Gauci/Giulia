<?php

namespace App\Opening\Domain;

/** Port d'écriture des jours spéciaux (dashboard). */
interface SpecialDayStoreInterface
{
    /** @return list<SpecialDay> par date de début */
    public function all(): array;

    public function find(int $id): ?SpecialDay;

    /** Crée (id null) ou met à jour ; renvoie l'id. */
    public function save(SpecialDay $day, \DateTimeImmutable $at, string $by): int;

    /** Renvoie false s'il n'existait pas. */
    public function delete(int $id): bool;
}
