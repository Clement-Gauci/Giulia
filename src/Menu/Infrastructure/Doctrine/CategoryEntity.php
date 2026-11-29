<?php

namespace App\Menu\Infrastructure\Doctrine;

use Doctrine\ORM\Mapping as ORM;

/** Section de la carte (« Base sauce tomate »…), dans l'ordre d'affichage. */
#[ORM\Entity]
#[ORM\Table(name: 'category')]
class CategoryEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 60)]
        public string $kicker,
        #[ORM\Column(length: 60)]
        public string $label,
        #[ORM\Column]
        public int $position,
        #[ORM\Column(nullable: true)]
        public ?\DateTimeImmutable $updatedAt = null,
        #[ORM\Column(length: 254, nullable: true)]
        public ?string $updatedBy = null,
    ) {}
}
