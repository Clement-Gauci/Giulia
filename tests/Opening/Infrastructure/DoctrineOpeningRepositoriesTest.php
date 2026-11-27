<?php

namespace App\Tests\Opening\Infrastructure;

use App\Opening\Domain\ClosureRepositoryInterface;
use App\Opening\Domain\ScheduleRepositoryInterface;
use App\Opening\Infrastructure\Doctrine\ClosureEntity;
use App\Opening\Infrastructure\Doctrine\DoctrineClosureRepository;
use App\Shared\Domain\Weekday;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;

final class DoctrineOpeningRepositoriesTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
    }

    public function test_the_weekly_schedule_is_rebuilt_in_order(): void
    {
        $schedule = self::getContainer()->get(ScheduleRepositoryInterface::class)->schedule();

        self::assertSame([], $schedule->rangesFor(Weekday::Monday));
        $friday = $schedule->rangesFor(Weekday::Friday);
        self::assertSame(['10h', '17h'], [$friday[0]->openLabel(), $friday[1]->openLabel()]);
        self::assertSame('22h', $friday[1]->closeLabel());
    }

    public function test_closures_cover_their_days_inclusively(): void
    {
        $this->em->persist(new ClosureEntity(new \DateTimeImmutable('2026-12-20'), new \DateTimeImmutable('2026-12-27')));
        $this->em->flush();
        $calendar = self::getContainer()->get(ClosureRepositoryInterface::class)->closures();

        $paris = new \DateTimeZone('Europe/Paris');
        self::assertNull($calendar->activeOn(new \DateTimeImmutable('2026-12-19 23:59', $paris)));
        self::assertNotNull($calendar->activeOn(new \DateTimeImmutable('2026-12-27 21:00', $paris)));
        self::assertSame('lundi 28 décembre', $calendar->activeOn(new \DateTimeImmutable('2026-12-24 12:00', $paris))->reopeningLabel());
    }

    public function test_ended_closures_are_purged(): void
    {
        $this->em->persist(new ClosureEntity(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-01-10')));
        $this->em->persist(new ClosureEntity(new \DateTimeImmutable('2026-10-20'), new \DateTimeImmutable('2026-10-31')));
        $this->em->flush();

        $purged = self::getContainer()->get(DoctrineClosureRepository::class)->purgeEndedBefore(new \DateTimeImmutable('2026-10-29'));

        self::assertSame(1, $purged);
        self::assertSame(1, $this->em->getRepository(ClosureEntity::class)->count([]));
    }
}
