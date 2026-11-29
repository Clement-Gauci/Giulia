<?php

namespace App\Opening\UI;

use App\Opening\Domain\SpecialDayCalendar;
use App\Opening\Domain\SpecialDayRepositoryInterface;
use App\Opening\Domain\ClosureRepositoryInterface;
use App\Opening\Domain\OpeningStatus;
use App\Opening\Domain\ScheduleRules;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Weekday;

/**
 * Écran Horaires (CNT-03) : lecture de la saisie (7 jours, créneaux « HH:MM »),
 * contrôles avec les messages de l'écran (créneau par créneau), et
 * récapitulatif « tel qu'affiché sur le site » calculé comme le site
 * (OpeningStatus, mêmes libellés d'heures).
 */
final readonly class HoursView
{
    private const SHORT = [1 => 'Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];

    public function __construct(
        private ClosureRepositoryInterface $closures,
        private Clock $clock,
        private ?SpecialDayRepositoryInterface $specialDays = null,
    ) {}

    /** @return list<array{value: int, label: string, open: bool, slots: list<array{string, string}>}> */
    public function days(WeeklySchedule $schedule): array
    {
        $days = [];
        foreach (Weekday::cases() as $day) {
            $slots = array_map(static fn (TimeRange $r) => [self::hm($r->openMinute()), self::hm($r->closeMinute())], $schedule->rangesFor($day));
            $days[] = ['value' => $day->value, 'label' => $day->label(), 'open' => $slots !== [], 'slots' => $slots];
        }

        return $days;
    }

    /**
     * Saisie du formulaire : days[1..7][open], days[n][slots][i][from|to] ;
     * un créneau aux deux champs vides est ignoré.
     *
     * @param array<mixed> $posted
     *
     * @return list<array{value: int, label: string, open: bool, slots: list<array{string, string}>}>
     */
    public function read(array $posted): array
    {
        $days = [];
        foreach (Weekday::cases() as $day) {
            $input = is_array($posted[$day->value] ?? null) ? $posted[$day->value] : [];
            $slots = [];
            foreach (is_array($input['slots'] ?? null) ? $input['slots'] : [] as $slot) {
                $from = trim((string) ($slot['from'] ?? ''));
                $to = trim((string) ($slot['to'] ?? ''));
                if ($from !== '' || $to !== '') {
                    $slots[] = [$from, $to];
                }
            }
            $days[] = ['value' => $day->value, 'label' => $day->label(), 'open' => (bool) ($input['open'] ?? false), 'slots' => array_slice($slots, 0, ScheduleRules::MAX_SLOTS_PER_DAY)];
        }

        return $days;
    }

    /**
     * Contrôles de l'écran, avec le créneau en cause (le métier revérifie).
     *
     * @param list<array{value: int, label: string, open: bool, slots: list<array{string, string}>}> $days
     *
     * @return array<int, array{message: string, slot: ?int}> par jour
     */
    public function errors(array $days): array
    {
        $errors = [];
        foreach ($days as $day) {
            if (!$day['open']) {
                continue;
            }
            if ($day['slots'] === []) {
                $errors[$day['value']] = ['message' => 'Ajoutez un créneau ou fermez ce jour.', 'slot' => null];
                continue;
            }
            $ranges = [];
            foreach ($day['slots'] as $i => [$from, $to]) {
                $open = self::minutes($from);
                $close = self::minutes($to);
                if ($open === null || $close === null) {
                    $errors[$day['value']] = ['message' => 'Indiquez l’ouverture et la fermeture, au format 18:00.', 'slot' => $i];
                    continue 2;
                }
                $close = $close === 0 ? 1440 : $close;
                if ($close <= $open) {
                    $errors[$day['value']] = ['message' => 'La fermeture doit être après l’ouverture.', 'slot' => $i];
                    continue 2;
                }
                if ($close - $open < ScheduleRules::MIN_SLOT_MINUTES) {
                    $errors[$day['value']] = ['message' => sprintf('Un créneau dure au moins %d minutes.', ScheduleRules::MIN_SLOT_MINUTES), 'slot' => $i];
                    continue 2;
                }
                foreach ($ranges as $j => [$o, $c]) {
                    if ($open < $c && $o < $close) {
                        $errors[$day['value']] = [
                            'message' => sprintf('Ce créneau chevauche celui de %s – %s. Décalez son début après %s.', self::hm($o), self::hm($c), self::hm($c)),
                            'slot' => $i,
                        ];
                        continue 3;
                    }
                }
                $ranges[$i] = [$open, $close];
            }
        }

        return $errors;
    }

    /**
     * Ajoute à chaque jour ses blocs de frise (créneaux lisibles) : position
     * et largeur en % de la journée, durée « 4,5 h ».
     *
     * @param list<array<string, mixed>> $days
     *
     * @return list<array<string, mixed>>
     */
    public function withBlocks(array $days): array
    {
        foreach ($days as &$day) {
            $day['blocks'] = [];
            foreach ($day['slots'] as $i => [$from, $to]) {
                $open = self::minutes($from);
                $close = self::minutes($to);
                if ($open === null || $close === null) {
                    continue;
                }
                $close = $close === 0 ? 1440 : $close;
                if ($close <= $open) {
                    continue;
                }
                $day['blocks'][] = [
                    'index' => $i, 'from' => $from, 'to' => $to,
                    'left' => round($open / 14.4, 3), 'width' => round(($close - $open) / 14.4, 3),
                    'duration' => str_replace('.', ',', (string) round(($close - $open) / 60, 2)),
                ];
            }
        }

        return $days;
    }

    /** @param list<array{value: int, label: string, open: bool, slots: list<array{string, string}>}> $days */
    public function input(array $days): array
    {
        $input = [];
        foreach ($days as $day) {
            $input[$day['value']] = ['open' => $day['open'], 'slots' => $day['slots']];
        }

        return $input;
    }

    /**
     * Récapitulatif : statut du moment, semaine groupée (jours consécutifs
     * aux mêmes horaires), demain.
     *
     * @return array{now: string, open: bool, groups: list<array{days: string, hours: string, off: bool}>, tomorrow: string}
     */
    public function recap(WeeklySchedule $schedule): array
    {
        $now = $this->clock->now();
        $specials = $this->specialDays?->specialDays() ?? new SpecialDayCalendar();
        $status = OpeningStatus::compute($schedule, $now, $this->closures->closures(), $specials);
        $current = null;
        $minute = (int) $now->format('G') * 60 + (int) $now->format('i');
        foreach ($specials->rangesFor($schedule, $now) as $range) {
            if ($range->contains($minute)) {
                $current = $range;
            }
        }
        $headline = $status->isOpen() && $current !== null
            ? 'Ouvert · ferme à ' . $current->closeLabel()
            : $status->label() . ($status->detail() === '' ? '' : ' · ' . lcfirst($status->detail()));

        // Jours consécutifs aux mêmes horaires ; les jours fermés à la fin.
        $runs = [];
        foreach (Weekday::cases() as $day) {
            $hours = self::hours($schedule->rangesFor($day));
            $last = array_key_last($runs);
            if ($last !== null && $runs[$last]['hours'] === $hours && $runs[$last]['to'] === $day->value - 1) {
                $runs[$last]['to'] = $day->value;
            } else {
                $runs[] = ['from' => $day->value, 'to' => $day->value, 'hours' => $hours];
            }
        }
        $groups = [];
        foreach ([false, true] as $closed) {
            foreach ($runs as $run) {
                if (($run['hours'] === 'Fermé') !== $closed) {
                    continue;
                }
                $label = $run['from'] === $run['to']
                    ? Weekday::from($run['from'])->label()
                    : self::SHORT[$run['from']] . ' – ' . self::SHORT[$run['to']];
                $groups[] = ['days' => $label, 'hours' => $run['hours'], 'off' => $closed];
            }
        }

        $tomorrowDay = Weekday::fromDate($now->modify('+1 day'));
        $ranges = $specials->rangesFor($schedule, $now->modify('+1 day'));
        $tomorrow = sprintf('Demain %s : %s.', mb_strtolower($tomorrowDay->label()), $ranges === [] ? 'fermé' : 'ouvre à ' . $ranges[0]->openLabel());

        return ['now' => $headline, 'open' => $status->isOpen(), 'groups' => $groups, 'tomorrow' => $tomorrow];
    }

    /** @param list<TimeRange> $ranges « 10h – 14h30 · 17h – 21h30 », comme le site */
    private static function hours(array $ranges): string
    {
        return $ranges === [] ? 'Fermé' : implode(' · ', array_map(static fn (TimeRange $r) => $r->openLabel() . ' – ' . $r->closeLabel(), $ranges));
    }

    private static function minutes(string $time): ?int
    {
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $time, $m) !== 1) {
            return null;
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    /** 600 → « 10:00 », 1440 → « 00:00 » (minuit, fin de journée) */
    private static function hm(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute % 1440, 60), $minute % 60);
    }
}
