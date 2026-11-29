<?php
namespace App\Tests\Seo\Application;

use App\Opening\Domain\ScheduleRepositoryInterface;
use App\Opening\Domain\SpecialDay;
use App\Opening\Domain\SpecialDayCalendar;
use App\Opening\Domain\SpecialDayRepositoryInterface;
use App\Tests\Support\FrozenClock;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Seo\Application\StructuredDataBuilder;
use App\Shared\Domain\Weekday;
use App\Tests\Support\FixtureEstablishments;
use PHPUnit\Framework\TestCase;

final class StructuredDataBuilderTest extends TestCase
{
    private function builder(string $fixture = 'establishment.yaml', mixed ...$extra): StructuredDataBuilder
    {
        $establishments = new FixtureEstablishments(__DIR__ . '/fixtures/' . $fixture);

        $schedule = new class implements ScheduleRepositoryInterface {
            public function schedule(): WeeklySchedule
            {
                return new WeeklySchedule([
                    Weekday::Tuesday->value => [
                        TimeRange::fromMinutes(600, 870),   // 10:00 – 14:30
                        TimeRange::fromMinutes(1020, 1290), // 17:00 – 21:30
                    ],
                    Weekday::Sunday->value => [
                        TimeRange::fromMinutes(1080, 1290), // 18:00 – 21:30
                    ],
                ]);
            }
        };

        return new StructuredDataBuilder($establishments, $schedule, 'https://giulia-pizza-gorges.fr', ...$extra);
    }

    public function test_upcoming_special_days_are_published_as_special_opening_hours(): void
    {
        $days = new class implements SpecialDayRepositoryInterface {
            public function specialDays(): SpecialDayCalendar
            {
                $d = static fn (string $s) => new \DateTimeImmutable($s, new \DateTimeZone('Europe/Paris'));

                return new SpecialDayCalendar([
                    new SpecialDay(null, $d('2026-11-01'), $d('2026-11-01'), [TimeRange::fromMinutes(1080, 1320)]), // passé
                    new SpecialDay(null, $d('2026-12-24'), $d('2026-12-26'), [TimeRange::fromMinutes(1080, 1440)]),
                ]);
            }
        };
        $builder = $this->builder('establishment.yaml', $days, new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00')));

        self::assertSame([[
            '@type' => 'OpeningHoursSpecification', 'validFrom' => '2026-12-24', 'validThrough' => '2026-12-26', 'opens' => '18:00', 'closes' => '24:00',
        ]], $builder->build('https://giulia-pizza-gorges.fr/img.png')['specialOpeningHoursSpecification']);
        self::assertArrayNotHasKey('specialOpeningHoursSpecification', $this->builder()->build('https://giulia-pizza-gorges.fr/img.png'), 'aucun jour spécial : pas de clé');
    }

    public function test_it_builds_a_restaurant_with_nap_and_geo(): void
    {
        $data = $this->builder()->build('https://giulia-pizza-gorges.fr/img.png');

        self::assertSame('https://schema.org', $data['@context']);
        self::assertSame('Restaurant', $data['@type']);
        self::assertSame('Giulia', $data['name']);
        self::assertSame('+33285528742', $data['telephone']);
        self::assertSame(47.1002191, $data['geo']['latitude']);
        self::assertSame(-1.3070557, $data['geo']['longitude']);
        self::assertSame('https://giulia-pizza-gorges.fr/img.png', $data['image']);
        self::assertSame('https://giulia-pizza-gorges.fr/nos-pizzas', $data['hasMenu']);
    }

    public function test_it_splits_the_french_address(): void
    {
        $address = $this->builder()->build('https://x/i.png')['address'];

        self::assertSame('PostalAddress', $address['@type']);
        self::assertSame('44190', $address['postalCode']);
        self::assertSame('Gorges', $address['addressLocality']);
        self::assertSame('FR', $address['addressCountry']);
        self::assertStringContainsString('Cité des Sports', $address['streetAddress']);
    }

    public function test_it_maps_opening_hours_from_the_schedule(): void
    {
        $hours = $this->builder()->build('https://x/i.png')['openingHoursSpecification'];

        self::assertCount(3, $hours);
        self::assertSame('OpeningHoursSpecification', $hours[0]['@type']);
        self::assertSame('Tuesday', $hours[0]['dayOfWeek']);
        self::assertSame('10:00', $hours[0]['opens']);
        self::assertSame('14:30', $hours[0]['closes']);
    }

    public function test_it_lists_social_profiles_and_omits_ratings(): void
    {
        $data = $this->builder()->build('https://x/i.png');

        self::assertContains('https://www.instagram.com/giulia_pizza_gorges/', $data['sameAs']);
        self::assertContains('https://www.facebook.com/GiuliaPizzaGorges/', $data['sameAs']);
        self::assertArrayNotHasKey('aggregateRating', $data);
    }

    public function test_disabled_links_leave_no_empty_key(): void
    {
        $data = $this->builder('establishment_disabled.yaml')->build('https://x/i.png');

        self::assertArrayNotHasKey('telephone', $data);
        self::assertArrayNotHasKey('sameAs', $data);
        // La carte HTML reste annoncée même quand le PDF est masqué.
        self::assertSame('https://giulia-pizza-gorges.fr/nos-pizzas', $data['hasMenu']);
    }
}
