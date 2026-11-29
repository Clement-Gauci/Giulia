<?php
namespace App\Menu\Domain;

/** Port d'écriture des suppléments (la lecture publique passe par SupplementRepositoryInterface). */
interface SupplementStoreInterface
{
    /** @return list<SupplementLine> dans l'ordre d'affichage */
    public function lines(): array;

    /** @param list<SupplementLine> $lines remplace toute la liste, dans cet ordre */
    public function replace(array $lines, \DateTimeImmutable $at, string $by): void;
}
