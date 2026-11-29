<?php

namespace App\Menu\Infrastructure\Doctrine;

use App\Menu\Domain\Allergen;
use App\Menu\Domain\Category;
use App\Menu\Domain\MenuRepositoryInterface;
use App\Menu\Domain\MenuSection;
use App\Menu\Domain\Pizza;
use App\Menu\Domain\PizzaDetails;
use App\Menu\Domain\PizzaRecord;
use App\Menu\Domain\PizzaStoreInterface;
use App\Menu\Domain\Tag;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Money;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * La carte publique : seules les pizzas actives, dans l'ordre des catégories
 * puis des pizzas. Une catégorie sans pizza active n'est pas affichée.
 */
final class DoctrineMenuRepository implements MenuRepositoryInterface, PizzaStoreInterface, ResetInterface
{
    /** @var Category[]|null */
    private ?array $categories = null;

    public function __construct(
        private EntityManagerInterface $em,
        private ?Clock $clock = null,
    ) {}

    public function categories(): array
    {
        if ($this->categories !== null) {
            return $this->categories;
        }

        /** @var PizzaEntity[] $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('p', 'c')
            ->from(PizzaEntity::class, 'p')
            ->join('p.category', 'c')
            ->where('p.active = true')
            ->orderBy('c.position')
            ->addOrderBy('c.id')
            ->addOrderBy('p.position')
            ->addOrderBy('p.id')
            ->getQuery()
            ->getResult();

        $grouped = [];
        foreach ($rows as $row) {
            $key = $row->category->id;
            $grouped[$key]['category'] ??= $row->category;
            $grouped[$key]['pizzas'][] = self::toPizza($row);
        }

        return $this->categories = array_values(array_map(
            static fn (array $g) => new Category($g['category']->kicker, $g['category']->label, $g['pizzas']),
            $grouped,
        ));
    }

    public function findBySlug(string $slug): ?Pizza
    {
        foreach ($this->categories() as $category) {
            foreach ($category->pizzas() as $pizza) {
                if ($pizza->slug() === $slug) {
                    return $pizza;
                }
            }
        }

        return null;
    }

    public function signature(): ?Pizza
    {
        foreach ($this->categories() as $category) {
            foreach ($category->pizzas() as $pizza) {
                if ($pizza->isSignature()) {
                    return $pizza;
                }
            }
        }

        return null;
    }

    public function reset(): void
    {
        $this->categories = null;
    }

    private static function toPizza(PizzaEntity $e): Pizza
    {
        return new Pizza(
            $e->name,
            $e->slug,
            $e->ingredients,
            Money::fromCents($e->priceCents),
            array_map(static fn (string $t) => Tag::from($t), $e->tags),
            // Codes de l'annexe II affichés par leur libellé ; une saisie libre ancienne, telle quelle.
            array_map(static fn (string $a) => Allergen::tryFrom($a)?->label() ?? $a, $e->allergens),
            $e->signature,
            $e->photo,
            $e->diameterCm,
        );
    }

    public function sections(): array
    {
        return array_map(
            static fn (CategoryEntity $c) => new MenuSection((int) $c->id, $c->kicker, $c->label),
            $this->em->getRepository(CategoryEntity::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']),
        );
    }

    public function pizzas(): array
    {
        /** @var PizzaEntity[] $rows */
        $rows = $this->em->createQueryBuilder()
            ->select('p', 'c')
            ->from(PizzaEntity::class, 'p')
            ->join('p.category', 'c')
            ->orderBy('c.position')
            ->addOrderBy('c.id')
            ->addOrderBy('p.position')
            ->addOrderBy('p.id')
            ->getQuery()
            ->getResult();

        return array_map(self::toRecord(...), $rows);
    }

    public function find(int $id): ?PizzaRecord
    {
        $e = $this->em->find(PizzaEntity::class, $id);

        return $e === null ? null : self::toRecord($e);
    }

    public function slugExists(string $slug): bool
    {
        return $this->em->getRepository(PizzaEntity::class)->count(['slug' => $slug]) > 0;
    }

    public function create(string $slug, PizzaDetails $details, \DateTimeImmutable $at, string $by): int
    {
        $category = $this->category($details->sectionId);
        $e = new PizzaEntity($category, $slug, $details->name, $this->nextPosition($category), $details->priceCents);
        $this->fill($e, $details, $at, $by);
        $this->em->persist($e);
        $this->flush();

        return (int) $e->id;
    }

