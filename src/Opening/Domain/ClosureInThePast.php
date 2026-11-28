<?php
namespace App\Opening\Domain;

final class ClosureInThePast extends ClosureRejected
{
    public function __construct()
    {
        parent::__construct('Cette fermeture est déjà terminée.');
    }
}
