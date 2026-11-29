<?php
namespace App\Tests\Menu\Support;

use App\Menu\Domain\MenuSection;
use App\Menu\Domain\PizzaDetails;
use App\Menu\Domain\PizzaRecord;
use App\Menu\Domain\PizzaStoreInterface;

final class InMemoryPizzaStore implements PizzaStoreInterface
{
    /** @var array<int, PizzaRecord> */
    private array $pizzas = [];
    private int $nextId = 1;
    /** @var list<string> */
    public array $log = [];

    /** @param list<MenuSection> $sections */
    public function __construct(private array $sections = [new MenuSection(1, 'Base sauce tomate', 'Tomate'), new MenuSection(2, 'Base crème', 'Crème')]) {}

    public function add(string $name, int $section = 1, bool $signature = false, ?string $photo = null): int
    {
        $id = $this->create(strtolower($name), new PizzaDetails($section, $name, 1000, ['Mozzarella'], signature: $signature), new \DateTimeImmutable(), 'seed');
        if ($photo !== null) {
            $this->setPhoto($id, $photo, new \DateTimeImmutable(), 'seed');
        }

        return $id;
    }

    public function sections(): array { return $this->sections; }

    public function pizzas(): array
    {
        $all = array_values($this->pizzas);
        usort($all, static fn (PizzaRecord $a, PizzaRecord $b) => [$a->details->sectionId, $a->position] <=> [$b->details->sectionId, $b->position]);

        return $all;
    }

    public function find(int $id): ?PizzaRecord { return $this->pizzas[$id] ?? null; }

    public function slugExists(string $slug): bool
    {
        foreach ($this->pizzas as $p) {
            if ($p->slug === $slug) {
                return true;
            }
        }

        return false;
    }

    public function create(string $slug, PizzaDetails $details, \DateTimeImmutable $at, string $by): int
    {
        $id = $this->nextId++;
        $position = count(array_filter($this->pizzas, static fn ($p) => $p->details->sectionId === $details->sectionId));
        $this->pizzas[$id] = new PizzaRecord($id, $slug, $details, true, null, $position);
        $this->log[] = "create $id by $by";

        return $id;
    }

    public function update(int $id, PizzaDetails $details, \DateTimeImmutable $at, string $by): void
    {
        $p = $this->pizzas[$id];
        $this->pizzas[$id] = new PizzaRecord($id, $p->slug, $details, $p->active, $p->photo, $p->position);
        $this->log[] = "update $id by $by";
    }

    public function clearSignatureExcept(int $id, \DateTimeImmutable $at, string $by): void
    {
        foreach ($this->pizzas as $otherId => $p) {
            if ($otherId !== $id && $p->details->signature) {
                $d = $p->details;
                $this->pizzas[$otherId] = new PizzaRecord($otherId, $p->slug, new PizzaDetails($d->sectionId, $d->name, $d->priceCents, $d->ingredients, $d->tags, $d->allergens, false, $d->diameterCm), $p->active, $p->photo, $p->position);
            }
        }
    }

    public function setActive(int $id, bool $active, \DateTimeImmutable $at, string $by): void
    {
        $p = $this->pizzas[$id];
        $this->pizzas[$id] = new PizzaRecord($id, $p->slug, $p->details, $active, $p->photo, $p->position);
    }

    public function setPhoto(int $id, ?string $photo, \DateTimeImmutable $at, string $by): void
    {
        $p = $this->pizzas[$id];
        $this->pizzas[$id] = new PizzaRecord($id, $p->slug, $p->details, $p->active, $photo, $p->position);
    }

    public function reorder(int $sectionId, array $ids, \DateTimeImmutable $at, string $by): void
    {
        foreach (array_values($ids) as $position => $id) {
            $p = $this->pizzas[$id];
            $this->pizzas[$id] = new PizzaRecord($id, $p->slug, $p->details, $p->active, $p->photo, $position);
        }
    }

    /** @var list<string> */
    private array $retired = [];

    public function delete(int $id): void
    {
        $this->retired[] = $this->pizzas[$id]->slug;
        unset($this->pizzas[$id]);
    }

    public function isRetiredSlug(string $slug): bool
    {
        foreach ($this->pizzas as $p) {
            if ($p->slug === $slug) {
                return !$p->active;
            }
        }

        return in_array($slug, $this->retired, true);
    }
}
