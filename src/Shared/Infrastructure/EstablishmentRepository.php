<?php

namespace App\Shared\Infrastructure;

use App\Shared\Domain\CalendarDay;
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

        // Un lien désactivé vaut null : le site le masque. L'itinéraire, lui,
        // retombe sur les coordonnées GPS et ne disparaît jamais.
        $s = $settings;
        $latitude = (float) $d['latitude'];
        $longitude = (float) $d['longitude'];

        return $this->establishment = new Establishment(
            $d['name'], $d['tagline'], $d['address'], $latitude, $longitude,
            $s->phoneActive ? $s->phone : null,
            $s->phoneActive ? $s->phoneHref : null,
            $s->emailActive ? $s->email : null,
            $s->menuPdfActive ? $d['menu_pdf_url'] : null,
            $s->orderActive ? $s->orderUrl : null,
            $s->directionsActive ? $s->directionsUrl : Establishment::directionsFromCoordinates($latitude, $longitude),
            $s->googleReviewsActive ? $s->googleReviewsUrl : null,
            $s->whatsappActive ? $s->whatsappUrl : null,
            $links,
            $this->announcement(),
            $s->phone,
            $s->email,
            $s->hoursNoteActive && trim($s->hoursNote) !== '' ? $s->hoursNote : null,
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

        $today = CalendarDay::key($this->clock->now());
        $inWindow = ($a->startsOn === null || CalendarDay::key($a->startsOn) <= $today)
            && ($a->endsOn === null || CalendarDay::key($a->endsOn) >= $today);

        return new Announcement($a->active && $inWindow, $a->title, $a->text);
    }
}
