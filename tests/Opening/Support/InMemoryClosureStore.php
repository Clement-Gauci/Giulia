<?php
namespace App\Tests\Opening\Support;

use App\Opening\Domain\Closure;
use App\Opening\Domain\ClosureStoreInterface;

final class InMemoryClosureStore implements ClosureStoreInterface
{
    /** @var array<int, Closure> */
    private array $closures = [];
    private int $nextId = 1;
    /** @var array<int, array{at: \DateTimeImmutable, by: string}> */
    public array $traces = [];

    public function add(string $from, string $until, ?string $reason = null): int
    {
        return $this->save(new Closure(null, new \DateTimeImmutable($from), new \DateTimeImmutable($until), $reason), new \DateTimeImmutable('2026-01-01'), 'seed@example.test');
    }

    public function all(): array
    {
        return array_values($this->closures);
    }

    public function find(int $id): ?Closure
    {
        return $this->closures[$id] ?? null;
    }

    public function save(Closure $closure, \DateTimeImmutable $at, string $by): int
    {
        $id = $closure->id ?? $this->nextId++;
        $this->closures[$id] = $closure->withId($id);
        $this->traces[$id] = ['at' => $at, 'by' => $by];

        return $id;
    }

    public function delete(int $id): bool
    {
        if (!isset($this->closures[$id])) {
            return false;
        }
        unset($this->closures[$id]);

        return true;
    }
}
