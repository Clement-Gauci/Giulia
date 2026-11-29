<?php

namespace App\Recette;

use App\Menu\Domain\MenuSection;
use App\Menu\Domain\PizzaRecord;
use App\Menu\Domain\PizzaDetails;
use App\Menu\Domain\PizzaStoreInterface;
use App\Menu\Domain\SupplementLine;
use App\Opening\Domain\ClosureCalendar;
use App\Opening\Domain\ClosureRepositoryInterface;
use App\Opening\Domain\ScheduleRules;
use App\Opening\Domain\WeeklySchedule;
use App\Shared\Domain\SiteSettings;
use App\Shared\Domain\SocialLinkSettings;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Données de démonstration de la recette, SANS base : les vrais contenus du
 * site, lus dans les fichiers de reprise du dépôt (migrations/reprise), qui
 * servent aussi à remplir une base neuve. La recette marche donc partout,
 * même là où aucune base n'existe.
 */
final readonly class RecetteData
{
    private const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    public function __construct(
        #[Autowire('%kernel.project_dir%/migrations/reprise')]
        private string $dir,
    ) {}

    /** La carte, en lecture seule (toute écriture est refusée). */
    public function pizzaStore(): PizzaStoreInterface
    {
        $sections = [];
        $records = [];
        $id = 0;
        foreach ($this->yaml('menu.yaml')['categories'] as $s => $category) {
            $sections[] = new MenuSection($s + 1, $category['kicker'], $category['label']);
            foreach ($category['pizzas'] as $position => $p) {
                $details = new PizzaDetails($s + 1, $p['name'], $p['price'], $p['ingredients'], $p['tags'] ?? [], $p['allergens'] ?? [], $p['signature'] ?? false, $p['diameter_cm'] ?? null);
                $records[] = new PizzaRecord(++$id, self::slug($p['name']), $details, true, $p['photo'] ?? null, $position, new \DateTimeImmutable('2026-11-12 10:00', new \DateTimeZone('Europe/Paris')));
            }
        }

        return new RecettePizzaStore($sections, $records);
    }

    public function schedule(): WeeklySchedule
    {
        $days = [];
        foreach (self::DAYS as $i => $day) {
            $slots = array_map(static fn (array $r) => [$r['open'], $r['close']], $this->yaml('hours.yaml')[$day] ?? []);
            $days[$i + 1] = ['open' => $slots !== [], 'slots' => $slots];
        }

        return ScheduleRules::build($days);
    }

    /** Aucune fermeture : la recette des horaires ne dépend pas du calendrier. */
    public function noClosures(): ClosureRepositoryInterface
    {
        return new class implements ClosureRepositoryInterface {
            public function closures(): ClosureCalendar
            {
                return new ClosureCalendar([]);
            }
        };
    }

    /** @return list<SupplementLine> */
    public function supplements(): array
    {
        return array_map(static fn (array $l) => new SupplementLine($l['name'], $l['price'], $l['detail'] ?? null), $this->yaml('supplements.yaml'));
    }

    public function siteSettings(): SiteSettings
    {
        $e = $this->yaml('establishment.yaml');

        return new SiteSettings(
            $e['phone'], $e['email'], $e['publication_director'],
            $e['order_url'], $e['directions_url'], $e['google_reviews_url'], $e['whatsapp_url'],
            socialLinks: array_map(static fn (array $l) => new SocialLinkSettings($l['label'], $l['url'], $l['icon']), $e['social_links'] ?? []),
        );
    }

    public function hoursNote(): string
    {
        return (string) ($this->yaml('establishment.yaml')['hours_note'] ?? '');
    }

    /** @return array<mixed> */
    private function yaml(string $file): array
    {
        return Yaml::parseFile($this->dir . '/' . $file);
    }

    private static function slug(string $name): string
    {
        return strtolower((string) (new \Symfony\Component\String\Slugger\AsciiSlugger('fr'))->slug($name));
    }
}
