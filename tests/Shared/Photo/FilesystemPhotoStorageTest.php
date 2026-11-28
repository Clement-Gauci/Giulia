<?php
namespace App\Tests\Shared\Photo;

use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\ProcessedPhoto;
use App\Shared\Infrastructure\Photo\FilesystemPhotoStorage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class FilesystemPhotoStorageTest extends TestCase
{
    private string $root;
    private FilesystemPhotoStorage $storage;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/giulia-media-' . bin2hex(random_bytes(4));
        $this->storage = new FilesystemPhotoStorage($this->root);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function test_it_writes_every_variant_and_its_htaccess(): void
    {
        $this->storage->save(PhotoKind::Pizza, 'margherita-3fa9c1d2', new ProcessedPhoto('main', 'small', 'blur'));

        self::assertSame('main', file_get_contents("$this->root/pizzas/margherita-3fa9c1d2.webp"));
        self::assertSame('small', file_get_contents("$this->root/pizzas/margherita-3fa9c1d2-sm.webp"));
        self::assertSame('blur', file_get_contents("$this->root/pizzas/margherita-3fa9c1d2-blur.jpg"));
        self::assertSame([], glob("$this->root/pizzas/*.part"));
        self::assertTrue($this->storage->exists(PhotoKind::Pizza, 'margherita-3fa9c1d2'));
        self::assertFalse($this->storage->exists(PhotoKind::Special, 'margherita-3fa9c1d2'));

        $htaccess = (string) file_get_contents("$this->root/.htaccess");
        self::assertStringContainsString('Require all denied', $htaccess);
        self::assertStringContainsString('(webp|jpg)', $htaccess);
    }

    public function test_a_profile_without_small_variant_writes_two_files(): void
    {
        $this->storage->save(PhotoKind::Special, 'anatra-00ff00ff', new ProcessedPhoto('main', null, 'blur'));

        self::assertSame(['anatra-00ff00ff-blur.jpg', 'anatra-00ff00ff.webp'], array_map('basename', glob("$this->root/specials/*")));
    }

    public function test_delete_and_keys(): void
    {
        $this->storage->save(PhotoKind::Pizza, 'regina-11111111', new ProcessedPhoto('a', 'b', 'c'));
        $this->storage->save(PhotoKind::Pizza, 'diavola-22222222', new ProcessedPhoto('a', 'b', 'c'));

        self::assertSame(['diavola-22222222', 'regina-11111111'], array_keys($this->sorted($this->storage->keys(PhotoKind::Pizza))));

        $this->storage->delete(PhotoKind::Pizza, 'regina-11111111');
        $this->storage->delete(PhotoKind::Pizza, 'absente-33333333');

        self::assertSame(['diavola-22222222'], array_keys($this->storage->keys(PhotoKind::Pizza)));
        self::assertSame([], glob("$this->root/pizzas/regina-*"));
    }

    public function test_a_key_cannot_escape_the_media_folder(): void
    {
        self::assertFalse($this->storage->exists(PhotoKind::Pizza, '../../config/secret'));

        $this->expectException(\InvalidArgumentException::class);
        $this->storage->delete(PhotoKind::Pizza, '../../config/secret');
    }

    /** @param array<string, mixed> $keys */
    private function sorted(array $keys): array
    {
        ksort($keys);

        return $keys;
    }
}
