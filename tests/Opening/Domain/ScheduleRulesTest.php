<?php
namespace App\Tests\Opening\Domain;

use App\Opening\Domain\ScheduleRejected;
use App\Opening\Domain\ScheduleRules;
use App\Shared\Domain\Weekday;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ScheduleRulesTest extends TestCase
{
    public function test_a_valid_week_is_built_sorted_with_closed_days_empty(): void
    {
        $week = ScheduleRules::build([
            Weekday::Tuesday->value => ['open' => true, 'slots' => [['17:00', '21:30'], ['10:00', '14:30']]],
            Weekday::Sunday->value => ['open' => true, 'slots' => [['18:00', '00:00']]],
            Weekday::Monday->value => ['open' => false, 'slots' => [['10:00', '11:00']]],
        ]);

        self::assertSame(['10h', '17h'], array_map(static fn ($r) => $r->openLabel(), $week->rangesFor(Weekday::Tuesday)));
        self::assertSame(1440, $week->rangesFor(Weekday::Sunday)[0]->closeMinute(), '00:00 en fin = minuit');
        self::assertSame([], $week->rangesFor(Weekday::Monday), 'jour fermé : créneaux ignorés');
        self::assertSame([], $week->rangesFor(Weekday::Wednesday), 'jour absent : fermé');
    }

    /** @return iterable<string, array{array{string, string}[], string}> */
    public static function refusals(): iterable
    {
        yield 'ouvert sans créneau' => [[], 'Mardi est ouvert : ajoutez au moins un créneau, ou fermez ce jour.'];
        yield 'passage minuit' => [[['22:00', '01:00']], 'Mardi : le créneau 22:00 – 01:00 doit finir après son début, avant minuit.'];
        yield 'trop court' => [[['10:00', '10:20']], 'Mardi : le créneau 10:00 – 10:20 dure moins de 30 minutes.'];
        yield 'chevauchement' => [[['10:00', '14:30'], ['14:00', '18:00']], 'Mardi : les créneaux 10h – 14h30 et 14h – 18h se chevauchent.'];
        yield 'heure invalide' => [[['25:00', '26:00']], 'Mardi : « 25:00 » n’est pas une heure valide (HH:MM).'];
        yield 'trop de créneaux' => [[['08:00', '09:00'], ['10:00', '11:00'], ['12:00', '13:00'], ['14:00', '15:00'], ['16:00', '17:00']], 'Mardi : 4 créneaux au maximum.'];
    }

    /** @param list<array{string, string}> $slots */
    #[DataProvider('refusals')]
    public function test_invalid_slots_are_refused(array $slots, string $message): void
    {
        $this->expectException(ScheduleRejected::class);
        $this->expectExceptionMessage($message);
        ScheduleRules::build([Weekday::Tuesday->value => ['open' => true, 'slots' => $slots]]);
    }

    public function test_adjacent_slots_are_allowed(): void
    {
        $week = ScheduleRules::build([Weekday::Friday->value => ['open' => true, 'slots' => [['10:00', '14:00'], ['14:00', '22:00']]]]);

        self::assertCount(2, $week->rangesFor(Weekday::Friday));
    }
}
