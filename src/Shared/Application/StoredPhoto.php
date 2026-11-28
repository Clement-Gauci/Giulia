<?php
namespace App\Shared\Application;

/** Résultat d'un envoi de photo : la clé à enregistrer, et un avertissement éventuel à afficher. */
final readonly class StoredPhoto
{
    public const LOW_RESOLUTION = 'Photo de faible résolution, elle pourrait paraître floue.';

    public function __construct(
        public string $key,
        public ?string $warning = null,
    ) {}
}
