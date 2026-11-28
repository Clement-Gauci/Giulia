<?php

namespace App\Shared\Infrastructure\Photo;

use App\Shared\Domain\Photo\ImageProcessorInterface;
use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoRejected;
use App\Shared\Domain\Photo\ProcessedPhoto;

/**
 * Traitement des photos avec GD (présent sur l'hébergement, sans dépendance).
 *
 * Tout est contrôlé AVANT le décodage (getimagesize ne lit que l'en-tête) :
 * format, dimensions et mémoire nécessaire. Une image piégée ou démesurée est
 * refusée sans être chargée. Le réencodage retire toutes les métadonnées
 * (EXIF, GPS…), après avoir appliqué l'orientation de l'appareil photo.
 */
final class GdImageProcessor implements ImageProcessorInterface
{
    public const MAX_FILE_BYTES = 20 * 1024 * 1024;
    /** 25 mégapixels : au-delà, GD dépasserait la mémoire d'un hébergement mutualisé. */
    public const MAX_PIXELS = 25_000_000;
    private const QUALITIES = [82, 76, 70, 64, 58, 52, 46, 40, 34, 28];

    public function process(string $path, PhotoKind $kind): ProcessedPhoto
    {
        $type = $this->inspect($path);
        $image = $this->decode($path, $type);

        try {
            $image = $this->orient($image, $path, $type);
            [$mainW, $mainH] = $kind->main();
            // Après l'orientation : une photo en portrait ne remplit pas un cadre en paysage.
            if (imagesx($image) < $mainW || imagesy($image) < $mainH) {
                throw new PhotoRejected($mainW === $mainH
                    ? sprintf('Photo trop petite : %d × %d px au minimum.', $mainW, $mainH)
                    : sprintf('Photo trop petite : %d × %d px au minimum, en paysage.', $mainW, $mainH));
            }
            $main = $this->cover($image, $mainW, $mainH);
            $small = $kind->small() === null ? null : $this->cover($main, ...$kind->small());
            $blur = $this->cover($main, ...$kind->blur());

            return new ProcessedPhoto(
                $this->encode($main, 'webp', $kind->maxMainBytes()),
                $small === null ? null : $this->encode($small, 'webp', $kind->maxSmallBytes()),
                $this->encode($blur, 'jpeg', $kind->maxBlurBytes()),
            );
        } finally {
            unset($image);
        }
    }

    /** Contrôles sur l'en-tête seul ; renvoie le type d'image. */
    private function inspect(string $path): int
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new PhotoRejected('La photo n’a pas pu être lue : renvoyez-la.');
        }
        if (filesize($path) > self::MAX_FILE_BYTES) {
            throw new PhotoRejected('Photo trop lourde : 20 Mo au maximum.');
        }

        $info = @getimagesize($path);
        if ($info === false) {
            throw new PhotoRejected('Ce fichier n’est pas une photo reconnue : envoyez une photo JPEG, PNG ou WebP.');
        }
        [$width, $height, $type] = $info;
        if (!in_array($type, [\IMAGETYPE_JPEG, \IMAGETYPE_PNG, \IMAGETYPE_WEBP], true)) {
            throw new PhotoRejected('Format non pris en charge : envoyez une photo JPEG, PNG ou WebP.');
        }
        if ($width * $height > self::MAX_PIXELS || !$this->fitsInMemory($width, $height)) {
            throw new PhotoRejected('Photo trop grande pour être traitée : réduisez-la à 4000 px de côté au plus.');
        }

        return $type;
    }

    private function fitsInMemory(int $width, int $height): bool
    {
        $limit = self::bytes((string) ini_get('memory_limit'));
        if ($limit <= 0) {
            return true;
        }
        // Image décodée (4 octets par pixel) + copie de travail + marge.
        $needed = (int) ($width * $height * 4 * 2.2);

        return memory_get_usage() + $needed < $limit;
    }

    private static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function decode(string $path, int $type): \GdImage
    {
        $image = match ($type) {
            \IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            \IMAGETYPE_PNG => @imagecreatefrompng($path),
            \IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };
        if (!$image instanceof \GdImage) {
            throw new PhotoRejected('La photo est abîmée et ne peut pas être lue : renvoyez-la.');
        }

        // Transparence (PNG, WebP) aplatie sur fond blanc : le JPEG du flou n'en a pas.
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $flat;
    }

    /** Applique l'orientation EXIF de l'appareil photo (JPEG uniquement). */
    private function orient(\GdImage $image, string $path, int $type): \GdImage
    {
        if ($type !== \IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? \IMG_FLIP_VERTICAL : \IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    /** Recadrage centré au format voulu, puis redimensionnement. */
    private function cover(\GdImage $source, int $width, int $height): \GdImage
    {
        $sw = imagesx($source);
        $sh = imagesy($source);
        $scale = max($width / $sw, $height / $sh);
        $cropW = (int) round($width / $scale);
        $cropH = (int) round($height / $scale);

        $target = imagecreatetruecolor($width, $height);
        imagecopyresampled($target, $source, 0, 0, intdiv($sw - $cropW, 2), intdiv($sh - $cropH, 2), $width, $height, $cropW, $cropH);

        return $target;
    }

    /** Encode sous le plafond de poids, en baissant la qualité si besoin. */
    private function encode(\GdImage $image, string $format, int $maxBytes): string
    {
        $data = '';
        foreach (self::QUALITIES as $quality) {
            ob_start();
            $format === 'webp' ? imagewebp($image, null, $quality) : imagejpeg($image, null, $quality);
            $data = (string) ob_get_clean();
            if (strlen($data) <= $maxBytes) {
                return $data;
            }
        }

        throw new PhotoRejected('Cette photo ne peut pas être allégée sous le poids prévu : essayez-en une autre.');
    }
}
