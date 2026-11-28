<?php
namespace App\Shared\Domain\Photo;

/** Les variantes encodées d'une photo, prêtes à écrire (WebP, et JPEG pour le flou). */
final readonly class ProcessedPhoto
{
    public function __construct(
        public string $main,
        public ?string $small,
        public string $blur,
        /** Source plus petite que le cadre : gardée telle quelle, sans agrandissement. */
        public bool $lowResolution = false,
    ) {}
}
