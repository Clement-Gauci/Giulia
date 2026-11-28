<?php

namespace App\Tests\Maintenance;

use App\Maintenance\Infrastructure\SqliteBackup;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class SqliteBackupTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/giulia-sauvegarde-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function test_a_backup_is_compressed_and_restores_the_database_as_it_was(): void
    {
        $db = $this->dir . '/base.db';
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $db]);
        $connection->executeStatement('CREATE TABLE t (v TEXT)');
        $connection->executeStatement("INSERT INTO t VALUES ('avant')");
        $backup = new SqliteBackup($connection, $this->dir . '/sauvegardes');

        $file = $backup->backup(new \DateTimeImmutable('2026-11-28 03:00'));
        $connection->executeStatement("UPDATE t SET v = 'après'");
        $backup->restore($file, $db);

        self::assertStringEndsWith('.db.gz', $file);
        self::assertSame("\x1f\x8b", substr((string) file_get_contents($file), 0, 2), 'Fichier gzip.');
        self::assertSame('avant', $connection->fetchOne('SELECT v FROM t'));
        self::assertSame([], glob($this->dir . '/sauvegardes/*.tmp') ?: [], 'Aucun fichier intermédiaire laissé.');
    }
}
