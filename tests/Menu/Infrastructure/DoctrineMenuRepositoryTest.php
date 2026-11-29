<?php

namespace App\Tests\Menu\Infrastructure;

use App\Menu\Domain\MenuRepositoryInterface;
use App\Menu\Domain\SpecialRepositoryInterface;
use App\Menu\Domain\SupplementRepositoryInterface;
use App\Menu\Domain\Tag;
use App\Menu\Infrastructure\Doctrine\CategoryEntity;
use App\Menu\Infrastructure\Doctrine\MonthlySpecialEntity;
use App\Menu\Infrastructure\Doctrine\PizzaEntity;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;

final class DoctrineMenuRepositoryTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
    }

    private function menu(): MenuRepositoryInterface
    {
        $menu = self::getContainer()->get(MenuRepositoryInterface::class);
        $menu->reset();

        return $menu;
    }

    public function test_categories_and_pizzas_keep_the_menu_order(): void
    {
        $categories = $this->menu()->categories();

        self::assertSame(['Base San Marzano', 'Base crème & mozzarella', 'Nos créations'], array_map(static fn ($c) => $c->kicker(), $categories));
        self::assertSame('Margherita', $categories[0]->pizzas()[0]->name());
        self::assertSame('Pistacchio', $categories[2]->pizzas()[3]->name());
    }

    public function test_a_pizza_is_rebuilt_with_all_its_attributes(): void
    {
        $camembert = $this->menu()->findBySlug('camembert-roti');

        self::assertSame(1550, $camembert->price()->cents());
        self::assertSame(20, $camembert->diameterCm());
        self::assertSame('camembert-roti', $camembert->photo());
        self::assertSame('camembert entier rôti', $camembert->ingredients()[0]);
        self::assertTrue($this->menu()->findBySlug('diavola')->hasTag(Tag::Spicy));
        self::assertSame('Giulia', $this->menu()->signature()->name());
    }

    public function test_an_inactive_pizza_disappears_from_the_menu(): void
    {
        $this->em->getRepository(PizzaEntity::class)->findOneBy(['slug' => 'regina'])->active = false;
        $this->em->flush();

        self::assertNull($this->menu()->findBySlug('regina'));
        self::assertCount(6, $this->menu()->categories()[0]->pizzas());
    }

    public function test_a_category_without_active_pizza_is_hidden(): void
    {
        $category = $this->em->getRepository(CategoryEntity::class)->findOneBy(['position' => 2]);
        foreach ($this->em->getRepository(PizzaEntity::class)->findBy(['category' => $category]) as $pizza) {
            $pizza->active = false;
        }
        $this->em->flush();

        self::assertCount(2, $this->menu()->categories());
    }

    public function test_the_special_is_shown_only_when_active(): void
    {
        $specials = self::getContainer()->get(SpecialRepositoryInterface::class);
        self::assertSame('L’Anatra', $specials->current()->name());

        $this->em->find(MonthlySpecialEntity::class, MonthlySpecialEntity::ID)->active = false;
        $this->em->flush();

        self::assertNull($specials->current());
    }

    public function test_supplements_come_in_order_with_their_price(): void
    {
        $supplements = self::getContainer()->get(SupplementRepositoryInterface::class)->all();

        self::assertSame(['Œuf', 'Légumes', 'Fromages', 'Viandes', 'Burrata'], array_map(static fn ($s) => $s->name(), $supplements));
        self::assertSame('4,00', $supplements[4]->price()->amount());
        self::assertSame([], $supplements[0]->items());
        self::assertSame(['champignons', 'olives taggiasche', 'pommes de terre cuisinées', 'tomates séchées'], $supplements[1]->items());
    }
}
