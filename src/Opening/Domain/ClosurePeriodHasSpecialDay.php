<?php

namespace App\Opening\Domain;

/** La fermeture recouvre un jour spécial : refus clair (les deux ne se chevauchent jamais). */
final class ClosurePeriodHasSpecialDay extends ClosureRejected
{
    public function __construct(public readonly SpecialDay $existing)
    {
        parent::__construct(sprintf('Ces dates comprennent le jour spécial %s : supprimez-le d’abord, ou choisissez d’autres dates.', $existing->periodLabel()));
    }
}
