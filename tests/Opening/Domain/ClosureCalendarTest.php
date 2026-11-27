<?php
namespace App\Tests\Opening\Domain;

use App\Opening\Domain\ClosureCalendar;
use App\Opening\Domain\ClosurePeriod;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Shared\Domain\Weekday;
use PHPUnit\Framework\TestCase;

final class ClosureCalendarTest extends TestCase
{
    private function period(string $from, string $until): ClosurePeriod
    {
        return new ClosurePeriod(
            new \DateTimeImmutable($from, new \DateTimeZone('Europe/Paris')),
            new \DateTimeImmutable($until, new \DateTimeZone('Europe/Paris')),
        );
    }

    private function at(string $datetime): \DateTimeImmutable
    {
        return new \DateTimeImmutable($datetime, new \DateTimeZone('Europe/Paris'));
    }

    public function test_returns_the_period_covering_the_date(): void
    {
        $summer = $this->period('2026-07-27', '2026-08-13');
        $calendar = new ClosureCalendar([$summer]);
        self::assertSame($summer, $calendar->activeOn($this->at('2026-08-05 12:00')));
    }

    public function test_returns_null_when_no_period_covers_the_date(): void
    {
        $calendar = new ClosureCalendar([$this->period('2026-07-27', '2026-08-13')]);
        self::assertNull($calendar->activeOn($this->at('2026-09-01 12:00')));
    }

    public function test_empty_calendar_never_closes(): void
    {
        $calendar = new ClosureCalendar([]);
        self::assertNull($calendar->activeOn($this->at('2026-08-05 12:00')));
    }

    /** Ouvert du mardi au dimanche, fermé le lundi. */
    private function schedule(): WeeklySchedule
    {
        $days = [Weekday::Tuesday, Weekday::Wednesday, Weekday::Thursday, Weekday::Friday, Weekday::Saturday, Weekday::Sunday];
        $ranges = [];
        foreach ($days as $day) {
            $ranges[$day->value] = [TimeRange::fromMinutes(600, 870)];
        }

        return new WeeklySchedule($ranges);
    }

    public function test_next_opening_day_skips_closures_and_closed_days(): void
    {
        $calendar = new ClosureCalendar([$this->period('2026-12-20', '2026-12-27')]);
        $next = $calendar->nextOpeningDay($this->schedule(), $this->at('2026-12-24 19:00'));
        self::assertSame('2026-12-29', $next?->format('Y-m-d'));
    }

    public function test_next_opening_day_starts_the_day_after(): void
    {
        $next = (new ClosureCalendar([]))->nextOpeningDay($this->schedule(), $this->at('2026-12-22 08:00'));
        self::assertSame('2026-12-23', $next?->format('Y-m-d'));
    }

    public function test_next_opening_day_is_null_without_any_slot(): void
    {
        self::assertNull((new ClosureCalendar([]))->nextOpeningDay(new WeeklySchedule([]), $this->at('2026-12-22 08:00')));
    }

    public function test_next_opening_day_is_null_when_closed_beyond_the_horizon(): void
    {
        $calendar = new ClosureCalendar([$this->period('2026-01-01', '2028-12-31')]);
        self::assertNull($calendar->nextOpeningDay($this->schedule(), $this->at('2026-12-22 08:00')));
    }
}
