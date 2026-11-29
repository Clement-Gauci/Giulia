<?php
namespace App\Tests\Menu\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Menu\Application\MonthlySpecialInput;
use App\Menu\Application\SaveMonthlySpecial;
use App\Menu\Infrastructure\Doctrine\DoctrineSpecialRepository;
use App\Menu\Infrastructure\Doctrine\MonthlySpecialEntity;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FrozenClock;

final class DoctrineSpecialStoreTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
    }

    public function test_the_container_wires_the_dashboard_action(): void
    {
        self::assertInstanceOf(SaveMonthlySpecial::class, self::getContainer()->get(SaveMonthlySpecial::class));
    }

    public function test_the_imported_special_is_readable_for_the_screen(): void
    {
        $special = (new DoctrineSpecialRepository($this->em))->load();

        self::assertSame('L’Anatra', $special->name);
        self::assertSame(1690, $special->priceCents);
        self::assertCount(7, $special->ingredients);
    }

    public function test_saving_keeps_the_photo_and_updates_the_public_reading(): void
    {
        $this->em->find(MonthlySpecialEntity::class, MonthlySpecialEntity::ID)->photo = 'anatra';
        $this->em->flush();
        $repository = new DoctrineSpecialRepository($this->em);

        (new SaveMonthlySpecial($repository, new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris')))))(
            new MonthlySpecialInput(true, 'La Fresca', 1450, 'Été', null, ['Tomates cerises', 'Burrata'], ['veg']),
            EmailAddress::fromString('gerant@example.test'),
        );
        $this->em->clear();

        $row = $this->em->find(MonthlySpecialEntity::class, MonthlySpecialEntity::ID);
        self::assertSame('anatra', $row->photo);
        self::assertSame(['veg'], $row->tags);
        self::assertSame('gerant@example.test', $row->updatedBy);
        self::assertSame('2026-11-25 12:00', $row->updatedAt->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d H:i'));

        $public = $repository->current();
        self::assertSame('La Fresca', $public->name());
        self::assertSame('14,50', $public->price()->amount());
    }

    public function test_an_inactive_special_disappears_from_the_public_site(): void
    {
        $repository = new DoctrineSpecialRepository($this->em);
        (new SaveMonthlySpecial($repository, new FrozenClock(new \DateTimeImmutable('2026-11-25'))))(
            new MonthlySpecialInput(false, 'L’Anatra', 1690),
            EmailAddress::fromString('gerant@example.test'),
        );
        $this->em->clear();

        self::assertNull($repository->current());
        self::assertFalse($repository->load()->active);
    }
}
