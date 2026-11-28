<?php
namespace App\Shared\Domain\Photo;

/** Les variantes encodées d'une photo, prêtes à écrire (WebP, et JPEG pour le flou). */
final readonly class ProcessedPhoto
{
    public function __construct(
        public string $main,
        public ?string $small,
        public string $blur,
    ) {}
}
