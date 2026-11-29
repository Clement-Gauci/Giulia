<?php
namespace App\Tests\Shared\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Shared\Application\AnnouncementInput;
use App\Shared\Application\SaveAnnouncement;
use App\Shared\Infrastructure\Doctrine\AnnouncementEntity;
use App\Shared\Infrastructure\Doctrine\DoctrineAnnouncementStore;
use App\Shared\Infrastructure\EstablishmentRepository;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FrozenClock;

final class DoctrineAnnouncementStoreTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
    }

    public function test_the_container_wires_the_dashboard_action(): void
    {
        self::assertInstanceOf(SaveAnnouncement::class, self::getContainer()->get(SaveAnnouncement::class));
    }

    public function test_the_current_announcement_is_readable_for_the_screen(): void
    {
        $current = (new DoctrineAnnouncementStore($this->em))->current();

        self::assertFalse($current->active);
        self::assertSame('Fermeture estivale ☀️', $current->title);
        self::assertNull($current->from);
    }

    public function test_a_saved_announcement_is_traced_and_shown_within_its_period(): void
    {
        $clock = new FrozenClock(new \DateTimeImmutable('2026-12-24 12:00', new \DateTimeZone('Europe/Paris')));
        (new SaveAnnouncement(new DoctrineAnnouncementStore($this->em), $clock))(
            new AnnouncementInput(true, 'Joyeux Noël 🎄', 'Ouvert le 24 jusqu’à 20 h.', new \DateTimeImmutable('2026-12-20'), new \DateTimeImmutable('2026-12-24')),
            EmailAddress::fromString('gerant@example.test'),
        );
        $this->em->clear();

        $row = $this->em->find(AnnouncementEntity::class, AnnouncementEntity::ID);
        self::assertSame('Joyeux Noël 🎄', $row->title);
        self::assertSame('2026-12-20', $row->startsOn->format('Y-m-d'));
        self::assertSame('gerant@example.test', $row->updatedBy);
        self::assertSame('2026-12-24 12:00', $row->updatedAt->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d H:i'));

        $establishments = new EstablishmentRepository(self::getContainer()->getParameter('kernel.project_dir') . '/config/giulia/establishment.yaml', $this->em, $clock);
        $shown = $establishments->get()->announcement();
        self::assertTrue($shown->isActive());
        self::assertSame('Ouvert le 24 jusqu’à 20 h.', $shown->text());
    }
}
