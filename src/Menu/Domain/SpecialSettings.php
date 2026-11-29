<?php
namespace App\Menu\Domain;

/**
 * La pizza du moment telle qu'on l'édite : une seule, active ou non. La photo
 * se gère à part (service photo) et n'est pas touchée par l'enregistrement.
 */
final readonly class SpecialSettings
{
    public const NAME_MAX_LENGTH = 60;
    public const PERIOD_MAX_LENGTH = 40;
    public const PITCH_MAX_LENGTH = 400;
    public const INGREDIENT_MAX_LENGTH = 60;
    public const MAX_INGREDIENTS = 12;
    /** 999,99 € : au-delà, c'est une faute de frappe. */
    public const MAX_PRICE_CENTS = 99999;

    public string $name;
    public ?string $period;
    public ?string $pitch;
    /** @var list<string> */
    public array $ingredients;
    /** @var list<Tag> */
    public array $tags;

    /**
     * @param list<string>     $ingredients lignes vides ignorées
     * @param list<Tag|string> $tags
     *
     * @throws SpecialRejected
     */
    public function __construct(
        public bool $active,
        string $name,
        public int $priceCents,
        ?string $period = null,
        ?string $pitch = null,
        array $ingredients = [],
        array $tags = [],
    ) {
        $this->name = trim($name);
        $this->period = self::optional($period);
        $this->pitch = self::optional($pitch);
        $this->ingredients = array_values(array_filter(array_map('trim', $ingredients), static fn (string $i) => $i !== ''));

        if ($this->name === '') {
            throw new SpecialRejected('Le nom de la pizza est obligatoire.');
        }
        self::max($this->name, self::NAME_MAX_LENGTH, 'Le nom');
        self::max($this->period, self::PERIOD_MAX_LENGTH, 'L’accroche');
        self::max($this->pitch, self::PITCH_MAX_LENGTH, 'La présentation');
        if ($priceCents < 1 || $priceCents > self::MAX_PRICE_CENTS) {
            throw new SpecialRejected('Le prix doit être compris entre 0,01 € et 999,99 €.');
        }
        if (count($this->ingredients) > self::MAX_INGREDIENTS) {
            throw new SpecialRejected(sprintf('%d ingrédients au maximum.', self::MAX_INGREDIENTS));
        }
        foreach ($this->ingredients as $ingredient) {
            self::max($ingredient, self::INGREDIENT_MAX_LENGTH, 'Chaque ingrédient');
        }
        if ($this->active && $this->ingredients === []) {
            throw new SpecialRejected('Une pizza du moment active a besoin d’au moins un ingrédient.');
        }

        $parsed = [];
        foreach ($tags as $tag) {
            $tag = $tag instanceof Tag ? $tag : (Tag::tryFrom($tag) ?? throw new SpecialRejected(sprintf('Étiquette inconnue : « %s ».', $tag)));
            $parsed[$tag->value] = $tag;
        }
        $this->tags = array_values($parsed);
    }

    private static function optional(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' ? null : $value;
    }

    private static function max(?string $value, int $max, string $label): void
    {
        if ($value !== null && mb_strlen($value) > $max) {
            throw new SpecialRejected(sprintf('%s ne peut pas dépasser %d caractères.', $label, $max));
        }
    }
}
