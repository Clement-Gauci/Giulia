<?php

namespace App\Recette;

use App\Menu\Domain\MenuSection;
use App\Menu\Domain\PizzaDetails;
use App\Menu\Domain\PizzaRecord;
use App\Menu\Domain\PizzaStoreInterface;

/** Carte de démonstration en mémoire : lecture seulement. */
final class RecettePizzaStore implements PizzaStoreInterface
{
    /**
     * @param list<MenuSection> $sections
     * @param list<PizzaRecord> $records
     */
    public function __construct(private array $sections, private array $records) {}

    public function sections(): array { return $this->sections; }

    public function pizzas(): array { return $this->records; }

    public function find(int $id): ?PizzaRecord
    {
        foreach ($this->records as $r) {
            if ($r->id === $id) {
                return $r;
            }
        }

        return null;
    }

    public function slugExists(string $slug): bool { return false; }

    public function isRetiredSlug(string $slug): bool { return false; }

    public function create(string $slug, PizzaDetails $details, \DateTimeImmutable $at, string $by): int { throw new \LogicException('Recette : lecture seule.'); }

    public function update(int $id, PizzaDetails $details, \DateTimeImmutable $at, string $by): void { throw new \LogicException('Recette : lecture seule.'); }

    public function clearSignatureExcept(int $id, \DateTimeImmutable $at, string $by): void { throw new \LogicException('Recette : lecture seule.'); }

    public function setActive(int $id, bool $active, \DateTimeImmutable $at, string $by): void { throw new \LogicException('Recette : lecture seule.'); }

    public function setPhoto(int $id, ?string $photo, \DateTimeImmutable $at, string $by): void { throw new \LogicException('Recette : lecture seule.'); }

    public function reorder(int $sectionId, array $ids, \DateTimeImmutable $at, string $by): void { throw new \LogicException('Recette : lecture seule.'); }

    public function delete(int $id): void { throw new \LogicException('Recette : lecture seule.'); }
}
