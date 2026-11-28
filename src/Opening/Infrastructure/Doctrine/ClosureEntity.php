<?php

namespace App\Opening\Infrastructure\Doctrine;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Fermeture exceptionnelle, du `startsOn` au `endsOn` INCLUS. */
#[ORM\Entity]
#[ORM\Table(name: 'closure')]
#[ORM\Index(columns: ['ends_on'])]
class ClosureEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public \DateTimeImmutable $startsOn,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public \DateTimeImmutable $endsOn,
        /** Motif interne, jamais affiché sur le site. */
        #[ORM\Column(length: 120, nullable: true)]
        public ?string $reason = null,
        /** Dernière modification depuis le dashboard (null : reprise initiale). */
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $updatedAt = null,
        #[ORM\Column(length: 254, nullable: true)]
        public ?string $updatedBy = null,
    ) {}
}
