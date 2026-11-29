<?php
namespace App\Opening\Application;

use App\Access\Domain\EmailAddress;
use App\Opening\Domain\Closure;
use App\Opening\Domain\ClosureInThePast;
use App\Opening\Domain\ClosureNotFound;
use App\Opening\Domain\ClosureOverlaps;
use App\Opening\Domain\ClosurePeriodHasSpecialDay;
use App\Opening\Domain\ClosureStoreInterface;
use App\Opening\Domain\InvalidClosurePeriod;
use App\Opening\Domain\InvalidClosureReason;
use App\Opening\Domain\SpecialDayStoreInterface;
use App\Opening\Domain\TooManyClosures;
use App\Shared\Domain\Clock;

/**
 * Crée ou modifie une fermeture exceptionnelle.
 *
 * Une fermeture en cours reste modifiable (la prolonger, la raccourcir), mais
 * sa fin ne peut pas être antérieure à aujourd'hui. Deux fermetures ne se
 * chevauchent ni ne se touchent : accolées, elles n'en font qu'une, à
 * prolonger.
 */
final readonly class SaveClosure
{
    public function __construct(
        private ClosureStoreInterface $closures,
        private Clock $clock,
        private ?SpecialDayStoreInterface $specialDays = null,
    ) {}

    /**
     * @throws InvalidClosurePeriod
     * @throws InvalidClosureReason
     * @throws ClosureInThePast
     * @throws ClosureNotFound      modification d'une fermeture supprimée entre-temps
     * @throws ClosureOverlaps
     * @throws ClosurePeriodHasSpecialDay
     * @throws TooManyClosures
     */
    public function __invoke(ClosureInput $input, EmailAddress $by): int
    {
        $closure = new Closure($input->id, $input->from, $input->until, $input->reason);
        $now = $this->clock->now();

        if ($closure->endsBefore($now)) {
            throw new ClosureInThePast();
        }
        if ($closure->id !== null && $this->closures->find($closure->id) === null) {
            throw new ClosureNotFound();
        }

        $upcoming = 0;
        foreach ($this->closures->all() as $other) {
            if ($other->id === $closure->id) {
                continue;
            }
            if ($closure->overlaps($other) || $closure->touches($other)) {
                throw new ClosureOverlaps($other, adjacent: !$closure->overlaps($other));
            }
            if (!$other->endsBefore($now)) {
                ++$upcoming;
            }
        }
        foreach ($this->specialDays?->all() ?? [] as $special) {
            if ($special->overlapsPeriod($closure->from, $closure->until)) {
                throw new ClosurePeriodHasSpecialDay($special);
            }
        }
        if ($upcoming >= Closure::MAX_UPCOMING) {
            throw new TooManyClosures();
        }

        return $this->closures->save($closure, $now, $by->value);
    }
}
