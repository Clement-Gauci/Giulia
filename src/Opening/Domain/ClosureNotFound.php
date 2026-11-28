<?php
namespace App\Opening\Domain;

final class ClosureNotFound extends ClosureRejected
{
    public function __construct()
    {
        parent::__construct('Cette fermeture n’existe plus.');
    }
}
