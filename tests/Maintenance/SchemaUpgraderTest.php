<?php

namespace App\Tests\Maintenance;

use App\Content\Infrastructure\YamlContentImporter;
use App\Maintenance\Infrastructure\SchemaUpgrader;
use App\Maintenance\Infrastructure\SqliteBackup;
use App\Maintenance\UI\SchemaUpgradeListener;
use App\Shared\Domain\Clock;
use Doctrine\DBAL\Connection;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Mise à niveau automatique, sur une base de production toute neuve (aucun
 * fichier) comme au premier déploiement.
 */
final class SchemaUpgraderTest extends KernelTestCase
{
    private string $dir;
    private array $previous;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/giulia-mise-a-niveau-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/var', 0777, true);
        $this->previous = [$_ENV['DATABASE_URL'] ?? null, $_SERVER['DATABASE_URL'] ?? null];
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = 'sqlite:///' . $this->dir . '/var/data_prod.db';
        self::bootKernel();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        [$_ENV['DATABASE_URL'], $_SERVER['DATABASE_URL']] = $this->previous;
        (new Filesystem())->remove($this->dir);
    }

    private function upgrader(?string $contentsDir = null): SchemaUpgrader
    {
        $c = self::getContainer();
        $project = $c->getParameter('kernel.project_dir');

        return new SchemaUpgrader(
            $project . '/migrations',
            $contentsDir ?? $project . '/migrations/reprise',
            $this->dir . '/var',
            $c->get(Connection::class),
            $c->get('doctrine.migrations.dependency_factory'),
            $c->get(YamlContentImporter::class),
            new SqliteBackup($c->get(Connection::class), $this->dir . '/var/sauvegardes'),
            $c->get(Clock::class),
            new NullLogger(),
        );
    }

    public function test_the_first_request_creates_the_database_and_imports_the_contents(): void
    {
        $upgrader = $this->upgrader();
        self::assertFalse($upgrader->isUpToDate());

        self::assertSame('ok', $upgrader->upgrade());

        self::assertTrue($upgrader->isUpToDate());
        self::assertSame($upgrader->shippedVersion(), $upgrader->appliedVersion());
        $db = self::getContainer()->get(Connection::class);
        self::assertSame(15, (int) $db->fetchOne('SELECT COUNT(*) FROM pizza'));
        self::assertSame(0, (int) $db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions WHERE version NOT LIKE \'DoctrineMigrations%\''));
    }

    public function test_once_up_to_date_nothing_runs_again(): void
    {
        $upgrader = $this->upgrader();
        $upgrader->upgrade();
        $db = self::getContainer()->get(Connection::class);
        $db->executeStatement('UPDATE pizza SET price_cents = 1234 WHERE slug = \'margherita\'');

        self::assertSame('ok', $upgrader->upgrade());
        self::assertSame(1234, (int) $db->fetchOne('SELECT price_cents FROM pizza WHERE slug = \'margherita\''), 'Les contenus déjà en base ne sont jamais réimportés.');
    }

    public function test_an_upgrade_on_an_existing_database_backs_it_up_first(): void
    {
        $this->upgrader()->upgrade();
        unlink($this->dir . '/var/base-version.txt'); // comme après un nouveau déploiement

        self::assertSame('ok', $this->upgrader()->upgrade());

        self::assertCount(1, glob($this->dir . '/var/sauvegardes/giulia-*.db.gz'));
    }

    public function test_a_failure_is_not_retried_at_every_request_and_the_site_shows_maintenance(): void
    {
        $failing = $this->upgrader($this->dir . '/aucun-contenu');

        self::assertSame('failed', $failing->upgrade());
        self::assertFileExists($this->dir . '/var/base-echec.txt');
        self::assertSame('failed', $failing->upgrade(), 'Pas de nouvel essai avant 10 minutes.');

        $listener = new SchemaUpgradeListener($failing, true);
        $event = new RequestEvent(self::$kernel, Request::create('/'), HttpKernelInterface::MAIN_REQUEST);
        $listener($event);
        self::assertSame(503, $event->getResponse()?->getStatusCode());
        self::assertStringContainsString('se met à jour', (string) $event->getResponse()->getContent());
    }

    public function test_after_the_retry_delay_a_fixed_deployment_succeeds(): void
    {
        $this->upgrader($this->dir . '/aucun-contenu')->upgrade();
        touch($this->dir . '/var/base-echec.txt', time() - SchemaUpgrader::RETRY_AFTER - 1);

        self::assertSame('ok', $this->upgrader()->upgrade());
        self::assertFileDoesNotExist($this->dir . '/var/base-echec.txt');
    }

    public function test_a_concurrent_request_waits_for_the_running_upgrade(): void
    {
        $lock = fopen($this->dir . '/var/migration.lock', 'c');
        flock($lock, LOCK_EX);

        self::assertSame('busy', $this->upgrader()->upgrade());

        flock($lock, LOCK_UN);
        self::assertSame('ok', $this->upgrader()->upgrade());
    }

    public function test_the_listener_does_nothing_outside_production(): void
    {
        $listener = new SchemaUpgradeListener($this->upgrader(), false);
        $event = new RequestEvent(self::$kernel, Request::create('/'), HttpKernelInterface::MAIN_REQUEST);

        $listener($event);

        self::assertNull($event->getResponse());
        self::assertFileDoesNotExist($this->dir . '/var/data_prod.db');
    }
}
