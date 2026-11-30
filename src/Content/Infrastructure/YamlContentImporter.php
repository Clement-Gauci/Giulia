<?php

namespace App\Content\Infrastructure;

use App\Menu\Domain\Tag;
use App\Menu\Infrastructure\Doctrine\CategoryEntity;
use App\Menu\Infrastructure\Doctrine\MonthlySpecialEntity;
use App\Menu\Infrastructure\Doctrine\PizzaEntity;
use App\Menu\Infrastructure\Doctrine\SupplementEntity;
use App\Opening\Domain\ClosurePeriod;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\ScheduleRules;
use App\Opening\Infrastructure\Doctrine\ClosureEntity;
use App\Opening\Infrastructure\Doctrine\SpecialDayEntity;
use App\Opening\Infrastructure\Doctrine\OpeningSlotEntity;
use App\Shared\Domain\Weekday;
use App\Shared\Infrastructure\Doctrine\AnnouncementEntity;
use App\Shared\Infrastructure\Doctrine\SiteSettingsEntity;
use App\Shared\Infrastructure\Doctrine\SocialLinkEntity;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Yaml\Yaml;

/**
 * Reprise des contenus du site depuis un dossier de fichiers YAML (format
 * historique de config/giulia) vers la base.
 *
 * Fichiers lus : menu, supplements, special, hours, closures, announcement et
 * establishment (seulement ses coordonnées et liens). Les valeurs passent par
 * les objets du domaine pour être validées comme le site les lirait.
 */
final class YamlContentImporter
{
    /** Tables remplies par l'import, dans l'ordre où on peut les vider. */
    private const ENTITIES = [
        PizzaEntity::class, CategoryEntity::class, SupplementEntity::class, MonthlySpecialEntity::class,
        OpeningSlotEntity::class, ClosureEntity::class, SpecialDayEntity::class,
        AnnouncementEntity::class, SiteSettingsEntity::class, SocialLinkEntity::class,
    ];

    private const DAYS = [
        'monday' => Weekday::Monday, 'tuesday' => Weekday::Tuesday, 'wednesday' => Weekday::Wednesday,
        'thursday' => Weekday::Thursday, 'friday' => Weekday::Friday, 'saturday' => Weekday::Saturday,
        'sunday' => Weekday::Sunday,
    ];

    public function __construct(private EntityManagerInterface $em) {}

