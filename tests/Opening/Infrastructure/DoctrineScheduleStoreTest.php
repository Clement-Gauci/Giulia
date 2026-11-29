<?php
namespace App\Tests\Opening\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Opening\Application\SaveWeeklySchedule;
use App\Opening\Application\WeeklyScheduleInput;
use App\Opening\Domain\OpeningStatus;
use App\Opening\Domain\ScheduleRejected;
use App\Opening\Infrastructure\Doctrine\DoctrineScheduleRepository;
use App\Opening\Infrastructure\Doctrine\OpeningSlotEntity;
use App\Shared\Domain\Weekday;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FrozenClock;

final class DoctrineScheduleStoreTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
    }

    private function save(): SaveWeeklySchedule
    {
        return new SaveWeeklySchedule(new DoctrineScheduleRepository($this->em), new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris'))));
    }

    public function test_the_container_wires_the_dashboard_action(): void
    {
        self::assertInstanceOf(SaveWeeklySchedule::class, self::getContainer()->get(SaveWeeklySchedule::class));
    }

    public function test_the_current_week_is_readable_for_the_screen(): void
    {
        $week = (new DoctrineScheduleRepository($this->em))->load();

        self::assertSame([], $week->rangesFor(Weekday::Monday));
        self::assertCount(2, $week->rangesFor(Weekday::Tuesday));
    }

    public function test_saving_replaces_the_week_traces_it_and_drives_the_status(): void
    {
        ($this->save())(new WeeklyScheduleInput([
            Weekday::Monday->value => ['open' => true, 'slots' => [['11:00', '14:00']]],
            Weekday::Wednesday->value => ['open' => true, 'slots' => [['18:00', '22:00']]],
        ]), EmailAddress::fromString('gerant@example.test'));
        $this->em->clear();

        $rows = $this->em->getRepository(OpeningSlotEntity::class)->findAll();
        self::assertCount(2, $rows);
        self::assertSame('gerant@example.test', $rows[0]->updatedBy);

        $week = (new DoctrineScheduleRepository($this->em))->schedule();
        $mondayNoon = new \DateTimeImmutable('2026-11-23 12:00', new \DateTimeZone('Europe/Paris'));
        self::assertTrue(OpeningStatus::compute($week, $mondayNoon)->isOpen());
        self::assertSame('Fermé', OpeningStatus::compute($week, $mondayNoon->modify('+1 day'))->label());
    }

    public function test_a_refused_week_leaves_the_current_one_untouched(): void
    {
        try {
            ($this->save())(new WeeklyScheduleInput([Weekday::Monday->value => ['open' => true, 'slots' => []]]), EmailAddress::fromString('gerant@example.test'));
            self::fail('Semaine invalide acceptée.');
        } catch (ScheduleRejected) {
        }
        $this->em->clear();

        self::assertCount(11, $this->em->getRepository(OpeningSlotEntity::class)->findAll());
    }
}
