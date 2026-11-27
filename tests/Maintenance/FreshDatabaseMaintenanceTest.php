<?php

namespace App\Tests\Maintenance;

use App\Tests\Support\ContentFixtures;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Le premier entretien sur une base toute neuve (cas de la production juste
 * après la migration automatique) : il ne doit pas buter sur le changement de
 * journal SQLite (« database table is locked »).
 */
final class FreshDatabaseMaintenanceTest extends KernelTestCase
{
    private string $dir;
    /** @var array{0: mixed, 1: mixed} */
    private array $previous;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/giulia-base-neuve-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        // $_ENV (rempli par .env.test) l'emporte sur $_SERVER : on règle les deux.
        $this->previous = [$_ENV['DATABASE_URL'] ?? null, $_SERVER['DATABASE_URL'] ?? null];
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = 'sqlite:///' . $this->dir . '/neuve.db';
        self::bootKernel();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        [$_ENV['DATABASE_URL'], $_SERVER['DATABASE_URL']] = $this->previous;
        (new Filesystem())->remove($this->dir);
    }

    public function test_the_first_maintenance_on_a_brand_new_database_succeeds(): void
    {
        self::assertFileDoesNotExist($this->dir . '/neuve.db');
        ContentFixtures::seed(self::getContainer());
        self::assertFileExists($this->dir . '/neuve.db', 'Le test doit bien travailler sur la base neuve.');

        $tester = new CommandTester((new Application(self::$kernel))->find('app:entretien'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertSame('wal', self::getContainer()->get(Connection::class)->fetchOne('PRAGMA journal_mode'));
    }
}
