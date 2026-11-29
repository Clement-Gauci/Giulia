<?php

namespace App\Tests\Shared\Domain;

use App\Opening\Domain\ClosureCalendar;
use App\Opening\Domain\ClosurePeriod;
use App\Opening\Domain\OpeningStatus;
use App\Opening\Domain\SpecialDayCalendar;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Opening\UI\ExceptionalHours;
use App\Shared\Domain\CalendarDay;
use App\Shared\Domain\Weekday;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Jours de Paris, quel que soit le fuseau de PHP, y compris au changement d'heure (dimanche 28 mars 2027). */
final class CalendarDayTest extends TestCase
{
    private string $defaultTimezone;

    protected function setUp(): void
    {
        $this->defaultTimezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->defaultTimezone);
    }

    /** @return iterable<string, array{string}> */
    public static function timezones(): iterable
    {
        yield 'UTC' => ['UTC'];
        yield 'Europe/Paris' => ['Europe/Paris'];
    }

    private static function paris(string $datetime): \DateTimeImmutable
    {
        return new \DateTimeImmutable($datetime, new \DateTimeZone('Europe/Paris'));
    }

    #[DataProvider('timezones')]
    public function test_days_and_keys_follow_paris(string $timezone): void
    {
        date_default_timezone_set($timezone);

        self::assertSame('2026-12-25', CalendarDay::key(new \DateTimeImmutable('2026-12-24 23:30', new \DateTimeZone('UTC'))));
        self::assertSame('2026-12-25 00:00 Europe/Paris', CalendarDay::of(self::paris('2026-12-25 18:00'))->format('Y-m-d H:i e'));
        self::assertSame(1, CalendarDay::daysBetween(self::paris('2027-03-28 22:00'), self::paris('2027-03-29')));
        self::assertSame(-2, CalendarDay::daysBetween(self::paris('2027-03-29'), self::paris('2027-03-27 01:00')));
    }

    #[DataProvider('timezones')]
    public function test_a_two_day_period_across_the_clock_change(string $timezone): void
    {
        date_default_timezone_set($timezone);
        $rows = ExceptionalHours::rows(new ClosureCalendar([new ClosurePeriod(self::paris('2027-03-28'), self::paris('2027-03-29'))]), new SpecialDayCalendar(), self::paris('2027-03-20 12:00'));

        self::assertSame('Dim. 28 et lun. 29 mars', $rows[0]['day']);
    }

    #[DataProvider('timezones')]
    public function test_tomorrow_is_still_tomorrow_across_the_clock_change(string $timezone): void
    {
        date_default_timezone_set($timezone);
        $everyDay = new WeeklySchedule(array_fill_keys(array_map(static fn (Weekday $d) => $d->value, Weekday::cases()), [TimeRange::fromMinutes(600, 840)]));

        self::assertSame('Ouvre demain à 10h', OpeningStatus::compute($everyDay, self::paris('2027-03-28 22:00'))->detail());
    }
}
