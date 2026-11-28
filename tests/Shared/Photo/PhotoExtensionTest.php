<?php
namespace App\Tests\Shared\Photo;

use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\ProcessedPhoto;
use App\Shared\Infrastructure\Photo\FilesystemPhotoStorage;
use App\Shared\UI\PhotoExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

final class PhotoExtensionTest extends KernelTestCase
{
    private string $root;

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
        parent::tearDown();
    }

    public function test_uploaded_photos_come_from_media_and_original_ones_from_assets(): void
    {
        self::bootKernel();
        $this->root = sys_get_temp_dir() . '/giulia-ext-' . bin2hex(random_bytes(4));
        $storage = new FilesystemPhotoStorage($this->root);
        $storage->save(PhotoKind::Pizza, 'regina-12345678', new ProcessedPhoto('a', 'b', 'c'));
        $extension = new PhotoExtension($storage, self::getContainer()->get('assets.packages'));

        self::assertSame('/media/pizzas/regina-12345678-sm.webp', $extension->url('pizzas', 'regina-12345678', 'sm'));
        self::assertSame('/media/pizzas/regina-12345678-blur.jpg', $extension->url('pizzas', 'regina-12345678', 'blur'));
        self::assertMatchesRegularExpression('#^/assets/images/pizzas/margherita-[\w-]+\.webp$#', $extension->url('pizzas', 'margherita'));
    }
}
