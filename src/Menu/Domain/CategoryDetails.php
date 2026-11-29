<?php
namespace App\Menu\Domain;

/**
 * Ce qu'on édite d'une catégorie de la carte : titre (« Base sauce tomate »,
 * obligatoire) et surtitre (« Base San Marzano », facultatif), affichés sur
 * « Nos pizzas ». Aucune adresse du site n'en dépend : renommer est sans risque.
 */
final readonly class CategoryDetails
{
    public const LABEL_MAX_LENGTH = 60;
    public const KICKER_MAX_LENGTH = 60;
    /** Une carte lisible, et un budget borné. */
    public const MAX_CATEGORIES = 8;

    public string $label;
    public string $kicker;

    /** @throws CategoryRejected */
    public function __construct(string $label, string $kicker = '')
    {
        $this->label = trim($label);
        $this->kicker = trim($kicker);
        if ($this->label === '') {
            throw new CategoryRejected('Saisissez le titre de la catégorie.');
        }
        if (mb_strlen($this->label) > self::LABEL_MAX_LENGTH) {
            throw new CategoryRejected(sprintf('« %s » : le titre ne peut pas dépasser %d caractères.', mb_substr($this->label, 0, 20) . '…', self::LABEL_MAX_LENGTH));
        }
        if (mb_strlen($this->kicker) > self::KICKER_MAX_LENGTH) {
            throw new CategoryRejected(sprintf('« %s » : le surtitre ne peut pas dépasser %d caractères.', $this->label, self::KICKER_MAX_LENGTH));
        }
    }
}
