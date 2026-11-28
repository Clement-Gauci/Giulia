<?php
namespace App\Shared\Domain\Photo;

interface ImageProcessorInterface
{
    /**
     * Contrôle la photo AVANT de la décoder, la redresse (orientation EXIF),
     * la recadre au format du profil, retire toutes ses métadonnées et produit
     * les variantes sous leurs plafonds de poids.
     *
     * @throws PhotoRejected
     */
    public function process(string $path, PhotoKind $kind): ProcessedPhoto;
}
