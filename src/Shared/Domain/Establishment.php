<?php
namespace App\Shared\Domain;

/**
 * Les liens désactivables depuis le dashboard valent null quand ils sont
 * désactivés : le site les masque. L'itinéraire ne l'est jamais (repli sur
 * les coordonnées GPS), et les mentions légales disposent toujours du
 * téléphone et du courriel (legalPhone, legalEmail), obligation légale.
 */
final readonly class Establishment
{
    /** @param SocialLink[] $socialLinks */
    public function __construct(
        private string $name,
        private string $tagline,
        private string $address,
        private float $latitude,
        private float $longitude,
        private ?string $phone,
        private ?string $phoneHref,
        private ?string $email,
        private ?string $menuPdfUrl,
        private ?string $orderUrl,
        private string $directionsUrl,
        private ?string $googleReviewsUrl,
        private ?string $whatsappUrl,
        private array $socialLinks,
        private Announcement $announcement,
        private string $legalPhone,
        private string $legalEmail,
        private ?string $hoursNote = null,
    ) {}

    public function name(): string { return $this->name; }
    public function tagline(): string { return $this->tagline; }
    public function address(): string { return $this->address; }
    public function latitude(): float { return $this->latitude; }
    public function longitude(): float { return $this->longitude; }
    public function phone(): ?string { return $this->phone; }
    public function phoneHref(): ?string { return $this->phoneHref; }
    public function email(): ?string { return $this->email; }
    public function menuPdfUrl(): ?string { return $this->menuPdfUrl; }
    public function orderUrl(): ?string { return $this->orderUrl; }
    public function directionsUrl(): string { return $this->directionsUrl; }
    public function googleReviewsUrl(): ?string { return $this->googleReviewsUrl; }
    public function whatsappUrl(): ?string { return $this->whatsappUrl; }
    /** @return SocialLink[] */
    public function socialLinks(): array { return $this->socialLinks; }
    public function announcement(): Announcement { return $this->announcement; }
    /** Toujours renseigné, même masqué ailleurs : réservé aux mentions légales. */
    public function legalPhone(): string { return $this->legalPhone; }
    /** Toujours renseigné, même masqué ailleurs : réservé aux mentions légales. */
    public function legalEmail(): string { return $this->legalEmail; }

    /** Phrase sous les horaires (balisage **gras** seulement) ; null si masquée ou vide. */
    public function hoursNote(): ?string { return $this->hoursNote; }

    /** Itinéraire calculé depuis les coordonnées, quand aucun lien n'est fourni. */
    public static function directionsFromCoordinates(float $latitude, float $longitude): string
    {
        return sprintf('https://www.google.com/maps/dir/?api=1&destination=%s,%s', $latitude, $longitude);
    }
}