    public function hasContent(): bool
    {
        foreach (self::ENTITIES as $class) {
            if ($this->em->getRepository($class)->count([]) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Remplace tout le contenu par celui du dossier, en une transaction.
     *
     * @return array<string, int> nombre de lignes importées par table
     */
    public function import(string $dir): array
    {
        $read = static function (string $name) use ($dir): mixed {
            $file = $dir . '/' . $name . '.yaml';
            if (!is_file($file)) {
                throw new \RuntimeException(sprintf('Fichier de reprise introuvable : %s', $file));
            }

            return Yaml::parseFile($file);
        };
        $sources = [
            'menu' => $read('menu'), 'supplements' => $read('supplements'), 'special' => $read('special'),
            'hours' => $read('hours'), 'closures' => $read('closures') ?? [],
            'announcement' => $read('announcement'), 'establishment' => $read('establishment'),
        ];
        // Facultatif : jours spéciaux (horaires exceptionnels), absents de la reprise initiale.
        $specialDays = is_file($dir . '/special_days.yaml') ? (Yaml::parseFile($dir . '/special_days.yaml') ?? []) : null;

        return $this->em->wrapInTransaction(function () use ($sources, $specialDays): array {
            foreach (self::ENTITIES as $class) {
                $this->em->createQueryBuilder()->delete($class, 'e')->getQuery()->execute();
            }

            $counts = [
                'pizza' => $this->importMenu($sources['menu']),
                'supplement' => $this->importSupplements($sources['supplements']),
                'monthly_special' => $this->importSpecial($sources['special']),
                'opening_slot' => $this->importHours($sources['hours']),
                'closure' => $this->importClosures($sources['closures']),
                'announcement' => $this->importAnnouncement($sources['announcement']),
                'social_link' => $this->importSettings($sources['establishment']),
            ];
            if ($specialDays !== null) {
                $counts['special_day'] = $this->importSpecialDays($specialDays);
            }
            $this->em->flush();
            $this->em->clear();

            return $counts;
        });
    }

    private function importMenu(array $menu): int
    {
        $slugger = new AsciiSlugger('fr');
        $count = 0;
        foreach ($menu['categories'] as $c => $cat) {
            $category = new CategoryEntity($cat['kicker'], $cat['label'], $c);
            $this->em->persist($category);
            foreach ($cat['pizzas'] as $p => $pizza) {
                $this->em->persist(new PizzaEntity(
                    $category,
                    strtolower((string) $slugger->slug($pizza['name'])),
                    $pizza['name'],
                    $p,
                    (int) $pizza['price'],
                    array_values($pizza['ingredients'] ?? []),
                    self::tags($pizza['tags'] ?? []),
                    array_values($pizza['allergens'] ?? []),
                    (bool) ($pizza['signature'] ?? false),
                    isset($pizza['photo']) ? (string) $pizza['photo'] : null,
                    (int) ($pizza['diameter_cm'] ?? \App\Menu\Domain\Pizza::STANDARD_DIAMETER_CM),
                ));
                ++$count;
            }
        }

        return $count;
    }

    private function importSupplements(array $supplements): int
    {
        foreach (array_values($supplements) as $i => $s) {
            $items = array_values(array_map('strval', $s['items'] ?? []));
            $this->em->persist(new SupplementEntity($s['name'], (int) $s['price'], $i, $items, $items === [] ? null : implode(' · ', $items)));
        }

        return count($supplements);
    }

    private function importSpecial(array $s): int
    {
        $this->em->persist(new MonthlySpecialEntity(
            (bool) ($s['active'] ?? false),
            $s['name'],
            (int) $s['price'],
            $s['period'] ?? null,
            $s['pitch'] ?? null,
            array_values($s['ingredients'] ?? []),
            self::tags($s['tags'] ?? []),
            isset($s['photo']) ? (string) $s['photo'] : null,
        ));

        return 1;
    }

    private function importHours(array $hours): int
    {
        $count = 0;
        foreach (self::DAYS as $key => $day) {
            foreach ($hours[$key] ?? [] as $slot) {
                $range = TimeRange::fromMinutes(self::minutes($slot['open']), self::minutes($slot['close']));
                $this->em->persist(new OpeningSlotEntity($day->value, $range->openMinute(), $range->closeMinute()));
                ++$count;
            }
        }

        return $count;
    }

    private function importClosures(array $closures): int
    {
        foreach ($closures as $row) {
            $from = new \DateTimeImmutable($row['from']);
            $until = new \DateTimeImmutable($row['until']);
            new ClosurePeriod($from, $until); // valide l'ordre des dates
            $this->em->persist(new ClosureEntity($from, $until, $row['reason'] ?? null));
        }

        return count($closures);
    }

    /** @param list<array{from: string, until: string, slots: list<array{string, string}>}> $days */
    private function importSpecialDays(array $days): int
    {
        foreach ($days as $row) {
            $ranges = ScheduleRules::ranges($row['slots'], 'Jour spécial du ' . $row['from']);
            $this->em->persist(new SpecialDayEntity(
                new \DateTimeImmutable($row['from']),
                new \DateTimeImmutable($row['until']),
                array_map(static fn ($r) => [$r->openMinute(), $r->closeMinute()], $ranges),
                reason: $row['reason'] ?? null,
            ));
        }

        return count($days);
    }

    private function importAnnouncement(array $a): int
    {
        $this->em->persist(new AnnouncementEntity(
            (bool) ($a['active'] ?? false),
            (string) ($a['title'] ?? ''),
            (string) ($a['text'] ?? ''),
            isset($a['starts_on']) ? new \DateTimeImmutable($a['starts_on']) : null,
            isset($a['ends_on']) ? new \DateTimeImmutable($a['ends_on']) : null,
        ));

        return 1;
    }

    /** Coordonnées et liens ; renvoie le nombre de réseaux sociaux. */
    private function importSettings(array $e): int
    {
        // Interrupteurs facultatifs (`*_active`, `active` par réseau) : actifs
        // s'ils sont absents, comme dans la reprise des contenus réels.
        $active = static fn (array $data, string $key): bool => (bool) ($data[$key] ?? true);
        $this->em->persist(new SiteSettingsEntity(
            $e['phone'], $e['phone_href'], $e['email'],
            $e['order_url'], $e['directions_url'], $e['google_reviews_url'], $e['whatsapp_url'],
            $active($e, 'order_active'), $active($e, 'directions_active'),
            $active($e, 'google_reviews_active'), $active($e, 'whatsapp_active'),
            $active($e, 'phone_active'), $active($e, 'email_active'), $active($e, 'menu_pdf_active'),
            (string) ($e['hours_note'] ?? ''), $active($e, 'hours_note_active'),
            self::required($e, 'publication_director'),
        ));
        foreach (array_values($e['social_links'] ?? []) as $i => $l) {
            $this->em->persist(new SocialLinkEntity($l['label'], $l['url'], $l['icon'], $i, $active($l, 'active')));
        }

        return count($e['social_links'] ?? []);
    }

    /** Valeur texte obligatoire de la reprise (mention légale, par exemple). */
    private static function required(array $data, string $key): string
    {
        $value = trim((string) ($data[$key] ?? ''));
        if ($value === '') {
            throw new \RuntimeException(sprintf('Reprise : « %s » est obligatoire et ne peut pas être vide.', $key));
        }

        return $value;
    }

    /** @return list<string> */
    private static function tags(array $tags): array
    {
        return array_map(static fn (string $t) => Tag::from($t)->value, array_values($tags));
    }

    private static function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $h * 60 + $m;
    }
}
