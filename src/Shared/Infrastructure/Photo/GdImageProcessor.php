<?php

namespace App\Shared\Infrastructure\Photo;

use App\Shared\Domain\Photo\ImageProcessorInterface;
use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoRejected;
use App\Shared\Domain\Photo\ProcessedPhoto;

/**
 * Traitement des photos avec GD (présent sur l'hébergement, sans dépendance).
 *
 * Règle : on ne refuse pas un envoi pour son poids ou sa taille. Seuls sont
 * refusés un format non pris en charge, un fichier abîmé, ou une image que la
 * mémoire de l'hébergement ne peut vraiment pas ouvrir. Une photo trop petite
 * est acceptée, sans agrandissement, avec un avertissement.
 *
 * L'en-tête est lu d'abord (getimagesize) : format et mémoire nécessaire sont
 * connus avant tout décodage. GD ne sait pas décoder en sous-échantillonnant :
 * pour limiter la mémoire de crête, l'image décodée est aussitôt réduite (côté
 * long ≤ 2 × la cible), puis libérée avant toute rotation. Le réencodage retire
 * toutes les métadonnées (EXIF, GPS…), après avoir appliqué l'orientation.
 */
final class GdImageProcessor implements ImageProcessorInterface
{
    /** Octets par pixel d'une image GD en couleurs vraies, marge comprise (mesuré). */
    private const BYTES_PER_PIXEL = 5;
    /** Plafond absolu : au-delà, c'est une image piégée, pas une photo (capteurs de 200 Mpx compris). */
    public const MAX_PIXELS = 250_000_000;
    /** On peut demander plus de mémoire à PHP, jamais au-delà. */
    private const MEMORY_CEILING = 1024 ** 3;
    private const QUALITIES = [82, 76, 70, 64, 58, 52, 46, 40, 34, 28];

    public function process(string $path, PhotoKind $kind): ProcessedPhoto
    {
        [$type, $width, $height] = $this->inspect($path);
        [$mainW, $mainH] = $kind->main();

        $image = $this->decodeReduced($path, $type, $width, $height, 2 * max($mainW, $mainH));
        $image = $this->orient($image, $path, $type);

        // Pas d'agrandissement : une photo plus petite que le cadre garde sa taille.
        $lowResolution = imagesx($image) < $mainW || imagesy($image) < $mainH;
        $main = $this->cover($image, $mainW, $mainH);
        unset($image);
        $small = $kind->small() === null ? null : $this->cover($main, ...$kind->small());
        $blur = $this->cover($main, ...$kind->blur());

        return new ProcessedPhoto(
            $this->encode($main, 'webp', $kind->maxMainBytes()),
            $small === null ? null : $this->encode($small, 'webp', $kind->maxSmallBytes()),
            $this->encode($blur, 'jpeg', $kind->maxBlurBytes()),
            $lowResolution,
        );
    }

    /**
     * Contrôles sur l'en-tête seul.
     *
     * @return array{int, int, int} type, largeur, hauteur
     */
    private function inspect(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new PhotoRejected('La photo n’a pas pu être lue : renvoyez-la.');
        }

        $info = @getimagesize($path);
        if ($info === false) {
            throw new PhotoRejected('Ce fichier n’est pas une photo reconnue : envoyez une photo JPEG, PNG ou WebP.');
        }
        [$width, $height, $type] = $info;
        if (!in_array($type, [\IMAGETYPE_JPEG, \IMAGETYPE_PNG, \IMAGETYPE_WEBP], true)) {
            throw new PhotoRejected('Format non pris en charge : envoyez une photo JPEG, PNG ou WebP.');
        }
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS || !$this->reserveMemory($width * $height)) {
            throw new PhotoRejected('Photo trop grande pour être ouverte sur l’hébergement : enregistrez-la en plus petit (4000 px de côté suffisent).');
        }

        return [$type, $width, $height];
    }

    /** Vérifie que l'image décodée tient en mémoire ; à défaut, demande plus à PHP si c'est permis. */
    private function reserveMemory(int $pixels): bool
    {
        $needed = memory_get_usage() + $pixels * self::BYTES_PER_PIXEL + 32 * 1024 ** 2;
        $limit = self::bytes((string) ini_get('memory_limit'));
        if ($limit < 0 || $needed <= $limit) {
            return true;
        }
        if ($needed > self::MEMORY_CEILING) {
            return false;
        }

        return @ini_set('memory_limit', (string) $needed) !== false && self::bytes((string) ini_get('memory_limit')) >= $needed;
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

    /**
     * Décode, puis réduit aussitôt (côté long ≤ `$maxSide`) sur fond blanc :
     * la transparence est aplatie au passage et l'original libéré.
     */
    private function decodeReduced(string $path, int $type, int $width, int $height, int $maxSide): \GdImage
    {
        $decoded = match ($type) {
            \IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            \IMAGETYPE_PNG => @imagecreatefrompng($path),
            \IMAGETYPE_WEBP => @imagecreatefromwebp($path),
        };
        if (!$decoded instanceof \GdImage) {
            throw new PhotoRejected('La photo est abîmée et ne peut pas être lue : renvoyez-la.');
        }

        $scale = min(1, $maxSide / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        $reduced = imagecreatetruecolor($w, $h);
        imagefill($reduced, 0, 0, imagecolorallocate($reduced, 255, 255, 255));
        imagecopyresampled($reduced, $decoded, 0, 0, 0, 0, $w, $h, imagesx($decoded), imagesy($decoded));
        unset($decoded);

        return $reduced;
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

    /**
     * Recadrage centré au format voulu, puis réduction ; jamais d'agrandissement :
     * une source trop petite donne une image plus petite que la cible, au même format.
     */
    private function cover(\GdImage $source, int $width, int $height): \GdImage
    {
        $sw = imagesx($source);
        $sh = imagesy($source);
        $scale = max($width / $sw, $height / $sh);
        $cropW = min($sw, (int) round($width / $scale));
        $cropH = min($sh, (int) round($height / $scale));
        $outW = $scale > 1 ? $cropW : $width;
        $outH = $scale > 1 ? $cropH : $height;

        $target = imagecreatetruecolor($outW, $outH);
        imagecopyresampled($target, $source, 0, 0, intdiv($sw - $cropW, 2), intdiv($sh - $cropH, 2), $outW, $outH, $cropW, $cropH);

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

        // Même à la qualité la plus basse : on garde la photo, un peu au-dessus du plafond.
        return $data;
    }
}
