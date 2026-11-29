<?php
namespace App\Shared\Application;

/**
 * Saisie des coordonnées et liens. Les réseaux sociaux, dans l'ordre
 * d'affichage : ['label' => …, 'url' => …, 'icon' => 'instagram'|'facebook'|'autre', 'active' => bool].
 */
final readonly class SiteSettingsInput
{
    /** @param list<array{label: string, url: string, icon: string, active: bool}> $socialLinks */
    public function __construct(
        public string $phone,
        public string $email,
        public string $publicationDirector,
        public string $orderUrl,
        public string $directionsUrl,
        public string $googleReviewsUrl,
        public string $whatsappUrl,
        public bool $phoneActive = true,
        public bool $emailActive = true,
        public bool $orderActive = true,
        public bool $directionsActive = true,
        public bool $googleReviewsActive = true,
        public bool $whatsappActive = true,
        public bool $menuPdfActive = true,
        public array $socialLinks = [],
    ) {}
}
