<?php
namespace App\Menu\Domain;

/** Port d'écriture de la pizza du moment (la lecture publique passe par SpecialRepositoryInterface). */
interface SpecialStoreInterface
{
    /**
     * Pour pré-remplir l'écran, active ou non ; null si aucune n'a jamais été
     * saisie. (`current()` est la lecture publique, qui ne voit que l'active.)
     */
    public function load(): ?SpecialSettings;

    /** Enregistre la pizza du moment ; sa photo n'est pas modifiée. */
    public function save(SpecialSettings $special, \DateTimeImmutable $at, string $by): void;
}
