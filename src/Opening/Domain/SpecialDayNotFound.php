<?php

namespace App\Opening\Domain;

final class SpecialDayNotFound extends SpecialDayRejected
{
    public function __construct()
    {
        parent::__construct('Ce jour spécial n’existe plus.');
    }
}
