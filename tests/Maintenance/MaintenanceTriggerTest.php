<?php

namespace App\Tests\Maintenance;

use App\Maintenance\Infrastructure\DiskBudget;
use App\Maintenance\Infrastructure\Maintenance;
use App\Maintenance\Infrastructure\SqliteBackup;
use App\Maintenance\UI\MaintenanceTrigger;
use App\Opening\Infrastructure\Doctrine\DoctrineClosureRepository;
use App\Shared\Domain\Clock;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use Doctrine\DBAL\Connection;
use App\Shared\Infrastructure\Photo\FilesystemPhotoStorage;
use App\Shared\Infrastructure\Photo\OrphanPhotoPurger;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;

final class MaintenanceTriggerTest extends DatabaseTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
        $this->dir = sys_get_temp_dir() . '/giulia-pseudo-cron-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/var/sauvegardes', 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
        parent::tearDown();
    }

    private function maintenance(int $quota = 0): Maintenance
    {
        $c = self::getContainer();

        return new Maintenance(
            new SqliteBackup($c->get(Connection::class), $this->dir . '/var/sauvegardes'),
            $c->get(DoctrineClosureRepository::class),
            $c->get(Connection::class),
            $c->get(Clock::class),
            new DiskBudget($this->dir, $quota),
            new OrphanPhotoPurger(new FilesystemPhotoStorage($this->dir . '/public/media'), $c->get(Connection::class)),
            new NullLogger(),
            $c->get('cache.app'),
            $this->dir . '/var',
        );
    }

    private function visit(MaintenanceTrigger $trigger, string $method = 'GET'): void
    {
        $trigger(new TerminateEvent(self::$kernel, Request::create('/', $method), new Response()));
    }

    private function backups(): int
    {
        return count(glob($this->dir . '/var/sauvegardes/giulia-*.db.gz') ?: []);
    }

    public function test_the_first_visit_of_the_day_runs_the_maintenance_after_the_response(): void
    {
        $trigger = new MaintenanceTrigger($this->maintenance(), new NullLogger(), true, $this->dir . '/var');

        $this->visit($trigger);
        $this->visit($trigger);

        self::assertSame(1, $this->backups(), 'Une seule fois par jour.');
        self::assertFileExists($this->dir . '/var/entretien.last');
        self::assertFileExists($this->dir . '/var/taille.json');
    }

    public function test_a_day_later_it_runs_again(): void
    {
        $trigger = new MaintenanceTrigger($this->maintenance(), new NullLogger(), true, $this->dir . '/var');
        $this->visit($trigger);
        file_put_contents($this->dir . '/var/entretien.last', (string) (time() - MaintenanceTrigger::DAILY));
        sleep(1); // nom de sauvegarde à la seconde

        $this->visit($trigger);

        self::assertSame(2, $this->backups());
    }

    public function test_only_get_requests_trigger_it_and_never_outside_production(): void
    {
        $this->visit(new MaintenanceTrigger($this->maintenance(), new NullLogger(), true, $this->dir . '/var'), 'POST');
        $this->visit(new MaintenanceTrigger($this->maintenance(), new NullLogger(), false, $this->dir . '/var'));

        self::assertSame(0, $this->backups());
    }

    public function test_a_running_maintenance_is_not_started_twice(): void
    {
        $lock = fopen($this->dir . '/var/entretien.lock', 'c');
        flock($lock, LOCK_EX);

        $this->visit(new MaintenanceTrigger($this->maintenance(), new NullLogger(), true, $this->dir . '/var'));

        self::assertSame(0, $this->backups());
        flock($lock, LOCK_UN);
    }

    public function test_when_space_runs_out_the_backup_is_still_made_and_room_is_made(): void
    {
        foreach (range(1, 5) as $day) {
            file_put_contents(sprintf('%s/var/sauvegardes/giulia-2026-11-%02d-030000.db.gz', $this->dir, $day), str_repeat('x', 1000));
        }
        mkdir($this->dir . '/var/log');
        file_put_contents($this->dir . '/var/log/contact_spam.log', str_repeat('y', 3000));
        file_put_contents($this->dir . '/var/vieux.tmp', str_repeat('z', 500));

        // Quota minuscule : même vide de tout, le site le dépasse.
        $summary = $this->maintenance(quota: 2000)->daily();

        self::assertStringContainsString('Sauvegarde giulia-', $summary, 'La sauvegarde du jour est toujours faite.');
        self::assertStringContainsString('ménage', $summary);
        self::assertSame(1, $this->backups(), 'Seule la plus récente reste.');
        self::assertSame(0, filesize($this->dir . '/var/log/contact_spam.log'));
        self::assertFileDoesNotExist($this->dir . '/var/vieux.tmp');
    }

    public function test_room_is_made_step_by_step_and_stops_when_enough(): void
    {
        foreach (range(1, 6) as $day) {
            file_put_contents(sprintf('%s/var/sauvegardes/giulia-2026-11-%02d-030000.db.gz', $this->dir, $day), str_repeat('x', 10000));
        }
        mkdir($this->dir . '/var/log');
        file_put_contents($this->dir . '/var/log/contact_spam.log', str_repeat('y', 1000));

        // 60 Ko : seuil de ménage à 51 Ko ; 3 sauvegardes (30 Ko) suffisent.
        $done = $this->maintenance(quota: 60000)->makeRoom();

        self::assertSame(['sauvegardes réduites à 3'], $done);
        self::assertSame(3, $this->backups());
        self::assertSame(1000, filesize($this->dir . '/var/log/contact_spam.log'), 'Les journaux ne sont pas touchés sans nécessité.');
    }

    public function test_with_enough_space_the_backup_is_made(): void
    {
        $summary = $this->maintenance(quota: 100 * 1024 * 1024)->daily();

        self::assertStringContainsString('Sauvegarde giulia-', $summary);
        self::assertSame(1, $this->backups());
    }
}
