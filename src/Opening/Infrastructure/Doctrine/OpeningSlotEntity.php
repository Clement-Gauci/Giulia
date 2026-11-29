<?php

namespace App\Opening\Infrastructure\Doctrine;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Créneau d'ouverture hebdomadaire, en minutes depuis minuit. */
#[ORM\Entity]
#[ORM\Table(name: 'opening_slot')]
#[ORM\Index(columns: ['weekday'])]
class OpeningSlotEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    public function __construct(
        /** Valeur de App\Shared\Domain\Weekday (1 = lundi … 7 = dimanche). */
        #[ORM\Column(type: Types::SMALLINT)]
        public int $weekday,
        #[ORM\Column(type: Types::SMALLINT)]
        public int $opensAt,
        #[ORM\Column(type: Types::SMALLINT)]
        public int $closesAt,
        /** Enregistrement de la semaine depuis le dashboard (null : reprise initiale). */
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $updatedAt = null,
        #[ORM\Column(length: 254, nullable: true)]
        public ?string $updatedBy = null,
    ) {}
}
