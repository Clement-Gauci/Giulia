<?php

namespace App\Maintenance\Infrastructure;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * `asset-map:compile` ajoute chaque nouvelle version des assets dans
 * public/assets sans jamais retirer les anciennes. Appelé APRÈS la
 * compilation, ce nettoyage supprime les fichiers absents du nouveau
 * manifest.json : le site n'a donc jamais servi d'asset manquant.
 */
final readonly class CompiledAssetsPruner
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/public/assets')]
        private string $dir,
    ) {}

    /** @return array{files: int, bytes: int} fichiers supprimés et octets libérés */
    public function prune(): array
    {
        $manifest = $this->dir . '/manifest.json';
        if (!is_file($manifest)) {
            throw new \RuntimeException('manifest.json absent : lancer asset-map:compile avant le nettoyage.');
        }

        $keep = [];
        foreach (json_decode((string) file_get_contents($manifest), true, flags: \JSON_THROW_ON_ERROR) as $publicPath) {
            $keep[$this->dir . substr($publicPath, strlen('/assets'))] = true;
        }

        $files = 0;
        $bytes = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $item) {
            $path = $item->getPathname();
            if ($item->isDir()) {
                @rmdir($path); // ne réussit que si le dossier est vide

                continue;
            }
            // Fichiers de pilotage d'AssetMapper, à la racine : manifest, importmap, entrypoints.
            if (\dirname($path) === $this->dir && str_ends_with($path, '.json')) {
                continue;
            }
            if (!isset($keep[$path])) {
                $bytes += $item->getSize();
                unlink($path);
                ++$files;
            }
        }

        return ['files' => $files, 'bytes' => $bytes];
    }
}
