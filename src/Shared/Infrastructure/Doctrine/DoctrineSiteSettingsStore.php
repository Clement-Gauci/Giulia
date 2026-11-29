<?php

namespace App\Shared\Infrastructure\Doctrine;

use App\Shared\Domain\SiteSettings;
use App\Shared\Domain\SiteSettingsStoreInterface;
use App\Shared\Domain\SocialLinkSettings;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineSiteSettingsStore implements SiteSettingsStoreInterface
{
    public function __construct(private EntityManagerInterface $em) {}

    public function load(): SiteSettings
    {
        $s = $this->settings();
        $links = array_map(
            static fn (SocialLinkEntity $l) => new SocialLinkSettings($l->label, $l->url, in_array($l->icon, SocialLinkSettings::ICONS, true) ? $l->icon : 'autre', $l->active),
            $this->em->getRepository(SocialLinkEntity::class)->findBy([], ['position' => 'ASC', 'id' => 'ASC']),
        );

        return new SiteSettings(
            $s->phone, $s->email, $s->publicationDirector,
            $s->orderUrl, $s->directionsUrl, $s->googleReviewsUrl, $s->whatsappUrl,
            $s->phoneActive, $s->emailActive, $s->orderActive, $s->directionsActive,
            $s->googleReviewsActive, $s->whatsappActive, $s->menuPdfActive,
            $links,
        );
    }

    public function save(SiteSettings $settings, \DateTimeImmutable $at, string $by): void
    {
        $this->em->wrapInTransaction(function () use ($settings, $at, $by): void {
            $s = $this->settings();
            $s->phone = $settings->phone;
            $s->phoneHref = $settings->phoneHref;
            $s->email = $settings->email;
            $s->publicationDirector = $settings->publicationDirector;
            $s->orderUrl = $settings->orderUrl;
            $s->directionsUrl = $settings->directionsUrl;
            $s->googleReviewsUrl = $settings->googleReviewsUrl;
            $s->whatsappUrl = $settings->whatsappUrl;
            $s->phoneActive = $settings->phoneActive;
            $s->emailActive = $settings->emailActive;
            $s->orderActive = $settings->orderActive;
            $s->directionsActive = $settings->directionsActive;
            $s->googleReviewsActive = $settings->googleReviewsActive;
            $s->whatsappActive = $settings->whatsappActive;
            $s->menuPdfActive = $settings->menuPdfActive;
            $s->updatedAt = $at;
            $s->updatedBy = $by;

            $this->em->createQueryBuilder()->delete(SocialLinkEntity::class, 'l')->getQuery()->execute();
            foreach (array_values($settings->socialLinks) as $position => $link) {
                $this->em->persist(new SocialLinkEntity($link->label, $link->url, $link->icon, $position, $link->active));
            }
        });
    }

    private function settings(): SiteSettingsEntity
    {
        return $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)
            ?? throw new \LogicException('Coordonnées absentes de la base : lancer « php bin/console app:contenus:importer ».');
    }
}
