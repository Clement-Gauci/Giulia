<?php

namespace App\Opening\UI;

use App\Opening\Domain\ClosureCalendar;
use App\Opening\Domain\SpecialDayCalendar;
use App\Opening\Domain\TimeRange;

/**
 * Encadré public « Horaires exceptionnels » (spec PUB-horaires-exceptionnels,
 * lot 3, choix 2A et 3A) : jours spéciaux ET fermetures qui touchent les 14
 * prochains jours (aujourd'hui compris), une ligne par période rognée à
 * cette fenêtre, dans l'ordre chronologique, 6 lignes au plus.
 */
final class ExceptionalHours
{
    public const WINDOW_DAYS = 14;
    public const MAX_ROWS = 6;

    private const DAYS = [1 => 'lun.', 2 => 'mar.', 3 => 'mer.', 4 => 'jeu.', 5 => 'ven.', 6 => 'sam.', 7 => 'dim.'];
    private const MONTHS = [1 => 'janv.', 2 => 'févr.', 3 => 'mars', 4 => 'avr.', 5 => 'mai', 6 => 'juin', 7 => 'juil.', 8 => 'août', 9 => 'sept.', 10 => 'oct.', 11 => 'nov.', 12 => 'déc.'];

    /** @return list<array{day: string, value: string}> « Jeu. 24 déc. » / « 10h – 14h30 », « Fermé » */
    public static function rows(ClosureCalendar $closures, SpecialDayCalendar $specials, \DateTimeImmutable $now): array
    {
        $first = $now->setTime(0, 0);
        $last = $first->modify(sprintf('+%d day', self::WINDOW_DAYS - 1));

        $items = [];
        foreach ($specials->all() as $day) {
            $items[] = [$day->from, $day->until, implode(' · ', array_map(static fn (TimeRange $r) => $r->openLabel() . ' – ' . $r->closeLabel(), $day->ranges))];
        }
        foreach ($closures->periods() as $period) {
            $items[] = [$period->from()->setTime(0, 0), $period->until()->setTime(0, 0), 'Fermé'];
        }

        $rows = [];
        foreach ($items as [$from, $until, $value]) {
            if ($until < $first || $from > $last) {
                continue;
            }
            $from = max($from, $first);
            $until = min($until, $last);
            $rows[] = ['sort' => $from->format('Y-m-d'), 'day' => self::period($from, $until), 'value' => $value];
        }
        usort($rows, static fn (array $a, array $b) => $a['sort'] <=> $b['sort']);

        return array_map(static fn (array $r) => ['day' => $r['day'], 'value' => $r['value']], array_slice($rows, 0, self::MAX_ROWS));
    }

    /** « Jeu. 24 déc. », « Ven. 25 et sam. 26 déc. », « Du lun. 28 déc. au dim. 3 janv. » */
    private static function period(\DateTimeImmutable $from, \DateTimeImmutable $until): string
    {
        $day = static fn (\DateTimeImmutable $d) => self::DAYS[(int) $d->format('N')] . ' ' . ($d->format('j') === '1' ? '1er' : $d->format('j'));
        $month = static fn (\DateTimeImmutable $d) => self::MONTHS[(int) $d->format('n')];
        $sameMonth = $from->format('Y-m') === $until->format('Y-m');

        $days = (int) $from->diff($until)->days;
        if ($days === 0) {
            return ucfirst($day($from) . ' ' . $month($from));
        }
        if ($days === 1) {
            return ucfirst($sameMonth
                ? sprintf('%s et %s %s', $day($from), $day($until), $month($until))
                : sprintf('%s %s et %s %s', $day($from), $month($from), $day($until), $month($until)));
        }

        return $sameMonth
            ? sprintf('Du %s au %s %s', $day($from), $day($until), $month($until))
            : sprintf('Du %s %s au %s %s', $day($from), $month($from), $day($until), $month($until));
    }
}
