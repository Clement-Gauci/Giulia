<?php
namespace App\Shared\Domain;

/**
 * Coordonnées, liens et réseaux de l'établissement, tels qu'on les édite.
 *
 * Le téléphone, le courriel et le directeur de la publication ne sont jamais
 * vides : les mentions légales en ont besoin, même quand leur affichage est
 * désactivé ailleurs. Un lien actif a une adresse https vers le domaine
 * attendu ; un lien désactivé peut rester vide (l'itinéraire désactivé
 * retombe sur les coordonnées GPS).
 */
final readonly class SiteSettings
{
    public const MAX_SOCIAL_LINKS = 6;
    public const DIRECTOR_MAX_LENGTH = 120;

    public string $phone;
    /** Forme internationale (+33…), pour les liens tel:. */
    public string $phoneHref;
    public string $email;
    public string $publicationDirector;
    public string $orderUrl;
    public string $directionsUrl;
    public string $googleReviewsUrl;
    public string $whatsappUrl;

    /**
     * @param list<SocialLinkSettings> $socialLinks dans l'ordre d'affichage
     *
     * @throws SiteSettingsRejected
     */
    public function __construct(
        string $phone,
        string $email,
        string $publicationDirector,
        string $orderUrl,
        string $directionsUrl,
        string $googleReviewsUrl,
        string $whatsappUrl,
        public bool $phoneActive = true,
        public bool $emailActive = true,
        public bool $orderActive = true,
        public bool $directionsActive = true,
        public bool $googleReviewsActive = true,
        public bool $whatsappActive = true,
        public bool $menuPdfActive = true,
        public array $socialLinks = [],
    ) {
        [$this->phone, $this->phoneHref] = self::phone($phone);

        $email = mb_strtolower(trim($email));
        if ($email === '' || filter_var($email, \FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 254) {
            throw new SiteSettingsRejected('Courriel invalide : il est obligatoire (mentions légales), même s’il n’est pas affiché.');
        }
        $this->email = $email;

        $this->publicationDirector = trim($publicationDirector);
        if ($this->publicationDirector === '' || mb_strlen($this->publicationDirector) > self::DIRECTOR_MAX_LENGTH) {
            throw new SiteSettingsRejected(sprintf('Le directeur de la publication est obligatoire (%d caractères au plus).', self::DIRECTOR_MAX_LENGTH));
        }

        $this->orderUrl = LinkRules::url($orderUrl, 'Commande en ligne', null, $orderActive);
        $this->directionsUrl = LinkRules::url($directionsUrl, 'Itinéraire', ['google.com', 'google.fr', 'goo.gl', 'app.goo.gl'], $directionsActive);
        $this->googleReviewsUrl = LinkRules::url($googleReviewsUrl, 'Avis Google', ['google.com', 'google.fr', 'g.page', 'goo.gl', 'app.goo.gl'], $googleReviewsActive);
        $this->whatsappUrl = LinkRules::url($whatsappUrl, 'Groupe WhatsApp', ['chat.whatsapp.com'], $whatsappActive);

        if (count($socialLinks) > self::MAX_SOCIAL_LINKS) {
            throw new SiteSettingsRejected(sprintf('%d réseaux sociaux au maximum.', self::MAX_SOCIAL_LINKS));
        }
    }

    /** @return array{string, string} téléphone affiché (« 02 85 52 87 42 ») et forme +33… */
    private static function phone(string $raw): array
    {
        $digits = preg_replace('/[^\d+]/', '', trim($raw)) ?? '';
        if (str_starts_with($digits, '+33')) {
            $digits = '0' . substr($digits, 3);
        } elseif (str_starts_with($digits, '0033')) {
            $digits = '0' . substr($digits, 4);
        }
        if (preg_match('/^0[1-9]\d{8}$/', $digits) !== 1) {
            throw new SiteSettingsRejected('Téléphone invalide : 10 chiffres, par exemple 02 85 52 87 42. Il est obligatoire (mentions légales), même s’il n’est pas affiché.');
        }

        return [trim(chunk_split($digits, 2, ' ')), '+33' . substr($digits, 1)];
    }
}
