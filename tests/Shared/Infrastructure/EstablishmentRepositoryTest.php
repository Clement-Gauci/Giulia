<?php

namespace App\Tests\Shared\Infrastructure;

use App\Shared\Domain\Clock;
use App\Shared\Infrastructure\Doctrine\AnnouncementEntity;
use App\Shared\Infrastructure\Doctrine\SiteSettingsEntity;
use App\Shared\Infrastructure\Doctrine\SocialLinkEntity;
use App\Shared\Infrastructure\EstablishmentRepository;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;

final class EstablishmentRepositoryTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
    }

    private function repository(string $today = '2026-11-25'): EstablishmentRepository
    {
        $clock = new class(new \DateTimeImmutable($today . ' 12:00', new \DateTimeZone('Europe/Paris'))) implements Clock {
            public function __construct(private \DateTimeImmutable $now) {}

            public function now(): \DateTimeImmutable { return $this->now; }
        };

        return new EstablishmentRepository(
            self::getContainer()->getParameter('kernel.project_dir') . '/config/giulia/establishment.yaml',
            $this->em,
            $clock,
        );
    }

    public function test_it_assembles_fixed_identity_and_editable_settings(): void
    {
        $settings = $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID);
        $settings->whatsappUrl = 'https://chat.whatsapp.com/NouveauGroupe';
        $this->em->flush();

        $e = $this->repository()->get();

        self::assertSame('Giulia', $e->name());
        self::assertSame('1 rue de la Cité des Sports, Route de Saint-Fiacre, 44190 Gorges', $e->address());
        self::assertSame('+33285528742', $e->phoneHref());
        self::assertSame('https://chat.whatsapp.com/NouveauGroupe', $e->whatsappUrl());
        self::assertSame(['Instagram', 'Facebook'], array_map(static fn ($l) => $l->label(), $e->socialLinks()));
    }

    public function test_an_inactive_social_link_is_not_shown(): void
    {
        $this->em->getRepository(SocialLinkEntity::class)->findOneBy(['label' => 'Facebook'])->active = false;
        $this->em->flush();

        self::assertSame(['Instagram'], array_map(static fn ($l) => $l->label(), $this->repository()->get()->socialLinks()));
    }

    public function test_all_links_are_shown_by_default(): void
    {
        $e = $this->repository()->get();

        self::assertSame('02 85 52 87 42', $e->phone());
        self::assertSame('+33285528742', $e->phoneHref());
        self::assertSame('hello@giulia-pizza-gorges.fr', $e->email());
        self::assertSame('/menu.pdf', $e->menuPdfUrl());
        self::assertStringStartsWith('https://giuliapizzas.foxorders.com/', $e->orderUrl());
        self::assertSame('https://www.google.com/maps/dir/?api=1&destination=47.1002191,-1.3070557&destination_place_id=ChIJd-roO5LfBUgRoVIyD1nEFPQ', $e->directionsUrl());
        self::assertSame('https://search.google.com/local/writereview?placeid=ChIJd-roO5LfBUgRoVIyD1nEFPQ', $e->googleReviewsUrl());
        self::assertSame('https://chat.whatsapp.com/FzecMAws5b81lwGz9Ce7Fa', $e->whatsappUrl());
    }

    public function test_disabled_links_are_null_but_legal_contacts_remain(): void
    {
        $s = $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID);
        $s->phoneActive = $s->emailActive = $s->menuPdfActive = false;
        $s->orderActive = $s->googleReviewsActive = $s->whatsappActive = false;
        $this->em->flush();

        $e = $this->repository()->get();

        self::assertNull($e->phone());
        self::assertNull($e->phoneHref());
        self::assertNull($e->email());
        self::assertNull($e->menuPdfUrl());
        self::assertNull($e->orderUrl());
        self::assertNull($e->googleReviewsUrl());
        self::assertNull($e->whatsappUrl());
        self::assertSame('02 85 52 87 42', $e->legalPhone());
        self::assertSame('hello@giulia-pizza-gorges.fr', $e->legalEmail());
    }

    public function test_disabled_directions_fall_back_to_the_coordinates(): void
    {
        $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)->directionsActive = false;
        $this->em->flush();

        self::assertSame(
            'https://www.google.com/maps/dir/?api=1&destination=47.1002191,-1.3070557',
            $this->repository()->get()->directionsUrl(),
        );
    }

    public function test_the_hours_note_is_imported_verbatim(): void
    {
        self::assertSame(
            'Nous proposons les **grandes pizzas à la demande**, de 11h30 à 14h00 et de 18h00 jusqu’à la fermeture.',
            $this->repository()->get()->hoursNote(),
        );
    }

    public function test_a_disabled_or_blank_hours_note_is_hidden(): void
    {
        $s = $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID);
        $s->hoursNoteActive = false;
        $this->em->flush();
        self::assertNull($this->repository()->get()->hoursNote());

        $s->hoursNoteActive = true;
        $s->hoursNote = '   ';
        $this->em->flush();
        self::assertNull($this->repository()->get()->hoursNote());
    }

    public function test_an_active_announcement_is_bounded_by_its_dates(): void
    {
        $a = $this->em->find(AnnouncementEntity::class, AnnouncementEntity::ID);
        $a->active = true;
        $a->startsOn = new \DateTimeImmutable('2026-12-01');
        $a->endsOn = new \DateTimeImmutable('2026-12-24');
        $this->em->flush();

        self::assertFalse($this->repository('2026-11-30')->get()->announcement()->isActive());
        self::assertTrue($this->repository('2026-12-01')->get()->announcement()->isActive());
        self::assertTrue($this->repository('2026-12-24')->get()->announcement()->isActive());
        self::assertFalse($this->repository('2026-12-25')->get()->announcement()->isActive());
    }

    public function test_an_inactive_announcement_stays_hidden(): void
    {
        self::assertFalse($this->repository()->get()->announcement()->isActive());
    }
}
