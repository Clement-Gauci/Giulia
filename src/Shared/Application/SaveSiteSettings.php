<?php
namespace App\Shared\Application;

use App\Access\Domain\EmailAddress;
use App\Shared\Domain\Clock;
use App\Shared\Domain\SiteSettings;
use App\Shared\Domain\SiteSettingsRejected;
use App\Shared\Domain\SiteSettingsStoreInterface;
use App\Shared\Domain\SocialLinkSettings;

/** Enregistre les coordonnées, liens, réseaux et le directeur de la publication. */
final readonly class SaveSiteSettings
{
    public function __construct(
        private SiteSettingsStoreInterface $settings,
        private Clock $clock,
    ) {}

    /** @throws SiteSettingsRejected */
    public function __invoke(SiteSettingsInput $i, EmailAddress $by): void
    {
        $settings = new SiteSettings(
            $i->phone, $i->email, $i->publicationDirector,
            $i->orderUrl, $i->directionsUrl, $i->googleReviewsUrl, $i->whatsappUrl,
            $i->phoneActive, $i->emailActive, $i->orderActive, $i->directionsActive,
            $i->googleReviewsActive, $i->whatsappActive, $i->menuPdfActive,
            array_map(
                static fn (array $l) => new SocialLinkSettings($l['label'], $l['url'], $l['icon'], $l['active'] ?? true),
                array_values($i->socialLinks),
            ),
        );

        $this->settings->save($settings, $this->clock->now(), $by->value);
    }
}
