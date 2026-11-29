<?php
namespace App\Tests\Menu\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Menu\Application\CategoryInput;
use App\Menu\Application\SaveCategories;
use App\Menu\Domain\CategoryRejected;
use App\Menu\Domain\CategoryStoreInterface;
use App\Menu\Domain\MenuRepositoryInterface;
use App\Menu\Infrastructure\Doctrine\CategoryEntity;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;

final class DoctrineCategoryStoreTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
    }

    private function store(): CategoryStoreInterface { return self::getContainer()->get(CategoryStoreInterface::class); }

    private function by(): EmailAddress { return EmailAddress::fromString('gerant@example.test'); }

    public function test_the_imported_categories_and_their_pizza_counts(): void
    {
        $all = $this->store()->all();

        self::assertSame(['Base sauce tomate', 'Base crème fraîche', 'Base spéciale'], array_map(static fn ($c) => $c->label, $all));
        self::assertSame(7, $this->store()->pizzaCount($all[0]->id));
        // Une pizza masquée compte aussi : elle resterait sans catégorie.
        $this->em->getConnection()->executeStatement('UPDATE pizza SET active = 0 WHERE category_id = ?', [$all[1]->id]);
        self::assertSame(4, $this->store()->pizzaCount($all[1]->id));
    }

    public function test_saving_the_list_is_traced_and_shown_on_the_menu_page(): void
    {
        [$tomate, $creme, $speciale] = $this->store()->all();

        self::getContainer()->get(SaveCategories::class)([
            new CategoryInput($speciale->id, 'Nos créations', 'Recettes de la maison'),
            new CategoryInput($tomate->id, $tomate->label, $tomate->kicker),
            new CategoryInput($creme->id, $creme->label, ''),
            new CategoryInput(null, 'Desserts', 'Sucrées'),
        ], $this->by());
        $this->em->clear();

        self::assertSame(['Nos créations', 'Base sauce tomate', 'Base crème fraîche', 'Desserts'], array_map(static fn ($c) => $c->label, $this->store()->all()));
        $renamed = $this->em->find(CategoryEntity::class, $speciale->id);
        self::assertSame('gerant@example.test', $renamed->updatedBy);
        self::assertNotNull($renamed->updatedAt);
        // La carte publique suit l'ordre et les textes ; une catégorie sans pizza n'y paraît pas.
        $menu = self::getContainer()->get(MenuRepositoryInterface::class);
        $menu->reset();
        self::assertSame(['Nos créations', 'Base sauce tomate', 'Base crème fraîche'], array_map(static fn ($c) => $c->label(), $menu->categories()));
        self::assertSame('', $menu->categories()[2]->kicker());
    }

    public function test_a_category_with_pizzas_is_never_dropped_and_nothing_is_written(): void
    {
        [$tomate, $creme] = $this->store()->all();

        try {
            self::getContainer()->get(SaveCategories::class)([new CategoryInput($tomate->id, 'Renommée'), new CategoryInput($creme->id, $creme->label)], $this->by());
            self::fail('Refus attendu.');
        } catch (CategoryRejected $e) {
            self::assertStringContainsString('« Base spéciale » contient 4 pizzas', $e->getMessage());
        }
        $this->em->clear();
        self::assertSame('Base sauce tomate', $this->store()->find($tomate->id)->label);
        self::assertCount(3, $this->store()->all());
    }

    public function test_an_empty_category_is_deleted(): void
    {
        $id = $this->store()->create(new \App\Menu\Domain\CategoryDetails('Vide'), new \DateTimeImmutable(), 'test');
        $all = $this->store()->all();

        self::getContainer()->get(SaveCategories::class)(array_map(static fn ($c) => new CategoryInput($c->id, $c->label, $c->kicker), array_filter($all, static fn ($c) => $c->id !== $id)), $this->by());
        $this->em->clear();

        self::assertNull($this->store()->find($id));
    }
}
