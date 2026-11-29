<?php
namespace App\Tests\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Application\CategoryInput;
use App\Menu\Application\DeleteCategory;
use App\Menu\Application\ReorderCategories;
use App\Menu\Application\SaveCategories;
use App\Menu\Application\SaveCategory;
use App\Menu\Domain\CategoryRejected;
use App\Tests\Menu\Support\InMemoryCategoryStore;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\TestCase;

final class CategoryActionsTest extends TestCase
{
    private InMemoryCategoryStore $store;
    private FrozenClock $clock;

    protected function setUp(): void
    {
        $this->store = new InMemoryCategoryStore();
        $this->clock = new FrozenClock(new \DateTimeImmutable('2026-11-29 16:00', new \DateTimeZone('Europe/Paris')));
    }

    private function by(): EmailAddress { return EmailAddress::fromString('gerant@example.test'); }

    /** @return list<string> */
    private function labels(): array { return array_map(static fn ($c) => $c->label, $this->store->all()); }

    public function test_a_category_needs_a_title_and_trims_both_fields(): void
    {
        $id = (new SaveCategory($this->store, $this->clock))(new CategoryInput(null, '  Base blanche ', '  '), $this->by());

        self::assertSame('Base blanche', $this->store->find($id)->label);
        self::assertSame('', $this->store->find($id)->kicker);

        $this->expectExceptionMessage('Saisissez le titre de la catégorie.');
        (new SaveCategory($this->store, $this->clock))(new CategoryInput(null, '   ', 'x'), $this->by());
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function refusals(): iterable
    {
        yield 'titre trop long' => [str_repeat('a', 61), '', 'le titre ne peut pas dépasser 60 caractères'];
        yield 'surtitre trop long' => ['Base', str_repeat('a', 61), '« Base » : le surtitre ne peut pas dépasser 60 caractères.'];
        yield 'doublon, sans tenir compte de la casse' => ['base TOMATE', '', 'Une autre catégorie porte déjà ce titre.'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('refusals')]
    public function test_refusals(string $label, string $kicker, string $message): void
    {
        $this->store->add('Base tomate');

        $this->expectException(CategoryRejected::class);
        $this->expectExceptionMessage($message);
        (new SaveCategory($this->store, $this->clock))(new CategoryInput(null, $label, $kicker), $this->by());
    }

    public function test_eight_categories_at_most(): void
    {
        foreach (range(1, 8) as $n) {
            $this->store->add("Catégorie $n");
        }

        $this->expectExceptionMessage('8 catégories sur 8 : supprimez une catégorie vide pour en ajouter une autre.');
        (new SaveCategory($this->store, $this->clock))(new CategoryInput(null, 'Neuvième'), $this->by());
    }

    public function test_only_an_empty_category_may_be_deleted_and_one_always_stays(): void
    {
        $full = $this->store->add('Base tomate', pizzas: 7);
        $empty = $this->store->add('Base blanche');
        $delete = new DeleteCategory($this->store);

        try {
            $delete($full, $this->by());
            self::fail('Refus attendu.');
        } catch (CategoryRejected $e) {
            self::assertSame('« Base tomate » contient 7 pizzas : déplacez-les d’abord dans une autre catégorie (ouvrez chaque pizza, champ « Catégorie »), puis supprimez-la.', $e->getMessage());
        }
        $delete($empty, $this->by());
        self::assertSame(['Base tomate'], $this->labels());

        $this->store->pizzas[$full] = 0;
        $this->expectExceptionMessage('Gardez au moins une catégorie');
        $delete($full, $this->by());
    }

    public function test_reordering_needs_every_category(): void
    {
        $a = $this->store->add('A');
        $b = $this->store->add('B');
        (new ReorderCategories($this->store, $this->clock))([$b, $a], $this->by());
        self::assertSame(['B', 'A'], $this->labels());

        $this->expectExceptionMessage('La carte a changé entre-temps');
        (new ReorderCategories($this->store, $this->clock))([$a], $this->by());
    }

    public function test_saving_the_whole_list_renames_creates_deletes_and_orders(): void
    {
        $tomate = $this->store->add('Base tomate', 'Base San Marzano', 7);
        $creme = $this->store->add('Base crème', '', 4);
        $vide = $this->store->add('Ancienne');

        $ids = (new SaveCategories($this->store, $this->clock))([
            new CategoryInput($creme, 'Base crème fraîche', 'Crème & mozzarella'),
            new CategoryInput(null, 'Nos créations'),
            new CategoryInput($tomate, 'Base sauce tomate', 'Base San Marzano'),
        ], $this->by());

        self::assertSame(['Base crème fraîche', 'Nos créations', 'Base sauce tomate'], $this->labels());
        self::assertSame($creme, $ids[0]);
        self::assertSame($tomate, $ids[2]);
        self::assertNull($this->store->find($vide));
    }

    public function test_saving_the_whole_list_refuses_to_drop_a_category_with_pizzas_and_writes_nothing(): void
    {
        $this->store->add('Base tomate', pizzas: 7);
        $creme = $this->store->add('Base crème');

        try {
            (new SaveCategories($this->store, $this->clock))([new CategoryInput($creme, 'Renommée')], $this->by());
            self::fail('Refus attendu.');
        } catch (CategoryRejected $e) {
            self::assertStringContainsString('« Base tomate » contient 7 pizzas', $e->getMessage());
        }
        self::assertSame(['Base tomate', 'Base crème'], $this->labels());
    }

    public function test_a_failure_while_writing_rolls_everything_back(): void
    {
        $a = $this->store->add('A');
        $this->store->failInTransaction = true;

        try {
            (new SaveCategories($this->store, $this->clock))([new CategoryInput($a, 'A renommée'), new CategoryInput(null, 'B')], $this->by());
        } catch (\RuntimeException) {
        }

        self::assertSame(['A'], $this->labels());
    }

    public function test_duplicates_and_maximum_are_checked_on_the_whole_list(): void
    {
        $save = new SaveCategories($this->store, $this->clock);

        try {
            $save([new CategoryInput(null, 'Base'), new CategoryInput(null, ' base ')], $this->by());
            self::fail('Doublon attendu.');
        } catch (CategoryRejected $e) {
            self::assertSame('Une autre catégorie porte déjà ce titre.', $e->getMessage());
        }
        $this->expectExceptionMessage('8 catégories sur 8');
        $save(array_map(static fn ($n) => new CategoryInput(null, "C$n"), range(1, 9)), $this->by());
    }
}
