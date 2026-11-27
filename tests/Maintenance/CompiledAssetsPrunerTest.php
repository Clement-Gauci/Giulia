<?php

namespace App\Tests\Maintenance;

use App\Maintenance\Infrastructure\CompiledAssetsPruner;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class CompiledAssetsPrunerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/giulia-assets-' . bin2hex(random_bytes(4));
        $fs = new Filesystem();
        $fs->dumpFile($this->dir . '/manifest.json', json_encode([
            'app.js' => '/assets/app-NEW1234.js',
            'styles/app.css' => '/assets/styles/app-NEW5678.css',
        ]));
        $fs->dumpFile($this->dir . '/importmap.json', '{}');
        $fs->dumpFile($this->dir . '/entrypoint.app.json', '{}');
        $fs->dumpFile($this->dir . '/app-NEW1234.js', 'nouveau');
        $fs->dumpFile($this->dir . '/app-OLD0000.js', 'ancien');
        $fs->dumpFile($this->dir . '/styles/app-NEW5678.css', 'nouveau');
        $fs->dumpFile($this->dir . '/styles/app-OLD0000.css', 'ancien');
        $fs->dumpFile($this->dir . '/vieux/dossier-OLD0000.js', 'ancien');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function test_only_files_of_the_new_manifest_are_kept(): void
    {
        $result = (new CompiledAssetsPruner($this->dir))->prune();

        self::assertSame(3, $result['files']);
        self::assertSame(18, $result['bytes']);
        self::assertFileExists($this->dir . '/app-NEW1234.js');
        self::assertFileExists($this->dir . '/styles/app-NEW5678.css');
        self::assertFileExists($this->dir . '/manifest.json');
        self::assertFileExists($this->dir . '/importmap.json');
        self::assertFileExists($this->dir . '/entrypoint.app.json');
        self::assertFileDoesNotExist($this->dir . '/app-OLD0000.js');
        self::assertFileDoesNotExist($this->dir . '/styles/app-OLD0000.css');
        self::assertDirectoryDoesNotExist($this->dir . '/vieux');
    }

    public function test_it_refuses_to_run_without_a_compiled_manifest(): void
    {
        unlink($this->dir . '/manifest.json');

        $this->expectException(\RuntimeException::class);
        (new CompiledAssetsPruner($this->dir))->prune();
    }
}
