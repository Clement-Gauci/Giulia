<?php

namespace App\Opening\Application;

use App\Access\Domain\EmailAddress;
use App\Opening\Domain\ClosureNotFound;
use App\Opening\Domain\ClosureStoreInterface;
use App\Opening\Domain\SpecialDayRejected;
use App\Shared\Domain\Transaction;

/**
 * « Fermé le 25 » devient « ouvert le soir » d'un seul geste : la fermeture
 * est remplacée par un jour spécial, atomiquement. Le jour spécial passe
 * toutes les règles de SaveSpecialDay ; l'ancienne fermeture, supprimée
 * d'abord, ne compte pas comme chevauchement. En cas de refus, rien ne
 * change (la fermeture reste). Sans motif saisi, celui de la fermeture est
 * repris.
 */
final readonly class ChangeClosureToSpecialDay
{
    public function __construct(
        private ClosureStoreInterface $closures,
        private SaveSpecialDay $saveSpecialDay,
        private Transaction $transaction,
    ) {}

    /**
     * @return int id du jour spécial créé
     *
     * @throws ClosureNotFound    fermeture supprimée entre-temps
     * @throws SpecialDayRejected l'ancienne fermeture est alors conservée
     */
    public function __invoke(int $closureId, SpecialDayInput $input, EmailAddress $by): int
    {
        $closure = $this->closures->find($closureId) ?? throw new ClosureNotFound();
        $replacement = new SpecialDayInput(null, $input->from, $input->until, $input->slots, $input->reason ?? $closure->reason);

        return $this->transaction->run(function () use ($closureId, $replacement, $by): int {
            $this->closures->delete($closureId);

            return ($this->saveSpecialDay)($replacement, $by);
        });
    }
}
