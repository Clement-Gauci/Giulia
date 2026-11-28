<?php

namespace App\Shared\Infrastructure\Logging;

use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\LogRecord;

/**
 * Journal fichier plafonné en TAILLE : au-delà de `$maxBytes`, le fichier
 * devient `.1` (l'ancien `.1` est écrasé) et un nouveau commence. Au plus
 * 2 × `$maxBytes` sur le disque, quel que soit le trafic.
 */
final class SizeCappedFileHandler extends StreamHandler
{
    public function __construct(
        private readonly string $path,
        private readonly int $maxBytes = 512 * 1024,
        int|string|Level $level = Level::Debug,
    ) {
        parent::__construct($path, $level);
    }

    protected function write(LogRecord $record): void
    {
        clearstatcache(true, $this->path);
        if (is_file($this->path) && filesize($this->path) >= $this->maxBytes) {
            $this->close();
            @rename($this->path, $this->path . '.1');
        }

        parent::write($record);
    }
}
