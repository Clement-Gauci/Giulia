<?php

namespace App\Tests\Opening\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Opening\Application\ClosureInput;
use App\Opening\Application\SaveClosure;
use App\Opening\Application\SaveSpecialDay;
use App\Opening\Application\SpecialDayInput;
use App\Opening\Domain\ClosureOverlaps;
use App\Opening\Domain\ClosurePeriodHasSpecialDay;
use App\Opening\Domain\SpecialDayRejected;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Opening\Infrastructure\Doctrine\DoctrineClosureRepository;
use App\Opening\Infrastructure\Doctrine\DoctrineSpecialDayRepository;
use App\Opening\UI\ExceptionalHours;
use App\Shared\Domain\Weekday;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Dates calendaires relues de la base (date_immutable) : mêmes verdicts quel
 * que soit le fuseau par défaut de PHP (UTC en local et en test, Europe/Paris
 * chez OVH). Les dates sont saisies comme le font les écrans (heure de Paris),
 * enregistrées, puis RELUES après em->clear().
 */
final class CalendarDatesTimezoneTest extends DatabaseTestCase
{
    private string $defaultTimezone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->defaultTimezone = date_default_timezone_get();
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->defaultTimezone);
        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function timezones(): iterable
    {
        yield 'PHP en UTC (local, tests)' => ['UTC'];
        yield 'PHP en Europe/Paris (OVH)' => ['Europe/Paris'];
    }

    private static function paris(string $datetime): \DateTimeImmutable
    {
        return new \DateTimeImmutable($datetime, new \DateTimeZone('Europe/Paris'));
    }

    private static function by(): EmailAddress
    {
        return EmailAddress::fromString('gerant@example.test');
    }

    private function closures(): DoctrineClosureRepository
    {
        return new DoctrineClosureRepository($this->em);
    }

    private function specialDays(): DoctrineSpecialDayRepository
    {
        return new DoctrineSpecialDayRepository($this->em);
    }

    private function saveClosure(): SaveClosure
    {
        return new SaveClosure($this->closures(), new FrozenClock(self::paris('2026-11-25 12:00')), $this->specialDays());
    }

    private function saveSpecialDay(): SaveSpecialDay
    {
        return new SaveSpecialDay($this->specialDays(), $this->closures(), new FrozenClock(self::paris('2026-11-25 12:00')));
    }

    private function closeChristmas(): void
    {
        ($this->saveClosure())(new ClosureInput(null, self::paris('2026-12-24'), self::paris('2026-12-26')), self::by());
        $this->em->clear();
    }

    #[DataProvider('timezones')]
    public function test_a_special_day_inside_a_reread_closure_is_refused(string $timezone): void
    {
        date_default_timezone_set($timezone);
        ($this->saveClosure())(new ClosureInput(null, self::paris('2026-12-25'), self::paris('2026-12-26')), self::by());
        $this->em->clear();

        $this->expectException(SpecialDayRejected::class);
        $this->expectExceptionMessage('Ces dates tombent pendant la fermeture du 25 au 26 décembre');
        ($this->saveSpecialDay())(new SpecialDayInput(null, self::paris('2026-12-25'), self::paris('2026-12-25'), [['18:00', '22:00']]), self::by());
    }

    #[DataProvider('timezones')]
    public function test_a_closure_over_a_reread_special_day_is_refused(string $timezone): void
    {
        date_default_timezone_set($timezone);
        ($this->saveSpecialDay())(new SpecialDayInput(null, self::paris('2026-12-26'), self::paris('2026-12-26'), [['18:00', '22:00']]), self::by());
        $this->em->clear();

        $this->expectException(ClosurePeriodHasSpecialDay::class);
        ($this->saveClosure())(new ClosureInput(null, self::paris('2026-12-24'), self::paris('2026-12-26')), self::by());
    }

    #[DataProvider('timezones')]
    public function test_special_days_still_never_overlap_once_reread(string $timezone): void
    {
        date_default_timezone_set($timezone);
        ($this->saveSpecialDay())(new SpecialDayInput(null, self::paris('2026-12-31'), self::paris('2026-12-31'), [['18:00', '22:00']]), self::by());
        $this->em->clear();

        $this->expectExceptionMessage('Ce jour spécial chevauche celui du 31 décembre.');
        ($this->saveSpecialDay())(new SpecialDayInput(null, self::paris('2026-12-31'), self::paris('2027-01-01'), [['10:00', '14:00']]), self::by());
    }

    #[DataProvider('timezones')]
    public function test_an_adjacent_closure_is_still_detected_once_reread(string $timezone): void
    {
        date_default_timezone_set($timezone);
        $this->closeChristmas();

        $this->expectException(ClosureOverlaps::class);
        $this->expectExceptionMessage('Cette fermeture touche celle du 24 au 26 décembre');
        ($this->saveClosure())(new ClosureInput(null, self::paris('2026-12-27'), self::paris('2026-12-28')), self::by());
    }

    #[DataProvider('timezones')]
    public function test_active_days_and_reopening_follow_the_paris_calendar(string $timezone): void
    {
        date_default_timezone_set($timezone);
        $this->closeChristmas();
        $calendar = $this->closures()->closures();

        self::assertNull($calendar->activeOn(self::paris('2026-12-23 23:59')));
        self::assertNotNull($calendar->activeOn(self::paris('2026-12-24 00:30')));
        self::assertNotNull($calendar->activeOn(self::paris('2026-12-26 23:30')));
        self::assertNull($calendar->activeOn(self::paris('2026-12-27 00:30')));

        $everyDay = new WeeklySchedule(array_fill_keys(array_map(static fn (Weekday $d) => $d->value, Weekday::cases()), [TimeRange::fromMinutes(600, 840)]));
        self::assertSame('2026-12-27', $calendar->nextOpeningDay($everyDay, self::paris('2026-12-25 23:30'))?->format('Y-m-d'));
    }

    #[DataProvider('timezones')]
    public function test_the_14_day_box_reads_the_same_days(string $timezone): void
    {
        date_default_timezone_set($timezone);
        $this->closeChristmas();
        ($this->saveSpecialDay())(new SpecialDayInput(null, self::paris('2026-12-23'), self::paris('2026-12-23'), [['10:00', '14:30']]), self::by());
        $this->em->clear();

        self::assertSame([
            ['day' => 'Mer. 23 déc.', 'value' => '10h – 14h30'],
            ['day' => 'Du jeu. 24 au sam. 26 déc.', 'value' => 'Fermé'],
        ], ExceptionalHours::rows($this->closures()->closures(), $this->specialDays()->specialDays(), self::paris('2026-12-20 00:10')));
        // Le dernier des 14 jours (2 janvier) compte encore, le 3 non.
        self::assertSame([], ExceptionalHours::rows($this->closures()->closures(), $this->specialDays()->specialDays(), self::paris('2026-12-27 00:10')));
    }

    #[DataProvider('timezones')]
    public function test_the_purge_keeps_what_ended_on_the_limit_day(string $timezone): void
    {
        date_default_timezone_set($timezone);
        $this->closeChristmas();

        self::assertSame(0, $this->closures()->purgeEndedBefore(self::paris('2026-12-26 00:30')));
        self::assertSame(1, $this->closures()->purgeEndedBefore(self::paris('2026-12-27 00:30')));
    }
}
