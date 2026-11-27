<?php

namespace App\Maintenance\Infrastructure;

/**
 * Lecture minimale d'un fichier .env : clés, valeurs, commentaires qui les
 * précèdent et marqueur « obligatoire » / « facultatif ».
 *
 * Sans aucune dépendance : bin/env-sync.php l'inclut avant même que les
 * dépendances Composer soient installées.
 */
final class EnvFile
{
    private const ASSIGNMENT = '/^\s*(?:export\s+)?([A-Z][A-Z0-9_]*)\s*=(.*)$/';
    private const COMMENTED_ASSIGNMENT = '/^\s*#\s*([A-Z][A-Z0-9_]*)\s*=/';

    /**
     * @param array<string, array{value: string, line: string, comments: list<string>, required: bool}> $entries clés actives
     * @param list<string> $commented clés présentes mais commentées (#CLE=…)
     */
    private function __construct(public readonly array $entries, public readonly array $commented) {}

    public static function fromFile(string $path): self
    {
        return self::parse(is_file($path) ? (string) file_get_contents($path) : '');
    }

    public static function parse(string $content): self
    {
        $entries = [];
        $commented = [];
        $comments = [];
        foreach (preg_split('/\R/', $content) as $line) {
            if (preg_match(self::ASSIGNMENT, $line, $m)) {
                $required = true;
                foreach ($comments as $comment) {
                    if (preg_match('/^#\s*(obligatoire|facultatif)\b/i', $comment, $marker)) {
                        $required = strtolower($marker[1]) === 'obligatoire';
                    }
                }
                $entries[$m[1]] = ['value' => self::unquote(trim($m[2])), 'line' => trim($line), 'comments' => $comments, 'required' => $required];
                $comments = [];
            } elseif (preg_match(self::COMMENTED_ASSIGNMENT, $line, $m)) {
                $commented[] = $m[1];
                $comments[] = $line;
            } elseif (str_starts_with(ltrim($line), '#')) {
                $comments[] = $line;
            } else {
                $comments = []; // une ligne vide sépare les blocs
            }
        }

        return new self($entries, array_values(array_unique($commented)));
    }

    public function has(string $key): bool
    {
        return isset($this->entries[$key]);
    }

    public function mentions(string $key): bool
    {
        return $this->has($key) || in_array($key, $this->commented, true);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->entries);
    }

    private static function unquote(string $value): string
    {
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
            return substr($value, 1, -1);
        }
        // Commentaire en fin de ligne sur une valeur non entre guillemets.
        return trim((string) preg_replace('/\s+#.*$/', '', $value));
    }
}
