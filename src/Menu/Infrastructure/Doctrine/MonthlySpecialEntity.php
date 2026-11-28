<?php

namespace App\Menu\Infrastructure\Doctrine;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * La pizza du moment : une seule ligne (id = 1), activée ou non. Pas
 * d'historique ni de dates : on la modifie en place.
 */
#[ORM\Entity]
#[ORM\Table(name: 'monthly_special')]
class MonthlySpecialEntity
{
    public const ID = 1;

    // Identifiant fixe (une seule ligne). « autoincrement » ne fait que
    // refléter ce que SQLite déclare pour une clé INTEGER PRIMARY KEY :
    // sans lui, doctrine:schema:validate voyait un faux écart.
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    #[ORM\Column(options: ['autoincrement' => true])]
    public int $id = self::ID;

    /**
     * @param list<string> $ingredients
     * @param list<string> $tags
     */
    public function __construct(
        #[ORM\Column]
        public bool $active,
        #[ORM\Column(length: 60)]
        public string $name,
        #[ORM\Column]
        public int $priceCents,
        #[ORM\Column(length: 60, nullable: true)]
        public ?string $period = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public ?string $pitch = null,
        #[ORM\Column(type: Types::JSON)]
        public array $ingredients = [],
        #[ORM\Column(type: Types::JSON)]
        public array $tags = [],
        #[ORM\Column(length: 80, nullable: true)]
        public ?string $photo = null,
        /** Dernière modification depuis le dashboard (null : reprise initiale). */
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $updatedAt = null,
        #[ORM\Column(length: 254, nullable: true)]
        public ?string $updatedBy = null,
    ) {}
}
