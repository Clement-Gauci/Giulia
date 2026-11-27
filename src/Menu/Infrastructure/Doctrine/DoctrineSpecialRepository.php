<?php

namespace App\Menu\Infrastructure\Doctrine;

use App\Menu\Domain\MonthlySpecial;
use App\Menu\Domain\SpecialRepositoryInterface;
use App\Menu\Domain\Tag;
use App\Shared\Domain\Money;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineSpecialRepository implements SpecialRepositoryInterface
{
    public function __construct(private EntityManagerInterface $em) {}

    public function current(): ?MonthlySpecial
    {
        $e = $this->em->find(MonthlySpecialEntity::class, MonthlySpecialEntity::ID);
        if ($e === null || !$e->active) {
            return null;
        }

        return new MonthlySpecial(
            $e->name,
            $e->period,
            $e->pitch,
            $e->ingredients,
            Money::fromCents($e->priceCents),
            array_map(static fn (string $t) => Tag::from($t), $e->tags),
            $e->photo,
        );
    }
}
