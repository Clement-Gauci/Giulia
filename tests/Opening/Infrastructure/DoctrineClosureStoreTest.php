<?php
namespace App\Tests\Opening\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Opening\Application\ClosureInput;
use App\Opening\Application\DeleteClosure;
use App\Opening\Application\SaveClosure;
use App\Opening\Domain\ClosureOverlaps;
use App\Opening\Domain\ClosureRepositoryInterface;
use App\Opening\Infrastructure\Doctrine\ClosureEntity;
use App\Opening\Infrastructure\Doctrine\DoctrineClosureRepository;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FrozenClock;

/** Les services du dashboard, branchés sur la vraie base. */
final class DoctrineClosureStoreTest extends DatabaseTestCase
{
    private function save(): SaveClosure
    {
        return new SaveClosure(new DoctrineClosureRepository($this->em), new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris'))));
    }

    public function test_the_container_wires_the_dashboard_actions(): void
    {
        self::assertInstanceOf(SaveClosure::class, self::getContainer()->get(SaveClosure::class));
        self::assertInstanceOf(DeleteClosure::class, self::getContainer()->get(DeleteClosure::class));
    }

    public function test_create_modify_and_delete_in_the_database(): void
    {
        $container = self::getContainer();
        $save = $this->save();
        $by = EmailAddress::fromString('gerant@example.test');

        $id = $save(new ClosureInput(null, new \DateTimeImmutable('2026-12-24'), new \DateTimeImmutable('2026-12-26'), 'Noël'), $by);
        $this->em->clear();
        $row = $this->em->find(ClosureEntity::class, $id);
        self::assertSame('Noël', $row->reason);
        self::assertSame('gerant@example.test', $row->updatedBy);
        self::assertSame('2026-11-25 12:00', $row->updatedAt->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d H:i'));

        $save(new ClosureInput($id, new \DateTimeImmutable('2026-12-24'), new \DateTimeImmutable('2026-12-27'), null), $by);
        $this->em->clear();
        self::assertSame('2026-12-27', $this->em->find(ClosureEntity::class, $id)->endsOn->format('Y-m-d'));
        self::assertNull($this->em->find(ClosureEntity::class, $id)->reason);

        // La lecture publique voit la modification.
        $calendar = $container->get(ClosureRepositoryInterface::class)->closures();
        self::assertNotNull($calendar->activeOn(new \DateTimeImmutable('2026-12-27 12:00', new \DateTimeZone('Europe/Paris'))));

        (new DeleteClosure(new DoctrineClosureRepository($this->em)))($id, $by);
        $this->em->clear();
        self::assertNull($this->em->find(ClosureEntity::class, $id));
    }

    public function test_conflicts_are_checked_against_the_database(): void
    {
        $this->em->persist(new ClosureEntity(new \DateTimeImmutable('2026-12-24'), new \DateTimeImmutable('2026-12-26')));
        $this->em->flush();

        $this->expectException(ClosureOverlaps::class);
        $this->expectExceptionMessage('Cette fermeture touche celle du 24 au 26 décembre : prolongez plutôt celle-ci.');
        $this->save()(
            new ClosureInput(null, new \DateTimeImmutable('2026-12-27'), new \DateTimeImmutable('2026-12-28')),
            EmailAddress::fromString('gerant@example.test'),
        );
    }
}
