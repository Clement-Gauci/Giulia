<?php
namespace App\Access\Domain;

/** Trop de demandes de code depuis cet appareil. */
final class TooManyCodeRequests extends \RuntimeException
{
    public function __construct(public readonly \DateTimeImmutable $retryAt)
    {
        parent::__construct('Trop de demandes de code.');
    }
}
