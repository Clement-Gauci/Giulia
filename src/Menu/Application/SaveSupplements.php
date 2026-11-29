<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\SupplementLine;
use App\Menu\Domain\SupplementsRejected;
use App\Menu\Domain\SupplementStoreInterface;
use App\Shared\Domain\Clock;

/**
 * Enregistre la liste ordonnée des suppléments, d'un bloc (30 au plus, noms
 * uniques). Une liste vide est permise : la fiche pizza n'affiche alors pas
 * la section.
 */
final readonly class SaveSupplements
{
    public const MAX_SUPPLEMENTS = 30;

    public function __construct(
        private SupplementStoreInterface $supplements,
        private Clock $clock,
    ) {}

    /**
     * @param list<SupplementInput> $lines dans l'ordre d'affichage
     *
     * @throws SupplementsRejected
     */
    public function __invoke(array $lines, EmailAddress $by): void
    {
        if (count($lines) > self::MAX_SUPPLEMENTS) {
            throw new SupplementsRejected(sprintf('%d suppléments au maximum.', self::MAX_SUPPLEMENTS));
        }

        $parsed = [];
        $names = [];
        foreach (array_values($lines) as $line) {
            $supplement = new SupplementLine($line->name, $line->priceCents, $line->detail);
            $key = mb_strtolower($supplement->name);
            if (isset($names[$key])) {
                throw new SupplementsRejected(sprintf('« %s » figure deux fois dans la liste.', $supplement->name));
            }
            $names[$key] = true;
            $parsed[] = $supplement;
        }

        $this->supplements->replace($parsed, $this->clock->now(), $by->value);
    }
}
