<?php
namespace App\Tests\Menu\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Menu\Application\PizzaInput;
use App\Menu\Application\ReorderPizzas;
use App\Menu\Application\SavePizza;
use App\Menu\Application\TogglePizza;
use App\Menu\Infrastructure\Doctrine\DoctrineMenuRepository;
use App\Menu\Infrastructure\Doctrine\PizzaEntity;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FrozenClock;

final class DoctrinePizzaStoreTest extends DatabaseTestCase
{
    private DoctrineMenuRepository $menu;
    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
        $this->menu = new DoctrineMenuRepository($this->em);
        $this->clock = new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris')));
    }

    private function by(): EmailAddress
    {
        return EmailAddress::fromString('gerant@example.test');
    }

    public function test_the_container_wires_the_dashboard_actions(): void
    {
        foreach ([SavePizza::class, TogglePizza::class, ReorderPizzas::class, \App\Menu\Application\DeletePizza::class, \App\Menu\Application\ChangePizzaPhoto::class] as $class) {
            self::assertInstanceOf($class, self::getContainer()->get($class));
        }
    }

    public function test_the_imported_menu_is_listed_for_the_screen(): void
    {
        self::assertCount(3, $this->menu->sections());
        self::assertCount(15, $this->menu->pizzas());
        $margherita = array_values(array_filter($this->menu->pizzas(), static fn ($p) => $p->slug === 'margherita'))[0];
        self::assertSame(1000, $margherita->details->priceCents);
        self::assertTrue($margherita->active);
    }

    public function test_create_then_move_to_another_section_traces_and_shows_publicly(): void
    {
        [$tomato, $cream] = $this->menu->sections();
        $save = new SavePizza($this->menu, $this->clock);

        $id = $save(new PizzaInput(null, $tomato->id, 'Napoli', 1290, ['Anchois', 'Câpres'], [], ['poissons', 'gluten']), $this->by());
        $this->em->clear();
        $row = $this->em->find(PizzaEntity::class, $id);
        self::assertSame('napoli', $row->slug);
        self::assertSame(['gluten', 'poissons'], $row->allergens);
        self::assertSame('gerant@example.test', $row->updatedBy);
        self::assertSame('2026-11-25 12:00', $row->updatedAt->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d H:i'));

        $save(new PizzaInput($id, $cream->id, 'Napoli', 1290, ['Anchois'], [], []), $this->by());
        $this->em->clear();
        $moved = $this->menu->find($id);
        self::assertSame($cream->id, $moved->details->sectionId);
        $creamIds = array_map(static fn ($p) => $p->id, array_values(array_filter($this->menu->pizzas(), static fn ($p) => $p->details->sectionId === $cream->id)));
        self::assertSame($id, end($creamIds), 'placée en fin de la nouvelle section');

        $public = (new DoctrineMenuRepository($this->em))->findBySlug('napoli');
        self::assertSame('Napoli', $public->name());
    }

    public function test_signature_reorder_toggle_and_allergen_labels(): void
    {
        $save = new SavePizza($this->menu, $this->clock);
        $tomato = $this->menu->sections()[0];
        $id = $save(new PizzaInput(null, $tomato->id, 'Reine', 1490, ['Jambon'], [], ['lait', 'fruits-a-coque'], true), $this->by());
        $this->em->clear();

        self::assertSame('Reine', (new DoctrineMenuRepository($this->em))->signature()->name());
        self::assertSame(['lait', 'fruits à coque'], (new DoctrineMenuRepository($this->em))->findBySlug('reine')->allergens());

        $ids = array_map(static fn ($p) => $p->id, array_values(array_filter($this->menu->pizzas(), static fn ($p) => $p->details->sectionId === $tomato->id)));
        $reversed = array_reverse($ids);
        (new ReorderPizzas($this->menu, $this->clock))($tomato->id, $reversed, $this->by());
        $this->em->clear();
        $after = array_map(static fn ($p) => $p->id, array_values(array_filter((new DoctrineMenuRepository($this->em))->pizzas(), static fn ($p) => $p->details->sectionId === $tomato->id)));
        self::assertSame($reversed, $after);

        (new TogglePizza($this->menu, $this->clock))($id, false, $this->by());
        $this->em->clear();
        self::assertNull((new DoctrineMenuRepository($this->em))->findBySlug('reine'));
        self::assertFalse((new DoctrineMenuRepository($this->em))->find($id)->active);
    }
}
