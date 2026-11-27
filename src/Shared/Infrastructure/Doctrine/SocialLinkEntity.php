<?php

namespace App\Shared\Infrastructure\Doctrine;

use Doctrine\ORM\Mapping as ORM;

/** Lien vers un réseau social, avec son interrupteur actif/inactif. */
#[ORM\Entity]
#[ORM\Table(name: 'social_link')]
class SocialLinkEntity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 40)]
        public string $label,
        #[ORM\Column(length: 500)]
        public string $url,
        /** Nom de l'icône du gabarit (instagram, facebook…). */
        #[ORM\Column(length: 30)]
        public string $icon,
        #[ORM\Column]
        public int $position,
        #[ORM\Column]
        public bool $active = true,
    ) {}
}
