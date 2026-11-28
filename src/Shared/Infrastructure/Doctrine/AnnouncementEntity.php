<?php

namespace App\Shared\Infrastructure\Doctrine;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Le bandeau d'annonce de l'accueil : une seule ligne (id = 1). Les dates,
 * facultatives et incluses, bornent son affichage quand il est actif.
 */
#[ORM\Entity]
#[ORM\Table(name: 'announcement')]
class AnnouncementEntity
{
    public const ID = 1;

    // Identifiant fixe (une seule ligne). « autoincrement » ne fait que
    // refléter ce que SQLite déclare pour une clé INTEGER PRIMARY KEY :
    // sans lui, doctrine:schema:validate voyait un faux écart.
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    #[ORM\Column(options: ['autoincrement' => true])]
    public int $id = self::ID;

    public function __construct(
        #[ORM\Column]
        public bool $active,
        #[ORM\Column(length: 120)]
        public string $title,
        #[ORM\Column(type: Types::TEXT)]
        public string $text,
        #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $startsOn = null,
        #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $endsOn = null,
        /** Dernière modification depuis le dashboard (null : reprise initiale). */
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $updatedAt = null,
        #[ORM\Column(length: 254, nullable: true)]
        public ?string $updatedBy = null,
    ) {}
}
