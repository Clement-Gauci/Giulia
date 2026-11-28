<?php
namespace App\Tests\Shared\Photo;

use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoRejected;
use App\Shared\Infrastructure\Photo\GdImageProcessor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class GdImageProcessorTest extends TestCase
{
    private Images $images;
    private GdImageProcessor $processor;

    protected function setUp(): void
    {
        $this->images = new Images(sys_get_temp_dir() . '/giulia-photo-' . bin2hex(random_bytes(4)));
        $this->processor = new GdImageProcessor();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->images->dir);
    }

    /** @return array{int, int, int} largeur, hauteur, type */
    private static function info(string $bytes): array
    {
        $i = getimagesizefromstring($bytes);

        return [$i[0], $i[1], $i[2]];
    }

    public function test_a_pizza_photo_gives_three_square_variants_under_their_caps(): void
    {
        $photo = $this->processor->process($this->images->jpeg('margherita', 1600, 1200), PhotoKind::Pizza);

        self::assertSame([760, 760, \IMAGETYPE_WEBP], self::info($photo->main));
        self::assertSame([380, 380, \IMAGETYPE_WEBP], self::info($photo->small));
        self::assertSame([48, 48, \IMAGETYPE_JPEG], self::info($photo->blur));
        self::assertLessThanOrEqual(100 * 1024, strlen($photo->main));
        self::assertLessThanOrEqual(32 * 1024, strlen($photo->small));
        self::assertLessThanOrEqual(4 * 1024, strlen($photo->blur));
    }

    public function test_a_special_photo_is_four_by_three_without_small_variant(): void
    {
        $photo = $this->processor->process($this->images->jpeg('anatra', 2000, 1500), PhotoKind::Special);

        self::assertSame([1000, 750, \IMAGETYPE_WEBP], self::info($photo->main));
        self::assertNull($photo->small);
        self::assertSame([48, 36, \IMAGETYPE_JPEG], self::info($photo->blur));
        self::assertLessThanOrEqual(140 * 1024, strlen($photo->main));
    }

    public function test_the_camera_orientation_is_applied_and_metadata_removed(): void
    {
        // Orientation 6 : l'appareil était tourné ; la moitié gauche (rouge) doit finir en haut.
        $source = $this->images->jpeg('tournee', 1200, 900, orientation: 6);
        self::assertStringContainsString('TestCamGPS', (string) file_get_contents($source));

        $photo = $this->processor->process($source, PhotoKind::Pizza);
        $main = imagecreatefromstring($photo->main);
        $top = imagecolorsforindex($main, imagecolorat($main, 380, 20));
        $bottom = imagecolorsforindex($main, imagecolorat($main, 380, 740));

        self::assertGreaterThan($top['blue'], $top['red'], 'haut : rouge');
        self::assertGreaterThan($bottom['red'], $bottom['blue'], 'bas : bleu');
        foreach ([$photo->main, $photo->small, $photo->blur] as $variant) {
            self::assertStringNotContainsString('TestCamGPS', $variant);
            self::assertStringNotContainsString('Exif', $variant);
        }
    }

    public function test_a_transparent_png_is_flattened(): void
    {
        $photo = $this->processor->process($this->images->png('detouree', 900, 900, transparent: true), PhotoKind::Pizza);

        $main = imagecreatefromstring($photo->main);
        $corner = imagecolorsforindex($main, imagecolorat($main, 2, 2));
        self::assertGreaterThan(240, $corner['red']);
        self::assertSame(0, $corner['alpha']);
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusals(): iterable
    {
        yield 'pas une image' => ['text', 'Ce fichier n’est pas une photo reconnue : envoyez une photo JPEG, PNG ou WebP.'];
        yield 'GIF' => ['gif', 'Format non pris en charge : envoyez une photo JPEG, PNG ou WebP.'];
        yield 'trop petite' => ['small', 'Photo trop petite : 760 × 760 px au minimum.'];
        yield 'démesurée' => ['huge', 'Photo trop grande pour être traitée : réduisez-la à 4000 px de côté au plus.'];
    }

    #[DataProvider('refusals')]
    public function test_unsuitable_files_are_refused_before_decoding(string $case, string $message): void
    {
        $path = match ($case) {
            'text' => $this->images->text('script'),
            'gif' => $this->images->gif('anime'),
            'small' => $this->images->jpeg('mini', 700, 1000),
            'huge' => $this->images->hugePngHeader('bombe', 60000, 60000),
        };

        $this->expectException(PhotoRejected::class);
        $this->expectExceptionMessage($message);
        $this->processor->process($path, PhotoKind::Pizza);
    }

    public function test_a_portrait_photo_is_refused_for_the_landscape_special(): void
    {
        $this->expectException(PhotoRejected::class);
        $this->expectExceptionMessage('Photo trop petite : 1000 × 750 px au minimum, en paysage.');
        $this->processor->process($this->images->jpeg('portrait', 900, 1600), PhotoKind::Special);
    }
}
