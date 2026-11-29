<?php
namespace App\Menu\Domain;

/** Une ligne de la liste des suppléments, telle qu'on l'édite. */
final readonly class SupplementLine
{
    public const NAME_MAX_LENGTH = 60;
    public const MAX_ITEMS = 15;
    public const ITEM_MAX_LENGTH = 60;
    /** 99,99 € : au-delà, c'est une faute de frappe. */
    public const MAX_PRICE_CENTS = 9999;

    public string $name;
    /** @var list<string> éléments de la catégorie de prix (« champignons », « olives taggiasche »…), dans l'ordre */
    public array $items;

    /**
     * @param list<string> $items
     *
     * @throws SupplementsRejected
     */
    public function __construct(string $name, public int $priceCents, array $items = [])
    {
        $this->name = trim($name);
        if ($this->name === '') {
            throw new SupplementsRejected('Chaque supplément a besoin d’un nom.');
        }
        if (mb_strlen($this->name) > self::NAME_MAX_LENGTH) {
            throw new SupplementsRejected(sprintf('« %s » : le nom ne peut pas dépasser %d caractères.', mb_substr($this->name, 0, 20) . '…', self::NAME_MAX_LENGTH));
        }
        if ($priceCents < 1 || $priceCents > self::MAX_PRICE_CENTS) {
            throw new SupplementsRejected(sprintf('« %s » : le prix doit être compris entre 0,01 € et 99,99 €.', $this->name));
        }
        if (count($items) > self::MAX_ITEMS) {
            throw new SupplementsRejected(sprintf('« %s » : %d éléments au plus.', $this->name, self::MAX_ITEMS));
        }
        $clean = [];
        $seen = [];
        foreach (array_values($items) as $item) {
            $item = trim((string) $item);
            if ($item === '') {
                throw new SupplementsRejected(sprintf('« %s » : un élément est vide.', $this->name));
            }
            if (mb_strlen($item) > self::ITEM_MAX_LENGTH) {
                throw new SupplementsRejected(sprintf('« %s » : « %s » dépasse %d caractères.', $this->name, mb_substr($item, 0, 20) . '…', self::ITEM_MAX_LENGTH));
            }
            $key = mb_strtolower($item);
            if (isset($seen[$key])) {
                throw new SupplementsRejected(sprintf('« %s » : « %s » figure deux fois.', $this->name, $item));
            }
            $seen[$key] = true;
            $clean[] = $item;
        }
        $this->items = $clean;
    }
}
