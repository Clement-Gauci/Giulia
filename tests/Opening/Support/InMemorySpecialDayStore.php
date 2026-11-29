<?php

namespace App\Tests\Opening\Support;

use App\Opening\Domain\SpecialDay;
use App\Opening\Domain\SpecialDayStoreInterface;
use App\Opening\Domain\TimeRange;

final class InMemorySpecialDayStore implements SpecialDayStoreInterface
{
    /** @var array<int, SpecialDay> */
    private array $days = [];
    private int $nextId = 1;
    /** @var array<int, array{at: \DateTimeImmutable, by: string}> */
    public array $traces = [];

    public function add(string $from, string $until): int
    {
        return $this->save(new SpecialDay(null, new \DateTimeImmutable($from), new \DateTimeImmutable($until), [TimeRange::fromMinutes(1080, 1320)]), new \DateTimeImmutable('2026-01-01'), 'seed@example.test');
    }

    public function all(): array
    {
        $days = array_values($this->days);
        usort($days, static fn (SpecialDay $a, SpecialDay $b) => $a->from <=> $b->from);

        return $days;
    }

    public function find(int $id): ?SpecialDay
    {
        return $this->days[$id] ?? null;
    }

    public function save(SpecialDay $day, \DateTimeImmutable $at, string $by): int
    {
        $id = $day->id ?? $this->nextId++;
        $this->days[$id] = $day->withId($id);
        $this->traces[$id] = ['at' => $at, 'by' => $by];

        return $id;
    }

    public function delete(int $id): bool
    {
        if (!isset($this->days[$id])) {
            return false;
        }
        unset($this->days[$id]);

        return true;
    }
}
