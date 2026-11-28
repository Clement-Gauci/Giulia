<?php
namespace App\Opening\Domain;

final class InvalidClosurePeriod extends ClosureRejected
{
    public function __construct()
    {
        parent::__construct('La date de fin doit être le même jour que la date de début, ou après.');
    }
}
