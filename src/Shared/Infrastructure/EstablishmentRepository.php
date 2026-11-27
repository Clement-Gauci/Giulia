<?php

namespace App\Shared\Infrastructure;

use App\Shared\Domain\Announcement;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Establishment;
use App\Shared\Domain\EstablishmentRepositoryInterface;
use App\Shared\Domain\SocialLink;
use App\Shared\Infrastructure\Doctrine\AnnouncementEntity;
use App\Shared\Infrastructure\Doctrine\SiteSettingsEntity;
use App\Shared\Infrastructure\Doctrine\SocialLinkEntity;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Assemble l'établissement : l'identité fixe (nom, adresse, coordonnées GPS,
 * PDF de la carte) vient de establishment.yaml ; les coordonnées, liens et
 * l'annonce, modifiables depuis le dashboard, viennent de la base.
 */
final class EstablishmentRepository implements EstablishmentRepositoryInterface, ResetInterface
{
    private ?Establishment $establishment = null;

    public function __construct(
        private string $file,
        private EntityManagerInterface $em,
        private Clock $clock,
    ) {}

    public function get(): Establishment
    {
        if ($this->establishment !== null) {
            return $this->establishment;
        }

        $d = Yaml::parseFile($this->file);
        $settings = $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)
            ?? throw new \LogicException('Coordonnées absentes de la base : lancer « php bin/console app:contenus:importer ».');

        $links = array_map(
            static fn (SocialLinkEntity $l) => new SocialLink($l->label, $l->url, $l->icon),
            $this->em->getRepository(SocialLinkEntity::class)->findBy(['active' => true], ['position' => 'ASC', 'id' => 'ASC']),
        );

        return $this->establishment = new Establishment(
            $d['name'], $d['tagline'], $d['address'], (float) $d['latitude'], (float) $d['longitude'],
            $settings->phone, $settings->phoneHref, $settings->email, $d['menu_pdf_url'],
            $settings->orderUrl, $settings->directionsUrl, $settings->googleReviewsUrl, $settings->whatsappUrl,
            $links,
            $this->announcement(),
        );
    }

    public function reset(): void
    {
        $this->establishment = null;
    }

    private function announcement(): Announcement
    {
        $a = $this->em->find(AnnouncementEntity::class, AnnouncementEntity::ID);
        if ($a === null) {
            return new Announcement(false, '', '');
        }

        $today = $this->clock->now()->format('Y-m-d');
        $inWindow = ($a->startsOn === null || $a->startsOn->format('Y-m-d') <= $today)
            && ($a->endsOn === null || $a->endsOn->format('Y-m-d') >= $today);

        return new Announcement($a->active && $inWindow, $a->title, $a->text);
    }
}
