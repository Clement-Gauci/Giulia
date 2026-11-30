<?php

namespace App\Opening\Application;

use App\Access\Domain\EmailAddress;
use App\Opening\Domain\ClosureRejected;
use App\Opening\Domain\SpecialDayNotFound;
use App\Opening\Domain\SpecialDayStoreInterface;
use App\Shared\Domain\Transaction;

/**
 * L'inverse : un jour spécial devient une fermeture, atomiquement (règles de
 * SaveClosure ; l'ancien jour spécial ne compte pas comme chevauchement ; en
 * cas de refus il est conservé). Sans motif saisi, le sien est repris.
 */
final readonly class ChangeSpecialDayToClosure
{
    public function __construct(
        private SpecialDayStoreInterface $specialDays,
        private SaveClosure $saveClosure,
        private Transaction $transaction,
    ) {}

    /**
     * @return int id de la fermeture créée
     *
     * @throws SpecialDayNotFound jour spécial supprimé entre-temps
     * @throws ClosureRejected    l'ancien jour spécial est alors conservé
     */
    public function __invoke(int $specialDayId, ClosureInput $input, EmailAddress $by): int
    {
        $day = $this->specialDays->find($specialDayId) ?? throw new SpecialDayNotFound();
        $replacement = new ClosureInput(null, $input->from, $input->until, $input->reason ?? $day->reason);

        return $this->transaction->run(function () use ($specialDayId, $replacement, $by): int {
            $this->specialDays->delete($specialDayId);

            return ($this->saveClosure)($replacement, $by);
        });
    }
}
