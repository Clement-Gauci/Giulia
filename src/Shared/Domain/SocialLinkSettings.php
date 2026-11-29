<?php
namespace App\Shared\Domain;

/** Un réseau social tel qu'on l'édite (icône : instagram, facebook, ou autre). */
final readonly class SocialLinkSettings
{
    public const LABEL_MAX_LENGTH = 40;
    public const ICONS = ['instagram', 'facebook', 'autre'];

    public string $label;
    public string $url;

    /** @throws SiteSettingsRejected */
    public function __construct(string $label, string $url, public string $icon, public bool $active = true)
    {
        $this->label = trim($label);
        if ($this->label === '' || mb_strlen($this->label) > self::LABEL_MAX_LENGTH) {
            throw new SiteSettingsRejected(sprintf('Chaque réseau a besoin d’un nom de %d caractères au plus.', self::LABEL_MAX_LENGTH));
        }
        if (!in_array($icon, self::ICONS, true)) {
            throw new SiteSettingsRejected(sprintf('« %s » : icône inconnue.', $this->label));
        }
        $hosts = match ($icon) {
            'instagram' => ['instagram.com'],
            'facebook' => ['facebook.com', 'fb.com'],
            default => null,
        };
        $this->url = LinkRules::url($url, $this->label, $hosts, required: true);
    }
}
