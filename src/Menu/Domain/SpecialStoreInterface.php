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

    /** Clé de la photo de la pizza du moment, null sans photo (ou sans pizza du moment). */
    public function photo(): ?string;

    /** Change ou retire (null) la photo ; sans effet tant qu'aucune pizza du moment n'est enregistrée. */
    public function setPhoto(?string $photo, \DateTimeImmutable $at, string $by): void;
}
