<?php

namespace App\Menu\Infrastructure\Doctrine;

use App\Menu\Domain\Supplement;
use App\Menu\Domain\SupplementLine;
use App\Menu\Domain\SupplementRepositoryInterface;
use App\Menu\Domain\SupplementStoreInterface;
use App\Shared\Domain\Money;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineSupplementRepository implements SupplementRepositoryInterface, SupplementStoreInterface
{
    public function __construct(private EntityManagerInterface $em) {}

    public function all(): array
    {
        $rows = $this->em->getRepository(SupplementEntity::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']);

        return array_map(
            static fn (SupplementEntity $e) => new Supplement($e->name, Money::fromCents($e->priceCents), array_values($e->items)),
            $rows,
        );
    }

    public function lines(): array
    {
        return array_map(
            static fn (SupplementEntity $e) => new SupplementLine($e->name, $e->priceCents, array_values($e->items)),
            $this->em->getRepository(SupplementEntity::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']),
        );
    }

    public function replace(array $lines, \DateTimeImmutable $at, string $by): void
    {
        $this->em->wrapInTransaction(function () use ($lines, $at, $by): void {
            $this->em->createQueryBuilder()->delete(SupplementEntity::class, 's')->getQuery()->execute();
            foreach (array_values($lines) as $position => $line) {
                $this->em->persist(new SupplementEntity($line->name, $line->priceCents, $position, $line->items, self::legacyDetail($line->items), $at, $by));
            }
        });
    }

    /** @param list<string> $items */
    private static function legacyDetail(array $items): ?string
    {
        return $items === [] ? null : implode(' · ', $items);
    }
}
