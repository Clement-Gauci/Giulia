<?php
namespace App\Opening\Domain;

final class InvalidClosureReason extends ClosureRejected
{
    public function __construct()
    {
        parent::__construct(sprintf('Le motif ne peut pas dépasser %d caractères.', Closure::REASON_MAX_LENGTH));
    }
}
