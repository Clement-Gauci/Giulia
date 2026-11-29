<?php

namespace App\Tests\Access\UI;

use App\Access\UI\HomeView;
use App\Menu\Domain\Category;
use App\Menu\Domain\MenuRepositoryInterface;
use App\Menu\Domain\MonthlySpecial;
use App\Menu\Domain\Pizza;
use App\Menu\Domain\SpecialRepositoryInterface;
use App\Opening\Domain\ClosureCalendar;
use App\Opening\Domain\ClosurePeriod;
use App\Opening\Domain\ClosureRepositoryInterface;
use App\Opening\Domain\ScheduleRepositoryInterface;
use App\Opening\Domain\SpecialDay;
use App\Opening\Domain\SpecialDayCalendar;
use App\Opening\Domain\SpecialDayRepositoryInterface;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Shared\Domain\Money;
use App\Shared\Domain\Weekday;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\TestCase;

final class HomeViewTest extends TestCase
{
    /** @param list<SpecialDay> $specialDays */
    private function view(string $now, array $closures = [], ?MonthlySpecial $special = null, array $specialDays = []): HomeView
    {
        $schedule = new class implements ScheduleRepositoryInterface {
            public function schedule(): WeeklySchedule
            {
                $day = [TimeRange::fromMinutes(600, 870), TimeRange::fromMinutes(1020, 1320)];
                $ranges = [];
                foreach (Weekday::cases() as $d) {
                    $ranges[$d->value] = $d === Weekday::Monday ? [] : $day;
                }

                return new WeeklySchedule($ranges);
            }
        };
        $calendar = new class(new ClosureCalendar($closures)) implements ClosureRepositoryInterface {
            public function __construct(private ClosureCalendar $c) {}

            public function closures(): ClosureCalendar { return $this->c; }
        };
        $specials = new class($special) implements SpecialRepositoryInterface {
            public function __construct(private ?MonthlySpecial $s) {}

            public function current(): ?MonthlySpecial { return $this->s; }
        };
        $menu = new class implements MenuRepositoryInterface {
            private Pizza $giulia;

            public function __construct()
            {
                $this->giulia = new Pizza('Giulia', 'giulia', ['San Marzano', 'Mozzarella fior di latte', 'Jambon de Parme', 'Confiture de figues', 'Basilic'], Money::fromCents(1590), [], [], true);
            }

            public function categories(): array { return [new Category('k', 'l', [$this->giulia])]; }

            public function findBySlug(string $slug): ?Pizza { return null; }

            public function signature(): ?Pizza { return $this->giulia; }
        };

        $days = new class(new SpecialDayCalendar($specialDays)) implements SpecialDayRepositoryInterface {
            public function __construct(private SpecialDayCalendar $c) {}

            public function specialDays(): SpecialDayCalendar { return $this->c; }
        };

        return new HomeView($schedule, $calendar, $specials, $menu, new FrozenClock(new \DateTimeImmutable($now, new \DateTimeZone('Europe/Paris'))), $days);
    }

