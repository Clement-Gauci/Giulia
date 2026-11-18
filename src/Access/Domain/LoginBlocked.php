<?php
namespace App\Access\Domain;

/** Trop de codes erronés : plus rien n'est accepté jusqu'à l'heure de reprise. */
final class LoginBlocked extends \RuntimeException
{
    public function __construct(public readonly \DateTimeImmutable $retryAt)
    {
        parent::__construct('Connexion temporairement bloquée.');
    }
}
