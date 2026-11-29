<?php
namespace App\Seo\Application;

use App\Opening\Domain\ScheduleRepositoryInterface;
use App\Opening\Domain\SpecialDayRepositoryInterface;
use App\Shared\Domain\Clock;
use App\Shared\Domain\EstablishmentRepositoryInterface;
use App\Shared\Domain\SocialLink;
use App\Shared\Domain\Weekday;

final readonly class StructuredDataBuilder
{
    public function __construct(
        private EstablishmentRepositoryInterface $establishments,
        private ScheduleRepositoryInterface $schedule,
        private string $siteUrl,
        private ?SpecialDayRepositoryInterface $specialDays = null,
        private ?Clock $clock = null,
    ) {}

    /** @return array<string, mixed> */
    public function build(string $imageUrl): array
    {
        $e = $this->establishments->get();
        $base = rtrim($this->siteUrl, '/');

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Restaurant',
            'name' => $e->name(),
            'url' => $base,
            'telephone' => $e->phoneHref(),
            'servesCuisine' => 'Pizza napolitaine',
            'priceRange' => '€€',
            'acceptsReservations' => false,
            'image' => $imageUrl,
            // La carte HTML, toujours en ligne (le PDF peut être masqué).
            'hasMenu' => $base . '/nos-pizzas',
            'address' => $this->address($e->address()),
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => $e->latitude(),
                'longitude' => $e->longitude(),
            ],
            'openingHoursSpecification' => $this->openingHours(),
            // Jours spéciaux à venir : leurs horaires remplacent l'habituel ces jours-là.
            'specialOpeningHoursSpecification' => $this->specialOpeningHours(),
            'sameAs' => array_values(array_map(
                static fn (SocialLink $l) => $l->url(),
                $e->socialLinks(),
            )),
        ];

        // Un lien désactivé (téléphone, réseaux) ne laisse pas de clé vide.
        return array_filter($data, static fn ($value) => $value !== null && $value !== '' && $value !== []);
    }

    /** @return array<string, string> */
    private function address(string $full): array
    {
        $address = ['@type' => 'PostalAddress', 'addressCountry' => 'FR'];

        if (preg_match('/^(.*?),?\s*(\d{5})\s+(.+)$/u', $full, $m) === 1) {
            $address['streetAddress'] = trim($m[1]);
            $address['postalCode'] = $m[2];
            $address['addressLocality'] = trim($m[3]);
        } else {
            $address['streetAddress'] = $full;
        }

        return $address;
    }

    /** @return list<array<string, string>> */
    private function openingHours(): array
    {
        $schedule = $this->schedule->schedule();
        $specs = [];

        foreach (Weekday::cases() as $day) {
            foreach ($schedule->rangesFor($day) as $range) {
                $specs[] = [
                    '@type' => 'OpeningHoursSpecification',
                    'dayOfWeek' => $day->name,
                    'opens' => $this->hm($range->openMinute()),
                    'closes' => $this->hm($range->closeMinute()),
                ];
            }
        }

        return $specs;
    }

    /** @return list<array<string, string>> */
    private function specialOpeningHours(): array
    {
        if ($this->specialDays === null || $this->clock === null) {
            return [];
        }
        $now = $this->clock->now();
        $specs = [];
        foreach ($this->specialDays->specialDays()->all() as $day) {
            if ($day->endsBefore($now)) {
                continue;
            }
            foreach ($day->ranges as $range) {
                $specs[] = [
                    '@type' => 'OpeningHoursSpecification',
                    'validFrom' => $day->from->format('Y-m-d'),
                    'validThrough' => $day->until->format('Y-m-d'),
                    'opens' => $this->hm($range->openMinute()),
                    'closes' => $this->hm($range->closeMinute()),
                ];
            }
        }

        return $specs;
    }

    private function hm(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }
}
