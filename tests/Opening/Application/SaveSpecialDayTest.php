<?php

namespace App\Tests\Opening\Application;

use App\Access\Domain\EmailAddress;
use App\Opening\Application\ClosureInput;
use App\Opening\Application\DeleteSpecialDay;
use App\Opening\Application\SaveClosure;
use App\Opening\Application\SaveSpecialDay;
use App\Opening\Application\SpecialDayInput;
use App\Opening\Domain\ClosurePeriodHasSpecialDay;
use App\Opening\Domain\SpecialDay;
use App\Opening\Domain\SpecialDayNotFound;
use App\Opening\Domain\SpecialDayRejected;
use App\Tests\Opening\Support\InMemoryClosureStore;
use App\Tests\Opening\Support\InMemorySpecialDayStore;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Aujourd'hui : mercredi 25 novembre 2026, midi. */
final class SaveSpecialDayTest extends TestCase
{
    private InMemorySpecialDayStore $days;
    private InMemoryClosureStore $closures;
    private SaveSpecialDay $save;
    private FrozenClock $clock;

    protected function setUp(): void
    {
        $this->days = new InMemorySpecialDayStore();
        $this->closures = new InMemoryClosureStore();
        $this->clock = new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris')));
        $this->save = new SaveSpecialDay($this->days, $this->closures, $this->clock);
    }

    /** @param list<array{string, string}> $slots */
    private static function input(string $from, string $until, array $slots = [['18:00', '22:00']], ?int $id = null): SpecialDayInput
    {
        return new SpecialDayInput($id, new \DateTimeImmutable($from), new \DateTimeImmutable($until), $slots);
    }

    private static function by(): EmailAddress
    {
        return EmailAddress::fromString('gerant@example.test');
    }

    public function test_it_creates_a_special_day_and_traces_who_and_when(): void
    {
        $id = ($this->save)(self::input('2026-12-24', '2026-12-26', [['18:00', '00:00'], ['10:00', '14:00']]), self::by());

        $day = $this->days->find($id);
        self::assertSame(['10h', '18h'], array_map(static fn ($r) => $r->openLabel(), $day->ranges), 'créneaux triés');
        self::assertSame(1440, $day->ranges[1]->closeMinute(), '« 00:00 » en fin : minuit');
        self::assertSame('gerant@example.test', $this->days->traces[$id]['by']);
        self::assertEquals($this->clock->now(), $this->days->traces[$id]['at']);
    }

    /** @return iterable<string, array{SpecialDayInput, string}> */
    public static function refusals(): iterable
    {
        yield 'sans créneau' => [self::input('2026-12-24', '2026-12-24', []), 'Ce jour spécial : ajoutez au moins un créneau.'];
        yield 'cinq créneaux' => [self::input('2026-12-24', '2026-12-24', [['08:00', '09:00'], ['10:00', '11:00'], ['12:00', '13:00'], ['14:00', '15:00'], ['16:00', '17:00']]), 'Ce jour spécial : 4 créneaux au maximum.'];
        yield 'heure invalide' => [self::input('2026-12-24', '2026-12-24', [['25:00', '26:00']]), 'Ce jour spécial : « 25:00 » n’est pas une heure valide (HH:MM).'];
        yield 'créneaux qui se chevauchent' => [self::input('2026-12-24', '2026-12-24', [['10:00', '14:00'], ['13:00', '15:00']]), 'Ce jour spécial : les créneaux 10h – 14h et 13h – 15h se chevauchent.'];
        yield 'fin avant début' => [self::input('2026-12-26', '2026-12-24'), 'La fin du jour spécial doit suivre son début.'];
        yield 'déjà passé' => [self::input('2026-11-20', '2026-11-24'), 'Ce jour spécial est déjà passé : choisissez une date à venir.'];
    }

    #[DataProvider('refusals')]
    public function test_an_invalid_special_day_is_refused(SpecialDayInput $input, string $message): void
    {
        $this->expectException(SpecialDayRejected::class);
        $this->expectExceptionMessage($message);
        ($this->save)($input, self::by());
    }

    public function test_a_special_day_running_today_can_still_be_saved(): void
    {
        self::assertIsInt(($this->save)(self::input('2026-11-24', '2026-11-25'), self::by()));
    }

    public function test_special_days_never_overlap(): void
    {
        $this->days->add('2026-12-24', '2026-12-26');

        $this->expectExceptionMessage('Ce jour spécial chevauche celui du 24 au 26 décembre.');
        ($this->save)(self::input('2026-12-26', '2026-12-27'), self::by());
    }

    public function test_a_special_day_never_falls_in_a_closure(): void
    {
        $this->closures->add('2026-12-24', '2026-12-31');

        $this->expectExceptionMessage('Ces dates tombent pendant la fermeture du 24 au 31 décembre : modifiez la fermeture, ou choisissez d’autres dates.');
        ($this->save)(self::input('2026-12-25', '2026-12-25'), self::by());
    }

    public function test_a_closure_never_covers_a_special_day(): void
    {
        $this->days->add('2026-12-25', '2026-12-25');
        $saveClosure = new SaveClosure($this->closures, $this->clock, $this->days);

        $this->expectException(ClosurePeriodHasSpecialDay::class);
        $this->expectExceptionMessage('Ces dates comprennent le jour spécial du 25 décembre : supprimez-le d’abord, ou choisissez d’autres dates.');
        $saveClosure(new ClosureInput(null, new \DateTimeImmutable('2026-12-24'), new \DateTimeImmutable('2026-12-31')), self::by());
    }

    public function test_editing_keeps_its_own_dates_and_refuses_a_vanished_one(): void
    {
        $id = $this->days->add('2026-12-24', '2026-12-24');
        self::assertSame($id, ($this->save)(self::input('2026-12-24', '2026-12-25', id: $id), self::by()));

        $this->expectException(SpecialDayNotFound::class);
        ($this->save)(self::input('2027-01-01', '2027-01-01', id: 999), self::by());
    }

    public function test_at_most_50_upcoming_special_days(): void
    {
        $this->days->add('2026-11-01', '2026-11-01'); // passé : ne compte pas
        for ($i = 0; $i < SpecialDay::MAX_UPCOMING; ++$i) {
            $date = (new \DateTimeImmutable('2027-01-01'))->modify("+{$i} day")->format('Y-m-d');
            $this->days->add($date, $date);
        }

        $this->expectExceptionMessage('50 jours spéciaux à venir au maximum : supprimez-en un avant d’en ajouter un autre.');
        ($this->save)(self::input('2026-12-24', '2026-12-24'), self::by());
    }

    public function test_deleting_brings_back_the_usual_hours_and_refuses_a_vanished_one(): void
    {
        $id = $this->days->add('2026-12-24', '2026-12-24');
        $delete = new DeleteSpecialDay($this->days);

        $delete($id, self::by());
        self::assertNull($this->days->find($id));
        $this->expectException(SpecialDayNotFound::class);
        $delete($id, self::by());
    }
}
