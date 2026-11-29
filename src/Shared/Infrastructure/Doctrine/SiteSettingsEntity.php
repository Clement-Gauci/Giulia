<?php

namespace App\Shared\Infrastructure\Doctrine;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Coordonnées et liens modifiables depuis le dashboard : une seule ligne
 * (id = 1). Chaque lien a son interrupteur : désactivé, il disparaît du site
 * mais son adresse est conservée. Le reste de l'établissement (nom, adresse,
 * coordonnées GPS…) reste dans config/giulia/establishment.yaml.
 */
#[ORM\Entity]
#[ORM\Table(name: 'site_settings')]
class SiteSettingsEntity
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
        #[ORM\Column(length: 30)]
        public string $phone,
        #[ORM\Column(length: 20)]
        public string $phoneHref,
        #[ORM\Column(length: 254)]
        public string $email,
        #[ORM\Column(length: 500)]
        public string $orderUrl,
        #[ORM\Column(length: 500)]
        public string $directionsUrl,
        #[ORM\Column(length: 500)]
        public string $googleReviewsUrl,
        #[ORM\Column(length: 500)]
        public string $whatsappUrl,
        #[ORM\Column]
        public bool $orderActive = true,
        #[ORM\Column]
        public bool $directionsActive = true,
        #[ORM\Column]
        public bool $googleReviewsActive = true,
        #[ORM\Column]
        public bool $whatsappActive = true,
        // Téléphone et courriel restent renseignés (mentions légales) : seul
        // leur affichage sur le reste du site est désactivable.
        #[ORM\Column(options: ['default' => true])]
        public bool $phoneActive = true,
        #[ORM\Column(options: ['default' => true])]
        public bool $emailActive = true,
        /** Lien vers la carte PDF ; son adresse (/menu.pdf, en YAML) ne change jamais. */
        #[ORM\Column(options: ['default' => true])]
        public bool $menuPdfActive = true,
        /** Phrase sous les horaires ; seul balisage : **gras** (filtre Twig « gras »). */
        #[ORM\Column(length: 300, options: ['default' => ''])]
        public string $hoursNote = '',
        #[ORM\Column(options: ['default' => true])]
        public bool $hoursNoteActive = true,
        /** Directeur de la publication (mentions légales, obligatoire) : le représentant légal. */
        #[ORM\Column(length: 120, options: ['default' => ''])]
        public string $publicationDirector = '',
        /** Dernière modification depuis le dashboard (null : reprise initiale). */
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $updatedAt = null,
        #[ORM\Column(length: 254, nullable: true)]
        public ?string $updatedBy = null,
        /** Dernier remplacement de la carte PDF depuis le dashboard. */
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
        public ?\DateTimeImmutable $menuPdfUpdatedAt = null,
        #[ORM\Column(length: 254, nullable: true)]
        public ?string $menuPdfUpdatedBy = null,
        #[ORM\Column(length: 200, nullable: true)]
        public ?string $menuPdfName = null,
    ) {}
}
