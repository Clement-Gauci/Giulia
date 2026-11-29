<?php

namespace App\Menu\Infrastructure\Doctrine;

use App\Menu\Domain\CategoryDetails;
use App\Menu\Domain\CategoryStoreInterface;
use App\Menu\Domain\MenuSection;
use Doctrine\ORM\EntityManagerInterface;

/** Catégories de la carte (table category), pour le tiroir « Catégories » du dashboard. */
final class DoctrineCategoryStore implements CategoryStoreInterface
{
    public function __construct(private EntityManagerInterface $em) {}

    public function all(): array
    {
        return array_map(
            static fn (CategoryEntity $c) => new MenuSection((int) $c->id, $c->kicker, $c->label),
            $this->em->getRepository(CategoryEntity::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']),
        );
    }

    public function find(int $id): ?MenuSection
    {
        $c = $this->em->find(CategoryEntity::class, $id);

        return $c === null ? null : new MenuSection((int) $c->id, $c->kicker, $c->label);
    }

    public function pizzaCount(int $id): int
    {
        return (int) $this->em->createQueryBuilder()
            ->select('COUNT(p.id)')->from(PizzaEntity::class, 'p')
            ->where('IDENTITY(p.category) = :id')->setParameter('id', $id)
            ->getQuery()->getSingleScalarResult();
    }

    public function create(CategoryDetails $details, \DateTimeImmutable $at, string $by): int
    {
        $last = $this->em->createQueryBuilder()->select('MAX(c.position)')->from(CategoryEntity::class, 'c')->getQuery()->getSingleScalarResult();
        $entity = new CategoryEntity($details->kicker, $details->label, (int) $last + 1, $at, $by);
        $this->em->persist($entity);
        $this->em->flush();

        return (int) $entity->id;
    }

    public function update(int $id, CategoryDetails $details, \DateTimeImmutable $at, string $by): void
    {
        $entity = $this->em->find(CategoryEntity::class, $id) ?? throw new \LogicException("Catégorie $id introuvable.");
        if ($entity->label !== $details->label || $entity->kicker !== $details->kicker) {
            $entity->label = $details->label;
            $entity->kicker = $details->kicker;
            $entity->updatedAt = $at;
            $entity->updatedBy = $by;
        }
        $this->em->flush();
    }

    public function delete(int $id): void
    {
        $entity = $this->em->find(CategoryEntity::class, $id);
        if ($entity !== null) {
            $this->em->remove($entity);
            $this->em->flush();
        }
    }

    public function reorder(array $ids, \DateTimeImmutable $at, string $by): void
    {
        foreach (array_values($ids) as $position => $id) {
            $entity = $this->em->find(CategoryEntity::class, $id);
            if ($entity !== null && $entity->position !== $position) {
                $entity->position = $position;
                $entity->updatedAt = $at;
                $entity->updatedBy = $by;
            }
        }
        $this->em->flush();
    }

    public function transactional(callable $work): mixed
    {
        return $this->em->wrapInTransaction(static fn () => $work());
    }
}
