<?php
namespace App\Opening\Domain;

/**
 * Chevauchement, ou fermeture accolée à une autre : deux fermetures qui se
 * suivent sans jour ouvert entre elles n'en font qu'une, à prolonger.
 */
final class ClosureOverlaps extends ClosureRejected
{
    public function __construct(public readonly Closure $existing, bool $adjacent)
    {
        parent::__construct($adjacent
            ? sprintf('Cette fermeture touche celle %s : prolongez plutôt celle-ci.', $existing->periodLabel())
            : sprintf('Cette fermeture chevauche celle %s.', $existing->periodLabel()));
    }
}
