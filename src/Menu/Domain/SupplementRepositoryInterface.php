<?php

namespace App\Menu\Domain;

interface SupplementRepositoryInterface
{
    /** @return Supplement[] dans l'ordre d'affichage */
    public function all(): array;
}
