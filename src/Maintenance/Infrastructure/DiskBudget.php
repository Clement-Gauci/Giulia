<?php

namespace App\Maintenance\Infrastructure;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Garde-fou disque. L'hébergement plafonne le site à 100 Mo mais PHP ne voit
 * pas ce quota (disk_free_space donne le disque entier) : on mesure la taille
 * réelle du site, chaque jour, et toute écriture de fichier du dashboard
 * (photo, PDF, sauvegarde) vérifie qu'elle tient sous le seuil de sécurité.
 * Le site public n'écrit jamais de fichier : il ne peut pas être bloqué.
 *
 * Quota à 0 (développement) : aucune limite.
 */
final class DiskBudget
{
    /** Part du quota au-delà de laquelle on refuse d'écrire (85 Mo sur 100). */
    public const THRESHOLD = 0.85;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
        #[Autowire('%giulia.disk_quota%')]
        private int $quota,
    ) {}

    public function quota(): int
    {
        return $this->quota;
    }

    public function limit(): int
    {
        return (int) ($this->quota * self::THRESHOLD);
    }

    /** Mesure la taille du site et l'enregistre ; renvoie des octets. */
    public function measure(): int
    {
        $bytes = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->projectDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile() && !$file->isLink()) {
                $bytes += $file->getSize();
            }
        }
        @file_put_contents($this->file(), json_encode(['octets' => $bytes, 'le' => time()]));

        return $bytes;
    }

    /** @return array{octets: int, le: int}|null la dernière mesure */
    public function lastMeasure(): ?array
    {
        $data = json_decode((string) @file_get_contents($this->file()), true);

        return is_array($data) && isset($data['octets'], $data['le']) ? ['octets' => (int) $data['octets'], 'le' => (int) $data['le']] : null;
    }

    /** L'écriture de `$bytes` octets de plus tient-elle sous le seuil ? */
    public function allows(int $bytes): bool
    {
        if ($this->quota <= 0) {
            return true;
        }

        return ($this->lastMeasure()['octets'] ?? $this->measure()) + $bytes <= $this->limit();
    }

    /** À appeler après une écriture ou une suppression importante. */
    public function account(int $bytes): void
    {
        $last = $this->lastMeasure();
        if ($last !== null) {
            @file_put_contents($this->file(), json_encode(['octets' => max(0, $last['octets'] + $bytes), 'le' => $last['le']]));
        }
    }

    private function file(): string
    {
        return $this->projectDir . '/var/taille.json';
    }
}
