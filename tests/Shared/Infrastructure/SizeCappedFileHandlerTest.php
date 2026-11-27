<?php

namespace App\Tests\Shared\Infrastructure;

use App\Shared\Infrastructure\Logging\SizeCappedFileHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class SizeCappedFileHandlerTest extends TestCase
{
    public function test_the_log_never_exceeds_twice_its_cap(): void
    {
        $dir = sys_get_temp_dir() . '/giulia-journal-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $logger = new Logger('spam', [new SizeCappedFileHandler($dir . '/spam.log', 2048)]);

        foreach (range(1, 500) as $i) {
            $logger->info('Message de contact écarté.', ['motif' => str_repeat('x', 40), 'n' => $i]);
        }

        $files = glob($dir . '/spam.log*');
        sort($files);
        self::assertSame([$dir . '/spam.log', $dir . '/spam.log.1'], $files);
        self::assertLessThanOrEqual(2 * 2048 + 512, array_sum(array_map('filesize', $files)));
        self::assertStringContainsString('"n":500', (string) file_get_contents($dir . '/spam.log'), 'Le plus récent est gardé.');
        (new Filesystem())->remove($dir);
    }
}
