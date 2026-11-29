<?php

namespace App\Tests\Opening\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Opening\Application\ClosureInput;
use App\Opening\Application\DeleteSpecialDay;
use App\Opening\Application\SaveClosure;
use App\Opening\Application\SaveSpecialDay;
use App\Opening\Application\SpecialDayInput;
use App\Opening\Domain\ClosurePeriodHasSpecialDay;
use App\Opening\Domain\SpecialDayRepositoryInterface;
use App\Opening\Infrastructure\Doctrine\DoctrineSpecialDayRepository;
use App\Opening\Infrastructure\Doctrine\SpecialDayEntity;
use App\Tests\Support\DatabaseTestCase;

/** Jours spéciaux sur la vraie base, actions prises dans le conteneur (dates en 2027 : à venir). */
final class DoctrineSpecialDayStoreTest extends DatabaseTestCase
{
    private static function by(): EmailAddress
    {
        return EmailAddress::fromString('gerant@example.test');
    }

    public function test_the_container_wires_the_dashboard_actions(): void
    {
        self::assertInstanceOf(SaveSpecialDay::class, self::getContainer()->get(SaveSpecialDay::class));
        self::assertInstanceOf(DeleteSpecialDay::class, self::getContainer()->get(DeleteSpecialDay::class));
    }

    public function test_saved_slots_come_back_for_the_public_calculations(): void
    {
        $save = self::getContainer()->get(SaveSpecialDay::class);
        $id = $save(new SpecialDayInput(null, new \DateTimeImmutable('2027-05-01'), new \DateTimeImmutable('2027-05-02'), [['18:00', '00:00'], ['11:00', '14:00']]), self::by());
        $this->em->clear();

        $row = $this->em->find(SpecialDayEntity::class, $id);
        self::assertSame([[660, 840], [1080, 1440]], $row->slots);
        self::assertSame('gerant@example.test', $row->updatedBy);
        $ranges = self::getContainer()->get(SpecialDayRepositoryInterface::class)->specialDays()->rangesOn(new \DateTimeImmutable('2027-05-02 20:00'));
        self::assertSame(['11h', '18h'], array_map(static fn ($r) => $r->openLabel(), $ranges));
        self::assertSame('24h', $ranges[1]->closeLabel());

        self::getContainer()->get(DeleteSpecialDay::class)($id, self::by());
        self::assertNull(self::getContainer()->get(SpecialDayRepositoryInterface::class)->specialDays()->rangesOn(new \DateTimeImmutable('2027-05-02')));
    }

    public function test_the_container_closure_action_also_refuses_to_cover_a_special_day(): void
    {
        self::getContainer()->get(SaveSpecialDay::class)(new SpecialDayInput(null, new \DateTimeImmutable('2027-05-01'), new \DateTimeImmutable('2027-05-01'), [['18:00', '22:00']]), self::by());

        $this->expectException(ClosurePeriodHasSpecialDay::class);
        self::getContainer()->get(SaveClosure::class)(new ClosureInput(null, new \DateTimeImmutable('2027-04-30'), new \DateTimeImmutable('2027-05-03')), self::by());
    }

    public function test_special_days_ended_long_ago_are_purged(): void
    {
        $repo = new DoctrineSpecialDayRepository($this->em);
        $this->em->persist(new SpecialDayEntity(new \DateTimeImmutable('2026-09-01'), new \DateTimeImmutable('2026-09-02'), [[1080, 1320]]));
        $this->em->persist(new SpecialDayEntity(new \DateTimeImmutable('2026-12-24'), new \DateTimeImmutable('2026-12-24'), [[1080, 1320]]));
        $this->em->flush();

        self::assertSame(1, $repo->purgeEndedBefore(new \DateTimeImmutable('2026-10-30')));
        self::assertCount(1, $repo->all());
    }

    public function test_the_live_status_uses_today_s_special_day(): void
    {
        // Jour spécial aujourd'hui, ouvert toute la journée : verdict indépendant de l'heure.
        $this->em->persist(new SpecialDayEntity(new \DateTimeImmutable('today'), new \DateTimeImmutable('today'), [[0, 1440]]));
        $this->em->flush();

        $response = self::$kernel->handle(\Symfony\Component\HttpFoundation\Request::create('/api/status'));
        $data = json_decode((string) $response->getContent(), true);

        self::assertTrue($data['open']);
        self::assertSame('Ouvert jusqu’à 24h', $data['detail']);
    }
}
