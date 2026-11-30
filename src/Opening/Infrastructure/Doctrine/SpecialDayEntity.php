<?php

namespace App\Opening\Infrastructure\Doctrine;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Jour spécial, du `startsOn` au `endsOn` INCLUS, et ses créneaux en minutes. */
#[ORM\Entity]
#[ORM\Table(name: 'special_day')]
#[ORM\Index(columns: ['ends_on'])]
class SpecialDayEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    /** @param list<array{int, int}> $slots [ouverture, fermeture] en minutes depuis minuit */
    public function __construct(
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public \DateTimeImmutable $startsOn,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public \DateTimeImmutable $endsOn,
        #[ORM\Column(type: Types::JSON)]
        public array $slots,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $updatedAt = null,
        #[ORM\Column(length: 254, nullable: true)]
        public ?string $updatedBy = null,
        /** Motif interne, jamais affiché sur le site. */
        #[ORM\Column(length: 120, nullable: true)]
        public ?string $reason = null,
    ) {}
}
