<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\SpecialRejected;
use App\Menu\Domain\SpecialSettings;
use App\Menu\Domain\SpecialStoreInterface;
use App\Shared\Domain\Clock;

/**
 * Enregistre la pizza du moment (une seule). Inactive, elle reste en
 * brouillon et l'accueil montre la pizza signature à la place.
 */
final readonly class SaveMonthlySpecial
{
    public function __construct(
        private SpecialStoreInterface $specials,
        private Clock $clock,
    ) {}

    /** @throws SpecialRejected */
    public function __invoke(MonthlySpecialInput $input, EmailAddress $by): void
    {
        $this->specials->save(
            new SpecialSettings($input->active, $input->name, $input->priceCents, $input->period, $input->pitch, $input->ingredients, $input->tags),
            $this->clock->now(),
            $by->value,
        );
    }
}
