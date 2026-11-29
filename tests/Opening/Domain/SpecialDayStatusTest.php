<?php

namespace App\Tests\Opening\Domain;

use App\Opening\Domain\ClosureCalendar;
use App\Opening\Domain\ClosurePeriod;
use App\Opening\Domain\OpeningStatus;
use App\Opening\Domain\SpecialDay;
use App\Opening\Domain\SpecialDayCalendar;
use App\Opening\Domain\SpecialDayRejected;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Shared\Domain\Weekday;
use PHPUnit\Framework\TestCase;

/**
 * Jours spéciaux : leurs créneaux remplacent l'horaire habituel. Semaine de
 * référence : fermé le lundi, mardi 10h–14h30 et 17h–21h30, dimanche 18h–21h30.
 * Juillet 2026 : lundi 20, mardi 21… dimanche 26, lundi 27.
 */
final class SpecialDayStatusTest extends TestCase
{
    private function schedule(): WeeklySchedule
    {
        $day = [TimeRange::fromMinutes(600, 870), TimeRange::fromMinutes(1020, 1290)];

        return new WeeklySchedule([
            Weekday::Tuesday->value => $day, Weekday::Wednesday->value => $day, Weekday::Thursday->value => $day,
            Weekday::Friday->value => $day, Weekday::Saturday->value => $day,
            Weekday::Sunday->value => [TimeRange::fromMinutes(1080, 1290)],
        ]);
    }

    private static function at(string $datetime): \DateTimeImmutable
    {
        return new \DateTimeImmutable($datetime, new \DateTimeZone('Europe/Paris'));
    }

    /** @param list<array{int, int}> $slots */
    private static function special(string $from, string $until, array $slots): SpecialDay
    {
        return new SpecialDay(null, self::at($from), self::at($until), array_map(static fn ($s) => TimeRange::fromMinutes(...$s), $slots));
    }

    /** Lundi 20 juillet (fermé d'habitude), ouvert le soir seulement : 18h–22h. */
    private static function holidayMonday(): SpecialDayCalendar
    {
        return new SpecialDayCalendar([self::special('2026-07-20', '2026-07-20', [[1080, 1320]])]);
    }

    public function test_special_day_today_before_its_slot(): void
    {
        $status = OpeningStatus::compute($this->schedule(), self::at('2026-07-20 12:00'), specials: self::holidayMonday());

        self::assertFalse($status->isOpen());
        self::assertSame('Ouvre aujourd’hui à 18h', $status->detail());
    }

    public function test_special_day_today_during_its_slot(): void
    {
        $status = OpeningStatus::compute($this->schedule(), self::at('2026-07-20 19:00'), specials: self::holidayMonday());

        self::assertTrue($status->isOpen());
        self::assertSame('Ouvert jusqu’à 22h', $status->detail());
    }

    public function test_special_day_today_after_its_slot(): void
    {
        $status = OpeningStatus::compute($this->schedule(), self::at('2026-07-20 22:30'), specials: self::holidayMonday());

        self::assertFalse($status->isOpen());
        self::assertSame('Ouvre demain à 10h', $status->detail());
    }

    public function test_a_special_day_replaces_the_usual_hours(): void
    {
        // Mardi 21 : d'habitude ouvert à midi ; ce jour-là, le soir seulement (19h–21h).
        $specials = new SpecialDayCalendar([self::special('2026-07-21', '2026-07-21', [[1140, 1260]])]);
        $status = OpeningStatus::compute($this->schedule(), self::at('2026-07-21 12:00'), specials: $specials);

        self::assertFalse($status->isOpen());
        self::assertSame('Ouvre aujourd’hui à 19h', $status->detail());
    }

    public function test_special_day_tomorrow(): void
    {
        // Dimanche 19 au soir : sans jour spécial, « Ouvre mardi à 10h ».
        self::assertSame('Ouvre mardi à 10h', OpeningStatus::compute($this->schedule(), self::at('2026-07-19 22:00'))->detail());
        $status = OpeningStatus::compute($this->schedule(), self::at('2026-07-19 22:00'), specials: self::holidayMonday());

        self::assertSame('Ouvre demain à 18h', $status->detail());
    }

    public function test_special_day_after_a_closure_is_the_reopening(): void
    {
        // Congés du vendredi 24 au dimanche 26 ; lundi 27, d'habitude fermé, ouvert à 18h.
        $closures = new ClosureCalendar([new ClosurePeriod(self::at('2026-07-24'), self::at('2026-07-26'))]);
        $specials = new SpecialDayCalendar([self::special('2026-07-27', '2026-07-27', [[1080, 1320]])]);
        $status = OpeningStatus::compute($this->schedule(), self::at('2026-07-25 12:00'), $closures, $specials);

        self::assertSame('En congés', $status->label());
        self::assertSame('Réouverture le lundi 27 juillet à 18h', $status->detail());
        self::assertEquals(self::at('2026-07-27'), $closures->nextOpeningDay($this->schedule(), self::at('2026-07-25 12:00'), specials: $specials));
    }

    public function test_a_period_covers_every_day_inclusive(): void
    {
        $specials = new SpecialDayCalendar([self::special('2026-12-24', '2026-12-26', [[1080, 1320]])]);

        self::assertNull($specials->rangesOn(self::at('2026-12-23')));
        self::assertCount(1, $specials->rangesOn(self::at('2026-12-26 23:59')));
        self::assertNull($specials->rangesOn(self::at('2026-12-27')));
    }

    public function test_the_next_14_days_list_special_days_day_by_day(): void
    {
        $specials = new SpecialDayCalendar([
            self::special('2026-07-20', '2026-07-21', [[1080, 1320]]),
            self::special('2026-08-15', '2026-08-15', [[1080, 1320]]), // hors des 14 jours
        ]);
        $days = $specials->nextDays(self::at('2026-07-19 22:00'));

        self::assertSame(['2026-07-20', '2026-07-21'], array_map(static fn ($d) => $d['date']->format('Y-m-d'), $days));
        self::assertSame('18h', $days[0]['ranges'][0]->openLabel());
    }

    public function test_a_special_day_needs_a_slot_and_a_valid_period(): void
    {
        $this->expectException(SpecialDayRejected::class);
        new SpecialDay(null, self::at('2026-07-21'), self::at('2026-07-20'), [TimeRange::fromMinutes(600, 700)]);
    }
}
