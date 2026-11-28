<?php
namespace App\Tests\Shared\Photo;

use App\Shared\Application\StorePhoto;
use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoRejected;
use App\Shared\Domain\Photo\ProcessedPhoto;
use App\Shared\Infrastructure\Photo\FilesystemPhotoStorage;
use App\Shared\Infrastructure\Photo\GdImageProcessor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class StorePhotoTest extends TestCase
{
    private string $root;
    private Images $images;
    private FilesystemPhotoStorage $storage;
    private StorePhoto $store;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/giulia-store-' . bin2hex(random_bytes(4));
        $this->images = new Images($this->root . '/envois');
        $this->storage = new FilesystemPhotoStorage($this->root . '/media');
        $this->store = new StorePhoto(new GdImageProcessor(), $this->storage);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function test_it_returns_a_fresh_key_named_after_the_pizza(): void
    {
        $stored = ($this->store)($this->images->jpeg('envoi', 1200, 1200), PhotoKind::Pizza, 'Quattro Formaggi');

        self::assertMatchesRegularExpression('/^quattro-formaggi-[0-9a-f]{8}$/', $stored->key);
        self::assertNull($stored->warning);
        self::assertTrue($this->storage->exists(PhotoKind::Pizza, $stored->key));
    }

    public function test_a_low_resolution_photo_is_kept_with_a_warning(): void
    {
        $stored = ($this->store)($this->images->jpeg('petite', 600, 600), PhotoKind::Pizza, 'Regina');

        self::assertSame('Photo de faible résolution, elle pourrait paraître floue.', $stored->warning);
        self::assertTrue($this->storage->exists(PhotoKind::Pizza, $stored->key));
    }

    public function test_the_previous_photo_is_removed_only_after_the_new_one_is_written(): void
    {
        $old = ($this->store)($this->images->jpeg('ancienne', 1200, 1200), PhotoKind::Pizza, 'Regina')->key;
        $new = ($this->store)($this->images->jpeg('nouvelle', 1200, 1200), PhotoKind::Pizza, 'Regina', $old)->key;

        self::assertNotSame($old, $new);
        self::assertFalse($this->storage->exists(PhotoKind::Pizza, $old));
        self::assertTrue($this->storage->exists(PhotoKind::Pizza, $new));
    }

    public function test_a_refused_photo_keeps_the_previous_one(): void
    {
        $old = ($this->store)($this->images->jpeg('ancienne', 1200, 1200), PhotoKind::Pizza, 'Regina')->key;

        try {
            ($this->store)($this->images->text('script'), PhotoKind::Pizza, 'Regina', $old);
            self::fail('La photo aurait dû être refusée.');
        } catch (PhotoRejected) {
        }

        self::assertTrue($this->storage->exists(PhotoKind::Pizza, $old));
        self::assertCount(1, $this->storage->keys(PhotoKind::Pizza));
    }

    public function test_a_write_failure_is_reported_readably_and_leaves_nothing_behind(): void
    {
        // Le dossier des pizzas est un fichier : aucune écriture possible.
        @mkdir($this->root . '/media', 0777, true);
        file_put_contents($this->root . '/media/pizzas', 'bloque');

        $this->expectException(PhotoRejected::class);
        $this->expectExceptionMessage('La photo n’a pas pu être enregistrée (place disque ?) : réessayez plus tard.');
        ($this->store)($this->images->jpeg('envoi', 1200, 1200), PhotoKind::Pizza, 'Regina');
    }
}
