<?php

namespace App\Maintenance\Infrastructure;

/**
 * Synchronise .env.local sur le modèle .env.local.dist, sans jamais toucher
 * à une valeur existante :
 *
 * - .env.local absent : il est créé à partir du modèle ;
 * - clé du modèle absente : ajoutée en fin de fichier avec son commentaire
 *   et sa valeur d'exemple. Hors production (APP_ENV ≠ prod), une clé qui a
 *   déjà une valeur par défaut dans .env est ajoutée COMMENTÉE, pour ne pas
 *   changer le comportement du poste de développement ;
 * - clé de .env.local absente du modèle : signalée comme obsolète ; avec
 *   `$clean`, elle est commentée après une copie .env.local.bak.
 *
 * Idempotent : un second passage ne change rien. Sans dépendance (voir
 * bin/env-sync.php).
 */
final class EnvSynchronizer
{
    /** @return list<string> lignes de compte rendu */
    public function sync(string $distPath, string $localPath, string $defaultsPath, bool $clean = false): array
    {
        if (!is_file($distPath)) {
            throw new \RuntimeException(sprintf('Modèle introuvable : %s', $distPath));
        }

        if (!is_file($localPath)) {
            copy($distPath, $localPath);

            return [sprintf('✔ %s créé à partir de %s : renseignez ses valeurs.', basename($localPath), basename($distPath))];
        }

        $dist = EnvFile::fromFile($distPath);
        $local = EnvFile::fromFile($localPath);
        $defaults = EnvFile::fromFile($defaultsPath);
        $isProd = ($local->entries['APP_ENV']['value'] ?? 'prod') === 'prod';
        $content = (string) file_get_contents($localPath);
        $report = [];

        $added = [];
        foreach ($dist->entries as $key => $entry) {
            if ($local->mentions($key)) {
                continue;
            }
            $commentOut = !$isProd && $defaults->has($key);
            $added[] = implode("\n", [...$entry['comments'], ($commentOut ? '#' : '') . $entry['line']]);
            $report[] = $commentOut
                ? sprintf('✔ %s ajoutée en commentaire (valeur par défaut de .env conservée hors production).', $key)
                : sprintf('✔ %s ajoutée avec sa valeur d\'exemple : à vérifier.', $key);
        }

        $obsolete = array_values(array_filter($local->keys(), static fn (string $k) => !$dist->has($k)));
        if ($clean && $obsolete !== []) {
            copy($localPath, $localPath . '.bak');
            foreach ($obsolete as $key) {
                $content = (string) preg_replace('/^(\s*(?:export\s+)?' . preg_quote($key, '/') . '\s*=)/m', '# obsolète (make env) : $1', $content);
                $report[] = sprintf('✔ %s obsolète : commentée (copie dans %s.bak).', $key, basename($localPath));
            }
        } else {
            foreach ($obsolete as $key) {
                $report[] = sprintf('⚠ %s n\'existe plus dans le modèle : à retirer (make env NETTOYER=1).', $key);
            }
        }

        if ($added !== []) {
            $content = rtrim($content, "\n") . "\n\n" . implode("\n\n", $added) . "\n";
        }
        if ($added !== [] || ($clean && $obsolete !== [])) {
            file_put_contents($localPath, $content);
        }

        return $report === [] ? [sprintf('✔ %s est à jour.', basename($localPath))] : $report;
    }
}
