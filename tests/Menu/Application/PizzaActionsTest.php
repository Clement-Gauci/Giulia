<?php
namespace App\Tests\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Application\DeletePizza;
use App\Menu\Application\PizzaInput;
use App\Menu\Application\ReorderPizzas;
use App\Menu\Application\SavePizza;
use App\Menu\Application\TogglePizza;
use App\Menu\Domain\PizzaNotFound;
use App\Menu\Domain\PizzaRejected;
use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\ProcessedPhoto;
use App\Shared\Infrastructure\Photo\FilesystemPhotoStorage;
use App\Tests\Menu\Support\InMemoryPizzaStore;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class PizzaActionsTest extends TestCase
{
    private InMemoryPizzaStore $store;
    private FrozenClock $clock;

    protected function setUp(): void
    {
        $this->store = new InMemoryPizzaStore();
        $this->clock = new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris')));
    }

    private function by(): EmailAddress
    {
        return EmailAddress::fromString('gerant@example.test');
    }

    private function save(PizzaInput $input): int
    {
        return (new SavePizza($this->store, $this->clock))($input, $this->by());
    }

    public function test_creation_fixes_a_unique_slug_that_never_follows_the_name(): void
    {
        $this->store->add('Regina');
        $id = $this->save(new PizzaInput(null, 1, 'Régina', 1390, ['Jambon']));

        self::assertSame('regina-2', $this->store->find($id)->slug);

        $this->save(new PizzaInput($id, 1, 'Regina Royale', 1490, ['Jambon', 'Champignons']));
        self::assertSame('regina-2', $this->store->find($id)->slug);
        self::assertSame('Regina Royale', $this->store->find($id)->details->name);
    }

    public function test_a_new_signature_takes_over_the_previous_one(): void
    {
        $giulia = $this->store->add('Giulia', signature: true);
        $id = $this->save(new PizzaInput(null, 1, 'Nouvelle', 1590, ['Figues'], signature: true));

        self::assertTrue($this->store->find($id)->details->signature);
        self::assertFalse($this->store->find($giulia)->details->signature);
    }

    public function test_the_menu_is_capped_at_eighty_pizzas(): void
    {
        for ($i = 0; $i < SavePizza::MAX_PIZZAS; ++$i) {
            $this->store->add("Pizza $i");
        }

        $this->expectException(PizzaRejected::class);
        $this->expectExceptionMessage('80 pizzas au maximum sur la carte : supprimez-en une avant d’en ajouter une autre.');
        $this->save(new PizzaInput(null, 1, 'Une de trop', 1000, ['Tomate']));
    }

    public function test_an_unknown_section_or_pizza_is_refused(): void
    {
        try {
            $this->save(new PizzaInput(null, 99, 'Regina', 1390, ['Jambon']));
            self::fail('Section inconnue acceptée.');
        } catch (PizzaRejected $e) {
            self::assertSame('Cette section de la carte n’existe plus.', $e->getMessage());
        }

        $this->expectException(PizzaNotFound::class);
        $this->expectExceptionMessage('Cette pizza n’existe plus.');
        $this->save(new PizzaInput(42, 1, 'Regina', 1390, ['Jambon']));
    }

    public function test_toggle_hides_and_shows_a_pizza(): void
    {
        $id = $this->store->add('Regina');
        $toggle = new TogglePizza($this->store, $this->clock);

        $toggle($id, false, $this->by());
        self::assertFalse($this->store->find($id)->active);
        $toggle($id, true, $this->by());
        self::assertTrue($this->store->find($id)->active);

        $this->expectException(PizzaNotFound::class);
        $toggle(42, false, $this->by());
    }

    public function test_reordering_needs_exactly_the_pizzas_of_the_section(): void
    {
        $a = $this->store->add('A');
        $b = $this->store->add('B');
        $c = $this->store->add('C');
        $this->store->add('Crème', section: 2);
        $reorder = new ReorderPizzas($this->store, $this->clock);

        $reorder(1, [$c, $a, $b], $this->by());
        self::assertSame([$c, $a, $b], array_map(static fn ($p) => $p->id, array_slice($this->store->pizzas(), 0, 3)));

        $this->expectException(PizzaRejected::class);
        $this->expectExceptionMessage('La carte a changé entre-temps : rechargez la page avant de réordonner.');
        $reorder(1, [$c, $a], $this->by());
    }

    public function test_deleting_a_pizza_deletes_its_uploaded_photo_only(): void
    {
        $root = sys_get_temp_dir() . '/giulia-del-' . bin2hex(random_bytes(4));
        $photos = new FilesystemPhotoStorage($root);
        $photos->save(PhotoKind::Pizza, 'regina-12345678', new ProcessedPhoto('a', 'b', 'c'));
        $uploaded = $this->store->add('Regina', photo: 'regina-12345678');
        $original = $this->store->add('Margherita', photo: 'margherita');

        try {
            (new DeletePizza($this->store, $photos))($uploaded, $this->by());
            (new DeletePizza($this->store, $photos))($original, $this->by());

            self::assertNull($this->store->find($uploaded));
            self::assertFalse($photos->exists(PhotoKind::Pizza, 'regina-12345678'));
            self::assertSame([], $this->store->pizzas());
        } finally {
            (new Filesystem())->remove($root);
        }
    }
}
