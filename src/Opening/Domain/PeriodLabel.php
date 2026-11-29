<?php

namespace App\Opening\Domain;

use App\Shared\Domain\Month;

/** « du 24 décembre », « du 24 au 26 décembre », « du 28 décembre 2026 au 3 janvier 2027 ». */
final class PeriodLabel
{
    public static function of(\DateTimeImmutable $from, \DateTimeImmutable $until): string
    {
        $day = static fn (\DateTimeImmutable $d, bool $year) => $d->format('j') . ' ' . Month::fromDate($d)->label() . ($year ? ' ' . $d->format('Y') : '');

        if ($from->format('Y-m-d') === $until->format('Y-m-d')) {
            return 'du ' . $day($from, false);
        }
        $sameYear = $from->format('Y') === $until->format('Y');
        if ($sameYear && $from->format('n') === $until->format('n')) {
            return sprintf('du %s au %s', $from->format('j'), $day($until, false));
        }

        return sprintf('du %s au %s', $day($from, !$sameYear), $day($until, !$sameYear));
    }
}
