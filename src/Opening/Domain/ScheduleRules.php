<?php
namespace App\Opening\Domain;

use App\Shared\Domain\Weekday;

/**
 * Construit une semaine d'horaires valide à partir de la saisie : créneaux
 * dans la journée (pas de passage minuit), de 30 minutes au moins, sans
 * chevauchement, 4 au plus par jour ; un jour ouvert a au moins un créneau.
 */
final class ScheduleRules
{
    public const MIN_SLOT_MINUTES = 30;
    public const MAX_SLOTS_PER_DAY = 4;

    /**
     * @param array<int, array{open: bool, slots: list<array{string, string}>}> $days indexé par Weekday::value,
     *                                                                                 créneaux « HH:MM »
     *
     * @throws ScheduleRejected
     */
    public static function build(array $days): WeeklySchedule
    {
        $ranges = [];
        foreach (Weekday::cases() as $day) {
            $input = $days[$day->value] ?? ['open' => false, 'slots' => []];
            if (!$input['open']) {
                $ranges[$day->value] = [];
                continue;
            }
            $label = $day->label();
            $slots = $input['slots'];
            if ($slots === []) {
                throw new ScheduleRejected(sprintf('%s est ouvert : ajoutez au moins un créneau, ou fermez ce jour.', $label));
            }
            if (count($slots) > self::MAX_SLOTS_PER_DAY) {
                throw new ScheduleRejected(sprintf('%s : %d créneaux au maximum.', $label, self::MAX_SLOTS_PER_DAY));
            }

            $ranges[$day->value] = self::ranges($slots, $label);
        }

        return new WeeklySchedule($ranges);
    }

    /**
     * Créneaux d'un jour (1 à 4, ≥ 30 min, sans chevauchement, « 00:00 » en fin = minuit).
     *
     * @param list<array{string, string}> $slots créneaux « HH:MM »
     *
     * @return list<TimeRange> triés
     *
     * @throws ScheduleRejected
     */
    public static function ranges(array $slots, string $label): array
    {
        if ($slots === []) {
            throw new ScheduleRejected(sprintf('%s : ajoutez au moins un créneau.', $label));
        }
        if (count($slots) > self::MAX_SLOTS_PER_DAY) {
            throw new ScheduleRejected(sprintf('%s : %d créneaux au maximum.', $label, self::MAX_SLOTS_PER_DAY));
        }
        $dayRanges = [];
        foreach ($slots as [$opens, $closes]) {
            $open = self::minutes($opens, $label);
            $close = self::minutes($closes, $label);
            if ($close === 0) {
                $close = 1440; // « 00:00 » en fin de créneau : minuit
            }
            if ($close <= $open) {
                throw new ScheduleRejected(sprintf('%s : le créneau %s – %s doit finir après son début, avant minuit.', $label, $opens, $closes));
            }
            if ($close - $open < self::MIN_SLOT_MINUTES) {
                throw new ScheduleRejected(sprintf('%s : le créneau %s – %s dure moins de %d minutes.', $label, $opens, $closes, self::MIN_SLOT_MINUTES));
            }
            $dayRanges[] = TimeRange::fromMinutes($open, $close);
        }
        usort($dayRanges, static fn (TimeRange $a, TimeRange $b) => $a->openMinute() <=> $b->openMinute());
        for ($i = 1; $i < count($dayRanges); ++$i) {
            if ($dayRanges[$i]->openMinute() < $dayRanges[$i - 1]->closeMinute()) {
                throw new ScheduleRejected(sprintf('%s : les créneaux %s – %s et %s – %s se chevauchent.', $label,
                    $dayRanges[$i - 1]->openLabel(), $dayRanges[$i - 1]->closeLabel(), $dayRanges[$i]->openLabel(), $dayRanges[$i]->closeLabel()));
            }
        }

        return $dayRanges;
    }

    private static function minutes(string $time, string $day): int
    {
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($time), $m) !== 1) {
            throw new ScheduleRejected(sprintf('%s : « %s » n’est pas une heure valide (HH:MM).', $day, $time));
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }
}