    private static function d(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('Europe/Paris'));
    }

    public function test_open_shows_the_end_of_the_current_slot_and_the_timeline(): void
    {
        $today = $this->view('2026-11-28 18:42')->today();

        self::assertSame('open', $today['state']);
        self::assertSame('Aujourd’hui · samedi 28 novembre', $today['label']);
        self::assertSame('Ouvert jusqu’à 22:00', $today['title']);
        self::assertSame('Midi 10:00 – 14:30 · soir 17:00 – 22:00. Aucune fermeture exceptionnelle prévue.', $today['text']);
        self::assertSame([['left' => 12.5, 'width' => 28.13], ['left' => 56.25, 'width' => 31.25]], $today['slots']);
        self::assertSame(66.88, $today['now']);
    }

    /** Horaires de test : 10:00 – 14:30 et 17:00 – 22:00, lundi fermé. */
    public static function hoursOfTheDay(): iterable
    {
        yield 'nuit, avant l’ouverture' => ['02:00', 'closed', 'Fermé · ouvre à 10:00'];
        yield 'juste avant l’ouverture' => ['09:59', 'closed', 'Fermé · ouvre à 10:00'];
        yield 'à l’ouverture' => ['10:00', 'open', 'Ouvert jusqu’à 14:30'];
        yield 'midi' => ['12:00', 'open', 'Ouvert jusqu’à 14:30'];
        yield 'à la fermeture du midi' => ['14:30', 'closed', 'Fermé · rouvre à 17:00'];
        yield 'entre deux créneaux' => ['15:00', 'closed', 'Fermé · rouvre à 17:00'];
        yield 'soir' => ['18:00', 'open', 'Ouvert jusqu’à 22:00'];
        yield 'après la fermeture' => ['23:00', 'closed', 'Fermé · réouverture demain à 10:00'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('hoursOfTheDay')]
    public function test_the_state_follows_the_public_opening_status_all_day(string $time, string $state, string $title): void
    {
        $today = $this->view("2026-11-28 $time")->today();

        self::assertSame($state, $today['state'], $time);
        self::assertSame($title, $today['title'], $time);
    }

    public function test_after_the_last_slot_it_announces_the_reopening(): void
    {
        $today = $this->view('2026-11-28 23:10')->today();

        self::assertSame('closed', $today['state']);
        self::assertSame('Fermé · réouverture demain à 10:00', $today['title']);
    }

    public function test_a_special_day_replaces_today_s_hours_and_the_reopening(): void
    {
        // Lundi 30 novembre, fermé d'habitude : jour spécial 18:00 – 22:00.
        $monday = [new SpecialDay(null, self::d('2026-11-30'), self::d('2026-11-30'), [TimeRange::fromMinutes(1080, 1320)])];

        self::assertCount(1, $this->view('2026-11-30 12:00', specialDays: $monday)->today()['slots']);
        self::assertSame('closed', $this->view('2026-11-30 12:00', specialDays: $monday)->today()['state']);
        self::assertSame('open', $this->view('2026-11-30 19:00', specialDays: $monday)->today()['state']);
        // Dimanche soir : la réouverture du lendemain est celle du jour spécial.
        self::assertSame('Fermé · réouverture demain à 18:00', $this->view('2026-11-29 23:10', specialDays: $monday)->today()['title']);
    }

    public function test_a_weekly_closed_day(): void
    {
        $today = $this->view('2026-11-30 12:00')->today();

        self::assertSame('Fermé aujourd’hui', $today['title']);
        self::assertSame('Fermé le lundi, comme chaque semaine. Réouverture demain à 10:00.', $today['text']);
        self::assertSame([], $today['slots']);
    }

    public function test_during_holidays_with_the_real_reopening_date(): void
    {
        $today = $this->view('2026-12-25 12:00', [new ClosurePeriod(self::d('2026-12-24'), self::d('2026-12-26'))])->today();

        self::assertSame('conges', $today['state']);
        self::assertSame('En congés · du 24 décembre au 26 décembre', $today['label']);
        self::assertSame('En congés jusqu’au 26 décembre', $today['title']);
        self::assertSame('Le site affiche « En congés » et la réouverture le dimanche 27 décembre à 10:00.', $today['text']);
    }

    public function test_the_next_closure_is_announced(): void
    {
        $text = $this->view('2026-11-28 18:42', [new ClosurePeriod(self::d('2026-12-24'), self::d('2026-12-26'))])->today()['text'];

        self::assertStringEndsWith('Prochaine fermeture du 24 décembre au 26 décembre.', $text);
    }

    public function test_the_special_then_the_signature_when_none_is_active(): void
    {
        $special = new MonthlySpecial('L’Anatra', 'Alerte au banger', null, ['Magret de canard fumé', 'Caciotta de chèvre'], Money::fromCents(1690), []);

        self::assertSame(['kind' => 'special', 'label' => 'Pizza du moment · Alerte au banger', 'name' => 'L’Anatra', 'text' => 'Magret de canard fumé, caciotta de chèvre.', 'price' => "16,90\u{a0}€"], $this->view('2026-11-28 18:42', special: $special)->special());

        $signature = $this->view('2026-11-28 18:42')->special();
        self::assertSame('signature', $signature['kind']);
        self::assertSame('Pizza signature · aucune pizza du moment active', $signature['label']);
        self::assertSame('San Marzano, mozzarella fior di latte, jambon de Parme, confiture de figues.', $signature['text']);
    }
}
