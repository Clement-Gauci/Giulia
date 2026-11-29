<?php
namespace App\Menu\Domain;

/**
 * Ce qu'on édite d'une pizza (ni son slug, figé, ni sa photo, ni sa place).
 * Toutes les règles de saisie sont ici.
 */
final readonly class PizzaDetails
{
    public const NAME_MAX_LENGTH = 60;
    public const INGREDIENT_MAX_LENGTH = 60;
    public const MAX_INGREDIENTS = 12;
    public const MAX_PRICE_CENTS = 99999;
    public const MIN_DIAMETER_CM = 20;
    public const MAX_DIAMETER_CM = 60;

    public string $name;
    /** @var list<string> */
    public array $ingredients;
    /** @var list<Tag> */
    public array $tags;
    /** @var list<Allergen> */
    public array $allergens;
    public int $diameterCm;

    /**
     * @param list<string>          $ingredients lignes vides ignorées
     * @param list<Tag|string>      $tags
     * @param list<Allergen|string> $allergens
     * @param int|null              $diameterCm  null : diamètre standard de la carte
     *
     * @throws PizzaRejected
     */
    public function __construct(
        public int $sectionId,
        string $name,
        public int $priceCents,
        array $ingredients,
        array $tags = [],
        array $allergens = [],
        public bool $signature = false,
        ?int $diameterCm = null,
    ) {
        $this->name = trim($name);
        $this->ingredients = array_values(array_filter(array_map('trim', $ingredients), static fn (string $i) => $i !== ''));
        $this->diameterCm = $diameterCm ?? Pizza::STANDARD_DIAMETER_CM;

        if ($this->name === '') {
            throw new PizzaRejected('Le nom de la pizza est obligatoire.');
        }
        if (mb_strlen($this->name) > self::NAME_MAX_LENGTH) {
            throw new PizzaRejected(sprintf('Le nom ne peut pas dépasser %d caractères.', self::NAME_MAX_LENGTH));
        }
        if ($priceCents < 1 || $priceCents > self::MAX_PRICE_CENTS) {
            throw new PizzaRejected('Le prix doit être compris entre 0,01 € et 999,99 €.');
        }
        if ($this->ingredients === []) {
            throw new PizzaRejected('Une pizza a besoin d’au moins un ingrédient.');
        }
        if (count($this->ingredients) > self::MAX_INGREDIENTS) {
            throw new PizzaRejected(sprintf('%d ingrédients au maximum.', self::MAX_INGREDIENTS));
        }
        foreach ($this->ingredients as $ingredient) {
            if (mb_strlen($ingredient) > self::INGREDIENT_MAX_LENGTH) {
                throw new PizzaRejected(sprintf('Chaque ingrédient ne peut pas dépasser %d caractères.', self::INGREDIENT_MAX_LENGTH));
            }
        }
        if ($this->diameterCm < self::MIN_DIAMETER_CM || $this->diameterCm > self::MAX_DIAMETER_CM) {
            throw new PizzaRejected(sprintf('Le diamètre doit être compris entre %d et %d cm.', self::MIN_DIAMETER_CM, self::MAX_DIAMETER_CM));
        }

        $parsedTags = [];
        foreach ($tags as $tag) {
            $tag = $tag instanceof Tag ? $tag : (Tag::tryFrom($tag) ?? throw new PizzaRejected(sprintf('Étiquette inconnue : « %s ».', $tag)));
            $parsedTags[$tag->value] = $tag;
        }
        $this->tags = array_values($parsedTags);

        $parsedAllergens = [];
        foreach ($allergens as $allergen) {
            $allergen = $allergen instanceof Allergen ? $allergen : (Allergen::tryFrom($allergen) ?? throw new PizzaRejected(sprintf('Allergène inconnu : « %s ».', $allergen)));
            $parsedAllergens[$allergen->value] = $allergen;
        }
        // Ordre de l'annexe II, quel que soit l'ordre de saisie.
        $this->allergens = array_values(array_filter(Allergen::cases(), static fn (Allergen $a) => isset($parsedAllergens[$a->value])));
    }
}
