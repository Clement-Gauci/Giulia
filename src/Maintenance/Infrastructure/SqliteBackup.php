<?php

namespace App\Maintenance\Infrastructure;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sauvegardes datées de la base SQLite, compressées et en nombre borné :
 * chaque copie est cohérente (VACUUM INTO) puis gzippée, et seules les
 * `KEEP` plus récentes sont conservées.
 */
final class SqliteBackup
{
    public const KEEP = 7;
    private const PATTERN = 'giulia-*.db.gz';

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

        $file = sprintf('%s/giulia-%s.db.gz', $this->dir, $now->format('Y-m-d-His'));
        $raw = $file . '.tmp';
        @unlink($raw);
        try {
            $this->connection->executeStatement('VACUUM INTO ' . $this->connection->quote($raw));
            self::gzip($raw, $file . '.part');
            rename($file . '.part', $file); // jamais de sauvegarde à moitié écrite
        } finally {
            @unlink($raw);
            @unlink($file . '.part');
        }

        return $file;
    }

    /** Supprime les copies au-delà des `$keep` plus récentes ; renvoie leur nombre. */
    public function rotate(int $keep = self::KEEP): int
    {
        $files = $this->all();
        $old = array_slice($files, 0, max(0, count($files) - $keep));
        array_map('unlink', $old);

        return count($old);
    }

    /**
     * Remplace le fichier de la base par une sauvegarde. La connexion est
     * fermée d'abord ; les fichiers -wal et -shm de l'ancienne base partent
     * avec elle.
     */
    public function restore(string $backup, string $databasePath): void
    {
        $this->connection->close();
        $tmp = $databasePath . '.restauration';
        $in = gzopen($backup, 'rb');
        $out = fopen($tmp, 'wb');
        if ($in === false || $out === false) {
            throw new \RuntimeException(sprintf('Restauration impossible depuis %s.', $backup));
        }
        while (!gzeof($in)) {
            fwrite($out, (string) gzread($in, 1 << 16));
        }
        gzclose($in);
        fclose($out);
        @unlink($databasePath . '-wal');
        @unlink($databasePath . '-shm');
        rename($tmp, $databasePath);
    }

    public function latest(): ?string
    {
        $files = $this->all();

        return $files === [] ? null : end($files);
    }

    /** Place occupée par les sauvegardes, en octets. */
    public function size(): int
    {
        return array_sum(array_map('filesize', $this->all()));
    }

    /** @return list<string> du plus ancien au plus récent */
    private function all(): array
    {
        $files = glob($this->dir . '/' . self::PATTERN) ?: [];
        sort($files);

        return $files;
    }

    private static function gzip(string $from, string $to): void
    {
        $in = fopen($from, 'rb');
        $out = gzopen($to, 'wb9');
        if ($in === false || $out === false) {
            throw new \RuntimeException('Compression de la sauvegarde impossible.');
        }
        while (!feof($in)) {
            gzwrite($out, (string) fread($in, 1 << 16));
        }
        fclose($in);
        gzclose($out);
    }
}
