<?php

namespace App\Tests\Maintenance;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class NettoyerDeploiementsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/giulia-nettoyer-' . bin2hex(random_bytes(4));
        $fs = new Filesystem();
        $t = time() - 1000;
        foreach (['var/build/aaa1111', 'var/build/atelier-aaa1111', 'var/build/bbb2222', 'var/build/atelier-bbb2222', 'var/deploiements/2026-11-28-001311', 'var/deploiements/2026-12-02-090000'] as $i => $dir) {
            $fs->dumpFile("$this->root/$dir/fichier.txt", str_repeat('x', 1024));
            touch("$this->root/$dir", $t + $i * 10);
        }
        file_put_contents("$this->root/var/build/dernier", 'bbb2222');
        $fs->dumpFile("$this->root/var/data_prod.db", 'base');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function test_only_the_last_build_and_the_last_copy_are_kept(): void
    {
        exec(sprintf('%s %s --racine=%s 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg(dirname(__DIR__, 2) . '/tools/nettoyer-deploiements.php'), escapeshellarg($this->root)), $out, $code);

        self::assertSame(0, $code, implode("\n", $out));
        self::assertDirectoryExists("$this->root/var/build/bbb2222");
        self::assertDirectoryExists("$this->root/var/build/atelier-bbb2222");
        self::assertDirectoryDoesNotExist("$this->root/var/build/aaa1111");
        self::assertDirectoryDoesNotExist("$this->root/var/build/atelier-aaa1111");
        self::assertDirectoryExists("$this->root/var/deploiements/2026-12-02-090000");
        self::assertDirectoryDoesNotExist("$this->root/var/deploiements/2026-11-28-001311");
        self::assertFileExists("$this->root/var/data_prod.db", 'Rien d\'autre sous var/ n\'est touché.');
        self::assertStringContainsString('3 dossier(s) effacé(s)', $out[0]);
    }

    public function test_the_copy_of_the_current_deployment_is_kept_whatever_its_date(): void
    {
        exec(sprintf('%s %s --racine=%s --garder=2026-11-28-001311', escapeshellarg(PHP_BINARY), escapeshellarg(dirname(__DIR__, 2) . '/tools/nettoyer-deploiements.php'), escapeshellarg($this->root)));

        self::assertDirectoryExists("$this->root/var/deploiements/2026-11-28-001311");
        self::assertDirectoryDoesNotExist("$this->root/var/deploiements/2026-12-02-090000");
    }

    public function test_a_second_run_has_nothing_to_do(): void
    {
        $script = escapeshellarg(dirname(__DIR__, 2) . '/tools/nettoyer-deploiements.php');
        exec(sprintf('%s %s --racine=%s', escapeshellarg(PHP_BINARY), $script, escapeshellarg($this->root)));
        exec(sprintf('%s %s --racine=%s', escapeshellarg(PHP_BINARY), $script, escapeshellarg($this->root)), $out);

        self::assertSame(['✔ Rien à nettoyer.'], $out);
    }
}
