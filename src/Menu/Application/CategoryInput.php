<?php
namespace App\Menu\Application;

/** Saisie d'une catégorie (création si `id` est null). */
final readonly class CategoryInput
{
    public function __construct(
        public ?int $id,
        public string $label,
        public string $kicker = '',
    ) {}
}
