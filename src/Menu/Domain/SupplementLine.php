<?php
namespace App\Menu\Domain;

/** Une ligne de la liste des suppléments, telle qu'on l'édite. */
final readonly class SupplementLine
{
    public const NAME_MAX_LENGTH = 60;
    public const DETAIL_MAX_LENGTH = 200;
    /** 99,99 € : au-delà, c'est une faute de frappe. */
    public const MAX_PRICE_CENTS = 9999;

    public string $name;
    public ?string $detail;

    /** @throws SupplementsRejected */
    public function __construct(string $name, public int $priceCents, ?string $detail = null)
    {
        $this->name = trim($name);
        $detail = $detail === null ? '' : trim($detail);
        $this->detail = $detail === '' ? null : $detail;

        if ($this->name === '') {
            throw new SupplementsRejected('Chaque supplément a besoin d’un nom.');
        }
        if (mb_strlen($this->name) > self::NAME_MAX_LENGTH) {
            throw new SupplementsRejected(sprintf('« %s » : le nom ne peut pas dépasser %d caractères.', mb_substr($this->name, 0, 20) . '…', self::NAME_MAX_LENGTH));
        }
        if ($priceCents < 1 || $priceCents > self::MAX_PRICE_CENTS) {
            throw new SupplementsRejected(sprintf('« %s » : le prix doit être compris entre 0,01 € et 99,99 €.', $this->name));
        }
        if ($this->detail !== null && mb_strlen($this->detail) > self::DETAIL_MAX_LENGTH) {
            throw new SupplementsRejected(sprintf('« %s » : le détail ne peut pas dépasser %d caractères.', $this->name, self::DETAIL_MAX_LENGTH));
        }
    }
}
