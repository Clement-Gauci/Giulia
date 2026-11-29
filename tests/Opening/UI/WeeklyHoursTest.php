<?php
namespace App\Tests\Opening\UI;

use App\Opening\Domain\ClosureCalendar;
use App\Opening\Domain\ClosurePeriod;
use App\Opening\Domain\SpecialDay;
use App\Opening\Domain\SpecialDayCalendar;
use App\Opening\Domain\SpecialDayRepositoryInterface;
use App\Opening\Domain\ClosureRepositoryInterface;
use App\Opening\Domain\ScheduleRepositoryInterface;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Opening\UI\OpeningStatusExtension;
use App\Shared\Domain\Weekday;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\TestCase;

final class WeeklyHoursTest extends TestCase
{
    public function test_weekly_hours_labels_days_and_marks_today(): void
    {
        $repo = new class implements ScheduleRepositoryInterface {
            public function schedule(): WeeklySchedule
            {
                return new WeeklySchedule([
                    Weekday::Tuesday->value => [TimeRange::fromMinutes(600, 870), TimeRange::fromMinutes(1020, 1290)],
                ]);
            }
        };
        $closures = new class implements ClosureRepositoryInterface {
            public function closures(): ClosureCalendar
            {
                return new ClosureCalendar([]);
            }
        };
        // 2026-07-20 = lundi
        $clock = new FrozenClock(new \DateTimeImmutable('2026-07-20 12:00', new \DateTimeZone('Europe/Paris')));
        $rows = (new OpeningStatusExtension($repo, $clock, $closures))->weeklyHours();

        self::assertSame('Lundi', $rows[0]['day']);
        self::assertTrue($rows[0]['today']);
        self::assertSame('Fermé', $rows[0]['hours']);
        self::assertSame('Mardi', $rows[1]['day']);
        self::assertSame('10h – 14h30 · 17h – 21h30', $rows[1]['hours']);
    }

    /**
     * Mardi 21 juillet (10h–14h30 · 17h–21h30 d'habitude) : la ligne d'aujourd'hui
     * donne la vraie valeur du jour exceptionnel ; les autres jours ne changent pas.
     *
     * @param list<ClosurePeriod> $closures
     * @param list<SpecialDay>    $specials
     */
    private static function rows(array $closures, array $specials): array
    {
        $schedule = new class implements ScheduleRepositoryInterface {
            public function schedule(): WeeklySchedule
            {
                $day = [TimeRange::fromMinutes(600, 870), TimeRange::fromMinutes(1020, 1290)];

                return new WeeklySchedule([Weekday::Tuesday->value => $day, Weekday::Wednesday->value => $day]);
            }
        };
        $closureRepo = new class(new ClosureCalendar($closures)) implements ClosureRepositoryInterface {
            public function __construct(private ClosureCalendar $c) {}

            public function closures(): ClosureCalendar { return $this->c; }
        };
        $specialRepo = new class(new SpecialDayCalendar($specials)) implements SpecialDayRepositoryInterface {
            public function __construct(private SpecialDayCalendar $c) {}

            public function specialDays(): SpecialDayCalendar { return $this->c; }
        };
        $clock = new FrozenClock(new \DateTimeImmutable('2026-07-21 12:00', new \DateTimeZone('Europe/Paris')));

        return (new OpeningStatusExtension($schedule, $clock, $closureRepo, $specialRepo))->weeklyHours();
    }

    public function test_an_ordinary_today_is_not_exceptional(): void
    {
        $rows = self::rows([], []);

        self::assertSame('10h – 14h30 · 17h – 21h30', $rows[1]['hours']);
        self::assertFalse($rows[1]['exceptional']);
    }

    public function test_today_inside_a_closure_reads_closed(): void
    {
        $d = static fn (string $s) => new \DateTimeImmutable($s, new \DateTimeZone('Europe/Paris'));
        $rows = self::rows([new ClosurePeriod($d('2026-07-20'), $d('2026-07-22'))], []);

        self::assertSame(['Fermé', true], [$rows[1]['hours'], $rows[1]['exceptional']]);
        self::assertSame(['10h – 14h30 · 17h – 21h30', false], [$rows[2]['hours'], $rows[2]['exceptional']], 'mercredi : habituel, même fermé');
    }

    public function test_today_special_day_reads_its_slots(): void
    {
        $d = static fn (string $s) => new \DateTimeImmutable($s, new \DateTimeZone('Europe/Paris'));
        $rows = self::rows([], [new SpecialDay(null, $d('2026-07-21'), $d('2026-07-21'), [TimeRange::fromMinutes(1080, 1320)])]);

        self::assertSame(['18h – 22h', true], [$rows[1]['hours'], $rows[1]['exceptional']]);
    }
}
