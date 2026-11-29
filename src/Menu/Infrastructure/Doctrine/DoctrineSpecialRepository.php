<?php

namespace App\Menu\Infrastructure\Doctrine;

use App\Menu\Domain\MonthlySpecial;
use App\Menu\Domain\SpecialRepositoryInterface;
use App\Menu\Domain\SpecialSettings;
use App\Menu\Domain\SpecialStoreInterface;
use App\Menu\Domain\Tag;
use App\Shared\Domain\Money;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineSpecialRepository implements SpecialRepositoryInterface, SpecialStoreInterface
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

    public function load(): ?SpecialSettings
    {
        $e = $this->em->find(MonthlySpecialEntity::class, MonthlySpecialEntity::ID);

        return $e === null ? null : new SpecialSettings($e->active, $e->name, $e->priceCents, $e->period, $e->pitch, $e->ingredients, $e->tags);
    }

    public function save(SpecialSettings $special, \DateTimeImmutable $at, string $by): void
    {
        $e = $this->em->find(MonthlySpecialEntity::class, MonthlySpecialEntity::ID);
        if ($e === null) {
            $e = new MonthlySpecialEntity($special->active, $special->name, $special->priceCents);
            $this->em->persist($e);
        }
        $e->active = $special->active;
        $e->name = $special->name;
        $e->priceCents = $special->priceCents;
        $e->period = $special->period;
        $e->pitch = $special->pitch;
        $e->ingredients = $special->ingredients;
        $e->tags = array_map(static fn (Tag $t) => $t->value, $special->tags);
        $e->updatedAt = $at;
        $e->updatedBy = $by;
        $this->em->flush();
    }

    public function photo(): ?string
    {
        return $this->em->find(MonthlySpecialEntity::class, MonthlySpecialEntity::ID)?->photo;
    }

    public function setPhoto(?string $photo, \DateTimeImmutable $at, string $by): void
    {
        $e = $this->em->find(MonthlySpecialEntity::class, MonthlySpecialEntity::ID);
        if ($e === null) {
            return;
        }
        $e->photo = $photo;
        $e->updatedAt = $at;
        $e->updatedBy = $by;
        $this->em->flush();
    }
}
