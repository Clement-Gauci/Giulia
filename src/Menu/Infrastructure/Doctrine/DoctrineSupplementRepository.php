<?php

namespace App\Menu\Infrastructure\Doctrine;

use App\Menu\Domain\Supplement;
use App\Menu\Domain\SupplementRepositoryInterface;
use App\Shared\Domain\Money;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineSupplementRepository implements SupplementRepositoryInterface
{
    public function __construct(private EntityManagerInterface $em) {}

    public function all(): array
    {
        $rows = $this->em->getRepository(SupplementEntity::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']);

        return array_map(
            static fn (SupplementEntity $e) => new Supplement($e->name, Money::fromCents($e->priceCents), $e->detail),
            $rows,
        );
    }
}
