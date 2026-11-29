<?php
namespace App\Tests\Shared\Infrastructure;

use App\Menu\Infrastructure\Doctrine\PizzaEntity;
use App\Opening\Infrastructure\Doctrine\ClosureEntity;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Les instants sont stockés en UTC quel que soit le fuseau par défaut de PHP
 * (UTC en local et en test, Europe/Paris chez OVH) ; les dates calendaires ne
 * bougent pas.
 */
final class UtcDateTimeImmutableTypeTest extends DatabaseTestCase
{
    private string $defaultTimezone;

    protected function setUp(): void
    {
        $this->defaultTimezone = date_default_timezone_get();
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->defaultTimezone);
        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function phpTimezones(): iterable
    {
        yield 'PHP en UTC (local, tests)' => ['UTC'];
        yield 'PHP en Europe/Paris (OVH)' => ['Europe/Paris'];
    }

    #[DataProvider('phpTimezones')]
    public function test_an_instant_is_stored_in_utc_and_read_back_unchanged(string $phpTimezone): void
    {
        date_default_timezone_set($phpTimezone);
        $paris = new \DateTimeImmutable('2026-11-28 23:30:00', new \DateTimeZone('Europe/Paris'));
        $pizza = $this->em->getRepository(PizzaEntity::class)->findOneBy(['slug' => 'regina']);
        $pizza->updatedAt = $paris;
        $this->em->flush();
        $this->em->clear();

        self::assertSame('2026-11-28 22:30:00', $this->em->getConnection()->fetchOne("SELECT updated_at FROM pizza WHERE slug = 'regina'"));
        $read = $this->em->getRepository(PizzaEntity::class)->findOneBy(['slug' => 'regina'])->updatedAt;
        self::assertSame($paris->getTimestamp(), $read->getTimestamp());
        self::assertSame('2026-11-28', $read->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d'));
    }

    #[DataProvider('phpTimezones')]
    public function test_calendar_dates_do_not_move(string $phpTimezone): void
    {
        date_default_timezone_set($phpTimezone);
        // Minuit à Paris : converti en UTC, ce serait la veille. Une date reste une date.
        $from = new \DateTimeImmutable('2026-12-24 00:00', new \DateTimeZone('Europe/Paris'));
        $closure = new ClosureEntity($from, $from->modify('+2 days'));
        $this->em->persist($closure);
        $this->em->flush();
        $this->em->clear();

        self::assertSame('2026-12-24', $this->em->getConnection()->fetchOne('SELECT starts_on FROM closure WHERE id = ?', [$closure->id]));
        self::assertSame('2026-12-24', $this->em->find(ClosureEntity::class, $closure->id)->startsOn->format('Y-m-d'));
    }
}
