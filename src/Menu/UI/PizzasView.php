<?php

namespace App\Menu\UI;

use App\Menu\Domain\Allergen;
use App\Menu\Domain\Pizza;
use App\Menu\Domain\PizzaRecord;
use App\Menu\Domain\PizzaStoreInterface;
use App\Menu\Domain\Tag;
use App\Shared\Domain\Money;
use App\Shared\Domain\Clock;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Mise en forme de l'écran Pizzas (CNT-01) : sections de la carte et leurs
 * lignes (badges, recherche, filtre), formulaire du tiroir.
 */
final readonly class PizzasView
{
    /** Libellés du règlement INCO (annexe II), tels que la planche les écrit. */
    public const ALLERGEN_LABELS = [
        'gluten' => 'Gluten', 'crustaces' => 'Crustacés', 'oeufs' => 'Œufs', 'poissons' => 'Poissons',
        'arachides' => 'Arachides', 'soja' => 'Soja', 'lait' => 'Lait', 'fruits-a-coque' => 'Fruits à coque',
        'celeri' => 'Céleri', 'moutarde' => 'Moutarde', 'sesame' => 'Graines de sésame',
        'sulfites' => 'Anhydride sulfureux et sulfites', 'lupin' => 'Lupin', 'mollusques' => 'Mollusques',
    ];
    public const FILTERS = ['toutes', 'en-ligne', 'masquees'];

    public function __construct(private PizzaStoreInterface $store, private Clock $clock) {}

    /**
     * @return array{sections: list<array<string, mixed>>, counts: array<string, int>, total: int, missingAllergens: int, signature: ?string}
     */
    public function lists(string $query = '', string $filter = 'toutes'): array
    {
        $pizzas = $this->store->pizzas();
        $needle = self::normalize($query);
        $sections = [];
        foreach ($this->store->sections() as $section) {
            $rows = [];
            foreach ($pizzas as $p) {
                if ($p->details->sectionId !== $section->id) {
                    continue;
                }
                $row = $this->row($p);
                $row['hidden'] = ($needle !== '' && !str_contains($row['search'], $needle))
                    || ($filter === 'en-ligne' && !$p->active) || ($filter === 'masquees' && $p->active);
                $rows[] = $row;
            }
            $sections[] = ['id' => $section->id, 'label' => $section->label, 'kicker' => $section->kicker, 'rows' => $rows];
        }
        $active = count(array_filter($pizzas, static fn (PizzaRecord $p) => $p->active));
        $signature = array_values(array_filter($pizzas, static fn (PizzaRecord $p) => $p->details->signature))[0] ?? null;

        return [
            'sections' => $sections,
            'counts' => ['toutes' => count($pizzas), 'en-ligne' => $active, 'masquees' => count($pizzas) - $active],
            'total' => count($pizzas),
            'missingAllergens' => count(array_filter($pizzas, static fn (PizzaRecord $p) => $p->details->allergens === [])),
            'signature' => $signature?->details->name,
            'signatureId' => $signature?->id,
        ];
    }

    /** @return array<string, mixed> le formulaire du tiroir pour une pizza existante */
    public function form(PizzaRecord $p): array
    {
        $d = $p->details;

        return [
            'id' => $p->id,
            'section' => $d->sectionId,
            'name' => $d->name,
            'price' => Money::fromCents($d->priceCents)->amount(),
            'diameter' => $d->diameterCm === Pizza::STANDARD_DIAMETER_CM ? '' : (string) $d->diameterCm,
            'ingredients' => $d->ingredients,
            'tags' => array_map(static fn (Tag $t) => $t->value, $d->tags),
            'allergens' => array_map(static fn (Allergen $a) => $a->value, $d->allergens),
            'active' => $p->active,
            'signature' => $d->signature,
            'photo' => $p->photo,
            'updated' => $p->updatedAt === null ? null : 'modifiée le ' . $this->shortDate($p->updatedAt),
        ];
    }

    /** @return array<string, mixed> le formulaire vide d'une nouvelle pizza */
    public function blank(): array
    {
        return [
            'id' => null, 'section' => $this->store->sections()[0]->id ?? 0, 'name' => '', 'price' => '', 'diameter' => '',
            'ingredients' => [], 'tags' => [], 'allergens' => [], 'active' => true, 'signature' => false, 'photo' => null, 'updated' => null,
        ];
    }

    public function sectionLabel(int $id): string
    {
        foreach ($this->store->sections() as $s) {
            if ($s->id === $id) {
                return $s->label;
            }
        }

        return '';
    }

    /** Recherche sans accents ni casse. */
    public static function normalize(string $text): string
    {
        return mb_strtolower((string) (new AsciiSlugger('fr'))->slug(trim($text), ' '));
    }

    /** @return array<string, mixed> */
    private function row(PizzaRecord $p): array
    {
        $d = $p->details;
        $badges = [];
        if ($d->signature) {
            $badges[] = ['label' => 'Signature', 'class' => 'ui-badge ui-badge--brand'];
        }
        foreach ($d->tags as $tag) {
            $badges[] = ['label' => $tag === Tag::Vegetarian ? 'Végé' : $tag->label(), 'class' => 'ui-tag'];
        }
        if ($d->diameterCm !== Pizza::STANDARD_DIAMETER_CM) {
            $badges[] = ['label' => $d->diameterCm . ' cm', 'class' => 'ui-tag'];
        }
        if ($d->allergens === []) {
            $badges[] = ['label' => 'Allergènes à renseigner', 'class' => 'ui-tag ui-tag--warn'];
        }

        return [
            'id' => $p->id,
            'name' => $d->name,
            'desc' => implode(', ', $d->ingredients),
            'price' => Money::fromCents($d->priceCents)->format(),
            'photo' => $p->photo,
            'active' => $p->active,
            'badges' => $badges,
            'search' => self::normalize($d->name . ' ' . implode(' ', $d->ingredients)),
        ];
    }

    /** « 29 nov. » (l'année si ce n'est pas l'année en cours) */
    private function shortDate(\DateTimeImmutable $d): string
    {
        $d = $d->setTimezone(new \DateTimeZone('Europe/Paris'));
        $months = [1 => 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
        $year = $d->format('Y') === $this->clock->now()->format('Y') ? '' : ' ' . $d->format('Y');

        return ($d->format('j') === '1' ? '1er' : $d->format('j')) . ' ' . $months[(int) $d->format('n')] . $year;
    }
}
