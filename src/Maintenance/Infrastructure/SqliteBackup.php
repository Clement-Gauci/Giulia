<?php

namespace App\Maintenance\Infrastructure;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sauvegardes datées de la base SQLite, en nombre borné : chaque copie est
 * compacte et cohérente (VACUUM INTO), et seules les `KEEP` plus récentes
 * sont conservées.
 */
final class SqliteBackup
{
    public const KEEP = 7;
    private const PATTERN = 'giulia-*.db';

    public function __construct(
        private Connection $connection,
        #[Autowire('%giulia.backup_dir%')]
        private string $dir,
    ) {}

    /** Crée une copie datée et renvoie son chemin. */
    public function backup(\DateTimeImmutable $now): string
    {
        if (!is_dir($this->dir) && !mkdir($this->dir, 0770, true) && !is_dir($this->dir)) {
            throw new \RuntimeException(sprintf('Impossible de créer le dossier de sauvegarde %s.', $this->dir));
        }

        $file = sprintf('%s/giulia-%s.db', $this->dir, $now->format('Y-m-d-His'));
        if (is_file($file)) {
            unlink($file);
        }
        $this->connection->executeStatement('VACUUM INTO ' . $this->connection->quote($file));

        return $file;
    }

    /** Supprime les copies au-delà des KEEP plus récentes ; renvoie leur nombre. */
    public function rotate(): int
    {
        $files = $this->all();
        $old = array_slice($files, 0, max(0, count($files) - self::KEEP));
        array_map('unlink', $old);

        return count($old);
    }

    public function latest(): ?string
    {
        $files = $this->all();

        return $files === [] ? null : end($files);
    }

    /** @return list<string> du plus ancien au plus récent */
    private function all(): array
    {
        $files = glob($this->dir . '/' . self::PATTERN) ?: [];
        sort($files);

        return $files;
    }
}