    public function update(int $id, PizzaDetails $details, \DateTimeImmutable $at, string $by): void
    {
        $e = $this->entity($id);
        if ($e->category->id !== $details->sectionId) {
            $e->category = $this->category($details->sectionId);
            $e->position = $this->nextPosition($e->category);
        }
        $this->fill($e, $details, $at, $by);
        $this->flush();
    }

    public function clearSignatureExcept(int $id, \DateTimeImmutable $at, string $by): void
    {
        foreach ($this->em->getRepository(PizzaEntity::class)->findBy(['signature' => true]) as $e) {
            if ($e->id !== $id) {
                $e->signature = false;
                $e->updatedAt = $at;
                $e->updatedBy = $by;
            }
        }
        $this->flush();
    }

    public function setActive(int $id, bool $active, \DateTimeImmutable $at, string $by): void
    {
        $e = $this->entity($id);
        $e->active = $active;
        $e->updatedAt = $at;
        $e->updatedBy = $by;
        $this->flush();
    }

    public function setPhoto(int $id, ?string $photo, \DateTimeImmutable $at, string $by): void
    {
        $e = $this->entity($id);
        $e->photo = $photo;
        $e->updatedAt = $at;
        $e->updatedBy = $by;
        $this->flush();
    }

    public function reorder(int $sectionId, array $ids, \DateTimeImmutable $at, string $by): void
    {
        foreach (array_values($ids) as $position => $id) {
            $e = $this->entity($id);
            if ($e->category->id === $sectionId && $e->position !== $position) {
                $e->position = $position;
                $e->updatedAt = $at;
                $e->updatedBy = $by;
            }
        }
        $this->flush();
    }

    public function delete(int $id): void
    {
        $e = $this->entity($id);
        if ($this->em->find(RetiredPizzaSlugEntity::class, $e->slug) === null) {
            $this->em->persist(new RetiredPizzaSlugEntity($e->slug, $this->clock?->now() ?? new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'))));
        }
        $this->em->remove($e);
        $this->flush();
    }

    public function isRetiredSlug(string $slug): bool
    {
        $pizza = $this->em->getRepository(PizzaEntity::class)->findOneBy(['slug' => $slug]);
        if ($pizza !== null) {
            return !$pizza->active;
        }

        return $this->em->find(RetiredPizzaSlugEntity::class, $slug) !== null;
    }

    private function fill(PizzaEntity $e, PizzaDetails $d, \DateTimeImmutable $at, string $by): void
    {
        $e->name = $d->name;
        $e->priceCents = $d->priceCents;
        $e->ingredients = $d->ingredients;
        $e->tags = array_map(static fn (Tag $t) => $t->value, $d->tags);
        $e->allergens = array_map(static fn (Allergen $a) => $a->value, $d->allergens);
        $e->signature = $d->signature;
        $e->diameterCm = $d->diameterCm;
        $e->updatedAt = $at;
        $e->updatedBy = $by;
    }

    private function entity(int $id): PizzaEntity
    {
        return $this->em->find(PizzaEntity::class, $id) ?? throw new \App\Menu\Domain\PizzaNotFound();
    }

    private function category(int $id): CategoryEntity
    {
        return $this->em->find(CategoryEntity::class, $id) ?? throw new \App\Menu\Domain\PizzaRejected('Cette section de la carte n’existe plus.');
    }

    private function nextPosition(CategoryEntity $category): int
    {
        return 1 + (int) $this->em->createQueryBuilder()
            ->select('COALESCE(MAX(p.position), -1)')
            ->from(PizzaEntity::class, 'p')
            ->where('p.category = :c')
            ->setParameter('c', $category)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Écrit, puis oublie la carte en cache : la page suivante relit la base. */
    private function flush(): void
    {
        $this->em->flush();
        $this->categories = null;
    }

    private static function toRecord(PizzaEntity $e): PizzaRecord
    {
        return new PizzaRecord(
            (int) $e->id,
            $e->slug,
            new PizzaDetails((int) $e->category->id, $e->name, $e->priceCents, $e->ingredients, $e->tags, $e->allergens, $e->signature, $e->diameterCm),
            $e->active,
            $e->photo,
            $e->position,
            $e->updatedAt,
        );
    }
}
