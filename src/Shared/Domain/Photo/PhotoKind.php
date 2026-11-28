<?php
namespace App\Shared\Domain\Photo;

/**
 * Profils de photo : dimensions des variantes et plafonds de poids, qui
 * garantissent le budget disque (README). Le dossier est aussi le nom du
 * sous-dossier de public/media/ et de assets/images/.
 */
enum PhotoKind: string
{
    /** Pizza de la carte : carré 760 (fiche), 380 (vignettes) et halo flou. */
    case Pizza = 'pizzas';
    /** Pizza du moment : 4:3 1000×750 (accueil) et halo flou. */
    case Special = 'specials';

    /** @return array{int, int} largeur, hauteur de l'image principale */
    public function main(): array
    {
        return match ($this) {
            self::Pizza => [760, 760],
            self::Special => [1000, 750],
        };
    }

    /** @return array{int, int}|null petite variante (vignettes), si le profil en a une */
    public function small(): ?array
    {
        return match ($this) {
            self::Pizza => [380, 380],
            self::Special => null,
        };
    }

    /** @return array{int, int} halo flou */
    public function blur(): array
    {
        return match ($this) {
            self::Pizza => [48, 48],
            self::Special => [48, 36],
        };
    }

    /** Plafonds en octets : principale, petite, flou. */
    public function maxMainBytes(): int
    {
        return match ($this) {
            self::Pizza => 100 * 1024,
            self::Special => 140 * 1024,
        };
    }

    public function maxSmallBytes(): int
    {
        return 32 * 1024;
    }

    public function maxBlurBytes(): int
    {
        return 4 * 1024;
    }
}
