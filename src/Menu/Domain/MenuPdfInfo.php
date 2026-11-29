<?php
namespace App\Menu\Domain;

/** La carte PDF en ligne, pour l'écran. */
final readonly class MenuPdfInfo
{
    public function __construct(
        public bool $exists,
        public int $bytes,
        public ?\DateTimeImmutable $updatedAt,
        public ?string $updatedBy,
        /** Nom du fichier envoyé (« menu.pdf » pour la carte d'origine). */
        public string $name = 'menu.pdf',
    ) {}
}
