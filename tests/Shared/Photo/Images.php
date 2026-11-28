<?php
namespace App\Tests\Shared\Photo;

/** Fabrique d'images de test, écrites dans un dossier temporaire. */
final class Images
{
    public function __construct(public readonly string $dir)
    {
        @mkdir($dir, 0777, true);
    }

    /** Photo « réaliste » (dégradés), moitié gauche rouge, moitié droite bleue. */
    public function jpeg(string $name, int $width, int $height, ?int $orientation = null): string
    {
        $im = imagecreatetruecolor($width, $height);
        for ($x = 0; $x < $width; $x += 4) {
            $shade = (int) (200 * $x / $width);
            $color = $x < $width / 2 ? imagecolorallocate($im, 220, 40 + $shade / 4, 30) : imagecolorallocate($im, 30, 40 + $shade / 4, 220);
            imagefilledrectangle($im, $x, 0, $x + 3, $height, $color);
        }
        ob_start();
        imagejpeg($im, null, 90);
        $jpeg = (string) ob_get_clean();

        $path = "$this->dir/$name.jpg";
        file_put_contents($path, $orientation === null ? $jpeg : self::withExif($jpeg, $orientation));

        return $path;
    }

    public function png(string $name, int $width, int $height, bool $transparent = false): string
    {
        $im = imagecreatetruecolor($width, $height);
        if ($transparent) {
            imagesavealpha($im, true);
            imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
            imagefilledellipse($im, intdiv($width, 2), intdiv($height, 2), $width - 20, $height - 20, imagecolorallocate($im, 200, 90, 40));
        }
        $path = "$this->dir/$name.png";
        imagepng($im, $path);

        return $path;
    }

    public function gif(string $name): string
    {
        $path = "$this->dir/$name.gif";
        imagegif(imagecreatetruecolor(800, 800), $path);

        return $path;
    }

    /** Un en-tête PNG annonçant une image démesurée, sans aucune donnée derrière. */
    public function hugePngHeader(string $name, int $width, int $height): string
    {
        $ihdr = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
        $chunk = pack('N', strlen($ihdr)) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr));
        $path = "$this->dir/$name.png";
        file_put_contents($path, "\x89PNG\r\n\x1a\n" . $chunk);

        return $path;
    }

    public function text(string $name): string
    {
        $path = "$this->dir/$name.jpg";
        file_put_contents($path, "<?php echo 'pas une photo';");

        return $path;
    }

    /** Insère un segment APP1/Exif minimal : orientation et un champ « appareil » repérable. */
    private static function withExif(string $jpeg, int $orientation): string
    {
        $make = "TestCamGPS\0";
        // TIFF petit-boutiste : en-tête, puis un IFD de deux entrées (Make, Orientation).
        $ifdOffset = 8;
        $dataOffset = $ifdOffset + 2 + 2 * 12 + 4;
        $tiff = "II*\0" . pack('V', $ifdOffset)
            . pack('v', 2)
            . pack('vvVV', 0x010F, 2, strlen($make), $dataOffset)
            . pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            . pack('V', 0)
            . $make;
        $app1 = "Exif\0\0" . $tiff;
        $segment = "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1;

        return substr($jpeg, 0, 2) . $segment . substr($jpeg, 2);
    }
}
