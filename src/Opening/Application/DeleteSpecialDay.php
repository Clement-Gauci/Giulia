<?php

namespace App\Opening\Application;

use App\Access\Domain\EmailAddress;
use App\Opening\Domain\SpecialDayNotFound;
use App\Opening\Domain\SpecialDayStoreInterface;

/** Supprime un jour spécial : ces dates reprennent l'horaire habituel. */
final readonly class DeleteSpecialDay
{
    public function __construct(private SpecialDayStoreInterface $specialDays) {}

    /** @throws SpecialDayNotFound */
    public function __invoke(int $id, EmailAddress $by): void
    {
        if (!$this->specialDays->delete($id)) {
            throw new SpecialDayNotFound();
        }
    }
}
