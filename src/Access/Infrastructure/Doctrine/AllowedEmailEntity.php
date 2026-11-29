<?php
namespace App\Access\Infrastructure\Doctrine;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'allowed_email')]
class AllowedEmailEntity
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 254)]
        public string $email,

        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        public \DateTimeImmutable $addedAt,
        /** Qui l'a ajoutée depuis le dashboard (null : console ou adresse d'amorçage). */
        #[ORM\Column(length: 254, nullable: true)]
        public ?string $addedBy = null,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $lastLoginAt = null,
    ) {}
}
