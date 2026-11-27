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
