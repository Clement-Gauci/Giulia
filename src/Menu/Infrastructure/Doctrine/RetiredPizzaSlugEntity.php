<?php

namespace App\Menu\Infrastructure\Doctrine;

use Doctrine\ORM\Mapping as ORM;

/**
 * Adresse d'une pizza supprimée : sa fiche /nos-pizzas/{slug} redirige (301)
 * vers la carte au lieu de répondre 404, pour garder le référencement.
 */
#[ORM\Entity]
#[ORM\Table(name: 'retired_pizza_slug')]
class RetiredPizzaSlugEntity
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 80)]
        public string $slug,
        #[ORM\Column]
        public \DateTimeImmutable $retiredAt,
    ) {}
}
