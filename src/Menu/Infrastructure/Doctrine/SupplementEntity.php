<?php

namespace App\Menu\Infrastructure\Doctrine;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Supplément commun à toutes les pizzas (« Burrata +4,00 € »). */
#[ORM\Entity]
#[ORM\Table(name: 'supplement')]
class SupplementEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 60)]
        public string $name,
        #[ORM\Column]
        public int $priceCents,
        #[ORM\Column]
        public int $position,
        #[ORM\Column(length: 200, nullable: true)]
        public ?string $detail = null,
        /** Enregistrement de la liste depuis le dashboard (null : reprise initiale). */
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $updatedAt = null,
        #[ORM\Column(length: 254, nullable: true)]
        public ?string $updatedBy = null,
    ) {}
}
