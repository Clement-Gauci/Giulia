<?php

namespace App\Tests\Opening\UI;

use App\Opening\Domain\ClosureCalendar;
use App\Opening\Domain\ClosurePeriod;
use App\Opening\Domain\SpecialDay;
use App\Opening\Domain\SpecialDayCalendar;
use App\Opening\Domain\TimeRange;
use App\Opening\UI\ExceptionalHours;
use PHPUnit\Framework\TestCase;

/** Encadré « Horaires exceptionnels » : jours spéciaux et fermetures des 14 prochains jours. */
final class ExceptionalHoursTest extends TestCase
{
    private static function d(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('Europe/Paris'));
    }

    /** @param list<array{string, string}> $closures @param list<array{string, string, list<array{int, int}>}> $specials */
    private static function rows(string $now, array $closures = [], array $specials = []): array
    {
        return ExceptionalHours::rows(
            new ClosureCalendar(array_map(static fn ($c) => new ClosurePeriod(self::d($c[0]), self::d($c[1])), $closures)),
            new SpecialDayCalendar(array_map(static fn ($s) => new SpecialDay(null, self::d($s[0]), self::d($s[1]), array_map(static fn ($r) => TimeRange::fromMinutes(...$r), $s[2])), $specials)),
            self::d($now),
        );
    }

    public function test_nothing_to_show_gives_no_row(): void
    {
        self::assertSame([], self::rows('2026-12-20 12:00'));
        self::assertSame([], self::rows('2026-12-20 12:00', [['2027-01-04', '2027-01-05']]), 'au-delà des 14 jours');
    }

    public function test_the_validated_example(): void
    {
        self::assertSame([
            ['day' => 'Jeu. 24 déc.', 'value' => '10h – 14h30'],
            ['day' => 'Ven. 25 et sam. 26 déc.', 'value' => 'Fermé'],
        ], self::rows('2026-12-20 12:00', [['2026-12-25', '2026-12-26']], [['2026-12-24', '2026-12-24', [[600, 870]]]]));
    }

    public function test_date_formats(): void
    {
        $rows = self::rows('2026-12-20 09:00', [['2026-12-28', '2027-01-03']], [
            ['2026-12-21', '2026-12-23', [[600, 870], [1080, 1440]]],
        ]);

        self::assertSame('Du lun. 21 au mer. 23 déc.', $rows[0]['day']);
        self::assertSame('10h – 14h30 · 18h – 24h', $rows[0]['value']);
        self::assertSame('Du lun. 28 déc. au dim. 3 janv.', $rows[1]['day'], 'vraie fin, même au-delà des 14 jours');
    }

    public function test_two_days_across_months_and_the_first_of_the_month(): void
    {
        self::assertSame('Jeu. 31 déc. et ven. 1er janv.', self::rows('2026-12-25', [['2026-12-31', '2027-01-01']])[0]['day']);
        self::assertSame('Ven. 1er janv.', self::rows('2026-12-25', [['2027-01-01', '2027-01-01']])[0]['day']);
    }

    public function test_an_ongoing_closure_starts_today(): void
    {
        self::assertSame([['day' => 'Jusqu’au dim. 27 déc.', 'value' => 'Fermé']], self::rows('2026-12-24 19:00', [['2026-12-20', '2026-12-27']]));
        self::assertSame('Jusqu’au ven. 15 janv.', self::rows('2026-12-24 19:00', [['2026-12-20', '2027-01-15']])[0]['day'], 'vraie fin, au-delà des 14 jours');
        self::assertSame('Jeu. 24 déc.', self::rows('2026-12-24 19:00', [['2026-12-20', '2026-12-24']])[0]['day'], 'finit aujourd’hui : un seul jour');
    }

    public function test_chronological_and_at_most_six_rows(): void
    {
        $specials = [];
        foreach (['2026-12-29', '2026-12-21', '2026-12-23', '2026-12-25', '2026-12-27', '2026-12-31', '2027-01-02'] as $day) {
            $specials[] = [$day, $day, [[1080, 1320]]];
        }
        $rows = self::rows('2026-12-20 12:00', [['2026-12-22', '2026-12-22']], $specials);

        self::assertCount(6, $rows);
        self::assertSame(['Lun. 21 déc.', 'Mar. 22 déc.', 'Mer. 23 déc.', 'Ven. 25 déc.', 'Dim. 27 déc.', 'Mar. 29 déc.'], array_column($rows, 'day'));
    }
}
