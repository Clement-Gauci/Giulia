<?php
namespace App\Tests\Menu\Support;

use App\Menu\Domain\CategoryDetails;
use App\Menu\Domain\CategoryStoreInterface;
use App\Menu\Domain\MenuSection;

final class InMemoryCategoryStore implements CategoryStoreInterface
{
    /** @var array<int, MenuSection> dans l'ordre */
    private array $categories = [];
    /** @var array<int, int> */
    public array $pizzas = [];
    private int $next = 1;
    public bool $failInTransaction = false;

    public function add(string $label, string $kicker = '', int $pizzas = 0): int
    {
        $id = $this->create(new CategoryDetails($label, $kicker), new \DateTimeImmutable(), 'seed');
        $this->pizzas[$id] = $pizzas;

        return $id;
    }

    public function all(): array { return array_values($this->categories); }

    public function find(int $id): ?MenuSection { return $this->categories[$id] ?? null; }

    public function pizzaCount(int $id): int { return $this->pizzas[$id] ?? 0; }

    public function create(CategoryDetails $details, \DateTimeImmutable $at, string $by): int
    {
        $id = $this->next++;
        $this->categories[$id] = new MenuSection($id, $details->kicker, $details->label);

        return $id;
    }

    public function update(int $id, CategoryDetails $details, \DateTimeImmutable $at, string $by): void
    {
        $this->categories[$id] = new MenuSection($id, $details->kicker, $details->label);
    }

    public function delete(int $id): void { unset($this->categories[$id]); }

    public function reorder(array $ids, \DateTimeImmutable $at, string $by): void
    {
        $ordered = [];
        foreach ($ids as $id) {
            $ordered[$id] = $this->categories[$id];
        }
        $this->categories = $ordered;
    }

    public function transactional(callable $work): mixed
    {
        $backup = [$this->categories, $this->next];
        try {
            $result = $work();
            if ($this->failInTransaction) {
                throw new \RuntimeException('Écriture impossible.');
            }

            return $result;
        } catch (\Throwable $e) {
            [$this->categories, $this->next] = $backup;
            throw $e;
        }
    }
}
