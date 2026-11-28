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
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Shared\Domain\Money;
use App\Shared\Domain\Weekday;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\TestCase;

final class HomeViewTest extends TestCase
{
    private function view(string $now, array $closures = [], ?MonthlySpecial $special = null): HomeView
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

        return new HomeView($schedule, $calendar, $specials, $menu, new FrozenClock(new \DateTimeImmutable($now, new \DateTimeZone('Europe/Paris'))));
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

    public function test_before_opening_the_title_announces_the_first_slot_end(): void
    {
        self::assertSame('Ouvert jusqu’à 14:30', $this->view('2026-11-28 09:00')->today()['title']);
    }

    public function test_after_the_last_slot_it_announces_the_reopening(): void
    {
        $today = $this->view('2026-11-28 23:10')->today();

        self::assertSame('closed', $today['state']);
        self::assertSame('Fermé · réouverture demain à 10:00', $today['title']);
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
