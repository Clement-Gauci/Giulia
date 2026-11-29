<?php

namespace App\Menu\Infrastructure\Doctrine;

use App\Menu\Domain\Pizza;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Pizza de la carte. Le slug est stocké et figé : il fait l'URL de la fiche
 * et figure dans le sitemap, il ne suit donc pas un changement de nom.
 */
#[ORM\Entity]
#[ORM\Table(name: 'pizza')]
#[ORM\Index(columns: ['category_id', 'position'])]
class PizzaEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    /**
     * @param list<string> $ingredients
     * @param list<string> $tags        valeurs de App\Menu\Domain\Tag
     * @param list<string> $allergens
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public CategoryEntity $category,
        #[ORM\Column(length: 80, unique: true)]
        public string $slug,
        #[ORM\Column(length: 60)]
        public string $name,
        #[ORM\Column]
        public int $position,
        #[ORM\Column]
        public int $priceCents,
        #[ORM\Column(type: Types::JSON)]
        public array $ingredients = [],
        #[ORM\Column(type: Types::JSON)]
        public array $tags = [],
        #[ORM\Column(type: Types::JSON)]
        public array $allergens = [],
        #[ORM\Column]
        public bool $signature = false,
        #[ORM\Column(length: 80, nullable: true)]
        public ?string $photo = null,
        #[ORM\Column(type: Types::SMALLINT)]
        public int $diameterCm = Pizza::STANDARD_DIAMETER_CM,
        #[ORM\Column]
        public bool $active = true,
        /** Dernière modification depuis le dashboard (null : reprise initiale). */
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $updatedAt = null,
        #[ORM\Column(length: 254, nullable: true)]
        public ?string $updatedBy = null,
    ) {}
}
