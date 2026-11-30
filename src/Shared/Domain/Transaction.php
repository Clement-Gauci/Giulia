<?php

namespace App\Shared\Domain;

/**
 * Tout ou rien : `run()` exécute le travail dans une transaction ; une
 * exception l'annule entièrement (et remonte telle quelle).
 */
interface Transaction
{
    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function run(callable $work): mixed;
}
