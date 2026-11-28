<?php
namespace App\Shared\Domain\Photo;

interface ImageProcessorInterface
{
    /**
     * Lit l'en-tête AVANT de décoder, redresse la photo (orientation EXIF), la
     * recadre au format du profil sans jamais l'agrandir, retire toutes ses
     * métadonnées et produit les variantes sous leurs plafonds de poids.
     * Refuse seulement un format non pris en charge, un fichier abîmé ou une
     * image que la mémoire ne peut pas ouvrir.
     *
     * @throws PhotoRejected
     */
    public function process(string $path, PhotoKind $kind): ProcessedPhoto;
}
