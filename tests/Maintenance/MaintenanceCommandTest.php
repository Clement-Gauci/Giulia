<?php

namespace App\Tests\Maintenance;

use App\Maintenance\Infrastructure\SqliteBackup;
use App\Opening\Infrastructure\Doctrine\ClosureEntity;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class MaintenanceCommandTest extends DatabaseTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
        $this->dir = self::getContainer()->getParameter('giulia.backup_dir');
        (new Filesystem())->remove($this->dir);
    }

    private function console(array $input = [], array $options = []): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('app:entretien'));
        $tester->execute($input, $options);

        return $tester;
    }

    public function test_it_backs_up_the_database_into_a_readable_copy(): void
    {
        $tester = $this->console();

        $tester->assertCommandIsSuccessful();
        $files = glob($this->dir . '/giulia-*.db.gz');
        self::assertCount(1, $files);
        file_put_contents($this->dir . '/lecture.db', gzdecode((string) file_get_contents($files[0])));
        $copy = new \PDO('sqlite:' . $this->dir . '/lecture.db');
        self::assertSame(15, (int) $copy->query('SELECT COUNT(*) FROM pizza')->fetchColumn());
        self::assertStringContainsString('Sauvegarde giulia-', $tester->getDisplay());
        self::assertSame(1, substr_count(trim($tester->getDisplay()), "\n") + 1, 'Une seule ligne de sortie.');
    }

    public function test_quiet_prints_nothing(): void
    {
        $tester = $this->console([], ['verbosity' => OutputInterface::VERBOSITY_QUIET]);

        $tester->assertCommandIsSuccessful();
        self::assertSame('', $tester->getDisplay());
    }

    public function test_backups_never_pile_up_beyond_seven(): void
    {
        mkdir($this->dir, 0770, true);
        foreach (range(1, 9) as $day) {
            touch(sprintf('%s/giulia-2026-11-%02d-030000.db.gz', $this->dir, $day));
        }

        $this->console(['--sauvegarde' => true])->assertCommandIsSuccessful();

        $files = array_map('basename', glob($this->dir . '/giulia-*.db.gz'));
        self::assertCount(SqliteBackup::KEEP, $files);
        self::assertNotContains('giulia-2026-11-03-030000.db.gz', $files, 'Les plus anciennes partent en premier.');
        self::assertContains('giulia-2026-11-09-030000.db.gz', $files);
    }

    public function test_closures_ended_more_than_thirty_days_ago_are_purged(): void
    {
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
        $this->em->persist(new ClosureEntity($today->modify('-60 days'), $today->modify('-31 days'), 'ancienne'));
        $this->em->persist(new ClosureEntity($today->modify('-40 days'), $today->modify('-30 days'), 'récente'));
        $this->em->persist(new ClosureEntity($today->modify('+10 days'), $today->modify('+12 days'), 'à venir'));
        $this->em->flush();

        $this->console()->assertCommandIsSuccessful();

        $this->em->clear();
        $left = array_map(static fn (ClosureEntity $c) => $c->reason, $this->em->getRepository(ClosureEntity::class)->findAll());
        sort($left);
        self::assertSame(['récente', 'à venir'], $left);
    }

    public function test_the_backup_only_option_keeps_closures(): void
    {
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
        $this->em->persist(new ClosureEntity($today->modify('-90 days'), $today->modify('-80 days')));
        $this->em->flush();

        $this->console(['--sauvegarde' => true]);

        self::assertSame(1, $this->em->getRepository(ClosureEntity::class)->count([]));
    }
}
