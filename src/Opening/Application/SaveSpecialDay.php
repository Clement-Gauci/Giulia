<?php

namespace App\Opening\Application;

use App\Access\Domain\EmailAddress;
use App\Opening\Domain\ClosureStoreInterface;
use App\Opening\Domain\ScheduleRejected;
use App\Opening\Domain\ScheduleRules;
use App\Opening\Domain\SpecialDay;
use App\Opening\Domain\SpecialDayNotFound;
use App\Opening\Domain\SpecialDayRejected;
use App\Opening\Domain\SpecialDayStoreInterface;
use App\Shared\Domain\Clock;

/**
 * Crée ou modifie un jour spécial. Ses créneaux remplacent l'horaire habituel
 * de ces dates (mêmes règles que l'horaire de la semaine) ; il ne chevauche
 * ni un autre jour spécial ni une fermeture.
 */
final readonly class SaveSpecialDay
{
    public function __construct(
        private SpecialDayStoreInterface $specialDays,
        private ClosureStoreInterface $closures,
        private Clock $clock,
    ) {}

    /** @throws SpecialDayRejected (dont SpecialDayNotFound) */
    public function __invoke(SpecialDayInput $input, EmailAddress $by): int
    {
        try {
            $ranges = ScheduleRules::ranges($input->slots, 'Ce jour spécial');
        } catch (ScheduleRejected $e) {
            throw new SpecialDayRejected($e->getMessage(), previous: $e);
        }
        $day = new SpecialDay($input->id, $input->from, $input->until, $ranges, $input->reason);
        $now = $this->clock->now();

        if ($day->endsBefore($now)) {
            throw new SpecialDayRejected('Ce jour spécial est déjà passé : choisissez une date à venir.');
        }
        if ($day->id !== null && $this->specialDays->find($day->id) === null) {
            throw new SpecialDayNotFound();
        }

        $upcoming = 0;
        foreach ($this->specialDays->all() as $other) {
            if ($other->id === $day->id) {
                continue;
            }
            if ($day->overlapsPeriod($other->from, $other->until)) {
                throw new SpecialDayRejected(sprintf('Ce jour spécial chevauche celui %s.', $other->periodLabel()));
            }
            if (!$other->endsBefore($now)) {
                ++$upcoming;
            }
        }
        foreach ($this->closures->all() as $closure) {
            if ($day->overlapsPeriod($closure->from, $closure->until)) {
                throw new SpecialDayRejected(sprintf('Ces dates tombent pendant la fermeture %s : modifiez la fermeture, ou choisissez d’autres dates.', $closure->periodLabel()));
            }
        }
        if ($upcoming >= SpecialDay::MAX_UPCOMING) {
            throw new SpecialDayRejected(sprintf('%d jours spéciaux à venir au maximum : supprimez-en un avant d’en ajouter un autre.', SpecialDay::MAX_UPCOMING));
        }

        return $this->specialDays->save($day, $now, $by->value);
    }
}
