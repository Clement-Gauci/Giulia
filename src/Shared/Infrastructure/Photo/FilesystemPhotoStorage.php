<?php

namespace App\Shared\Infrastructure\Photo;

use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoStorageInterface;
use App\Shared\Domain\Photo\ProcessedPhoto;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Photos envoyées depuis le dashboard, dans public/media/<profil>/ :
 * `<clé>.webp`, `<clé>-sm.webp` (si le profil en a une) et `<clé>-blur.jpg`,
 * mêmes noms que les photos d'origine sous assets/images/.
 *
 * Le déploiement n'envoie jamais public/media/ : son .htaccess (images
 * seulement, cache long) est donc écrit ici, à la première photo.
 */
final class FilesystemPhotoStorage implements PhotoStorageInterface
{
    /** Clés produites par StorePhoto : jamais de chemin, de point ni de majuscule. */
    private const KEY_PATTERN = '/^[a-z0-9][a-z0-9-]{0,79}$/';

    private const HTACCESS = <<<'HTACCESS'
        # Écrit par l'application (FilesystemPhotoStorage) : ce dossier n'est pas
        # déployé. Seules les photos sont servies, jamais un script.
        Require all denied
        <FilesMatch "^[a-z0-9-]+\.(webp|jpg)$">
            Require all granted
        </FilesMatch>
        <IfModule mod_headers.c>
            # Une clé ne désigne jamais deux photos : cache d'un an.
            Header set Cache-Control "public, max-age=31536000, immutable"
            Header set X-Content-Type-Options "nosniff"
        </IfModule>

        HTACCESS;

    public function __construct(
        #[Autowire('%kernel.project_dir%/public/media')]
        private string $root,
    ) {}

    public function save(PhotoKind $kind, string $key, ProcessedPhoto $photo): void
    {
        $dir = $this->dir($kind, $key);
        $this->ensureHtaccess();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException(sprintf('Dossier des photos impossible à créer : %s', $dir));
        }

        $files = ["$key.webp" => $photo->main, "$key-blur.jpg" => $photo->blur];
        if ($photo->small !== null) {
            $files["$key-sm.webp"] = $photo->small;
        }
        foreach ($files as $name => $bytes) {
            self::writeAtomically("$dir/$name", $bytes);
        }
    }

    public function delete(PhotoKind $kind, string $key): void
    {
        $dir = $this->dir($kind, $key);
        foreach (["$key.webp", "$key-sm.webp", "$key-blur.jpg"] as $name) {
            if (is_file("$dir/$name")) {
                @unlink("$dir/$name");
            }
        }
    }

    public function exists(PhotoKind $kind, string $key): bool
    {
        return preg_match(self::KEY_PATTERN, $key) === 1 && is_file(sprintf('%s/%s/%s.webp', $this->root, $kind->value, $key));
    }

    public function keys(PhotoKind $kind): array
    {
        $keys = [];
        foreach (glob(sprintf('%s/%s/*.webp', $this->root, $kind->value)) ?: [] as $file) {
            $key = basename($file, '.webp');
            if (str_ends_with($key, '-sm') || preg_match(self::KEY_PATTERN, $key) !== 1) {
                continue;
            }
            $keys[$key] = (new \DateTimeImmutable())->setTimestamp((int) filemtime($file));
        }

        return $keys;
    }

    private function dir(PhotoKind $kind, string $key): string
    {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new \InvalidArgumentException(sprintf('Clé de photo invalide : « %s ».', $key));
        }

        return sprintf('%s/%s', $this->root, $kind->value);
    }

    private function ensureHtaccess(): void
    {
        $file = $this->root . '/.htaccess';
        if (is_file($file) && file_get_contents($file) === self::HTACCESS) {
            return;
        }
        if (!is_dir($this->root)) {
            @mkdir($this->root, 0755, true);
        }
        self::writeAtomically($file, self::HTACCESS);
    }

    /** Écrit à part puis renomme : jamais de fichier à moitié écrit, même quota plein. */
    private static function writeAtomically(string $file, string $bytes): void
    {
        $part = $file . '.part';
        if (@file_put_contents($part, $bytes) !== strlen($bytes)) {
            @unlink($part);
            throw new \RuntimeException(sprintf('Écriture impossible (place disque ?) : %s', basename($file)));
        }
        if (!@rename($part, $file)) {
            @unlink($part);
            throw new \RuntimeException(sprintf('Écriture impossible : %s', basename($file)));
        }
    }
}
