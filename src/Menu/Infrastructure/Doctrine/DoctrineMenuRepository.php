<?php

namespace App\Menu\Infrastructure\Doctrine;

use App\Menu\Domain\Category;
use App\Menu\Domain\MenuRepositoryInterface;
use App\Menu\Domain\Pizza;
use App\Menu\Domain\Tag;
use App\Shared\Domain\Money;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * La carte publique : seules les pizzas actives, dans l'ordre des catégories
 * puis des pizzas. Une catégorie sans pizza active n'est pas affichée.
 */
final class DoctrineMenuRepository implements MenuRepositoryInterface, ResetInterface
{
    /** @var Category[]|null */
    private ?array $categories = null;

    public function __construct(private EntityManagerInterface $em) {}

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
            $e->allergens,
            $e->signature,
            $e->photo,
            $e->diameterCm,
        );
    }
}
