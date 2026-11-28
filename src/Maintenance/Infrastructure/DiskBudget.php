<?php

namespace App\Maintenance\Infrastructure;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Place sur l'hébergement. Il plafonne le site à 100 Mo mais PHP ne voit pas
 * ce quota (disk_free_space donne le disque entier) : on mesure la taille
 * réelle du site, chaque jour et après les écritures importantes.
 *
 * Rien n'est jamais refusé : ce sont les plafonds structurels (une série de
 * photos par pizza, 80 pizzas, un seul PDF, sauvegardes en nombre fixe,
 * journaux plafonnés) qui garantissent le budget. Au-delà du seuil de ménage,
 * Maintenance::makeRoom() fait de la place tout seul.
 *
 * Quota à 0 (développement) : aucun suivi.
 */
final class DiskBudget
{
    /** Part du quota au-delà de laquelle le ménage automatique se déclenche (85 Mo sur 100). */
    public const THRESHOLD = 0.85;
    /** Part du quota à partir de laquelle on prévient (75 Mo sur 100). */
    public const WARNING = 0.75;

    /** Répartition affichée par la page Système, par préfixe de chemin. */
    private const CATEGORIES = [
        'photos' => 'public/media/',
        'pdf' => 'public/menu.pdf',
        'sauvegardes' => 'var/sauvegardes/',
        'journaux' => 'var/log/',
    ];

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

    public function warningLevel(): int
    {
        return (int) ($this->quota * self::WARNING);
    }

    /** Mesure la taille du site et l'enregistre ; renvoie des octets. */
    public function measure(): int
    {
        $bytes = 0;
        $parts = ['code' => 0] + array_fill_keys(array_keys(self::CATEGORIES), 0);
        $prefix = strlen(rtrim($this->projectDir, '/')) + 1;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->projectDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile() || $file->isLink()) {
                continue;
            }
            $size = $file->getSize();
            $bytes += $size;
            $relative = substr($file->getPathname(), $prefix);
            $category = 'code';
            foreach (self::CATEGORIES as $name => $path) {
                if (str_starts_with($relative, $path)) {
                    $category = $name;
                    break;
                }
            }
            $parts[$category] += $size;
        }
        @file_put_contents($this->file(), json_encode(['octets' => $bytes, 'le' => time(), 'repartition' => $parts]));

        return $bytes;
    }

    /** @return array{octets: int, le: int, repartition: array<string, int>}|null la dernière mesure */
    public function lastMeasure(): ?array
    {
        $data = json_decode((string) @file_get_contents($this->file()), true);

        return is_array($data) && isset($data['octets'], $data['le'])
            ? ['octets' => (int) $data['octets'], 'le' => (int) $data['le'], 'repartition' => array_map('intval', (array) ($data['repartition'] ?? []))]
            : null;
    }

    /** La place mesurée dépasse-t-elle le seuil de ménage ? */
    public function needsRoom(): bool
    {
        return $this->quota > 0 && ($this->lastMeasure()['octets'] ?? $this->measure()) > $this->limit();
    }

    /** À appeler après une écriture ou une suppression importante. */
    public function account(int $bytes): void
    {
        $last = $this->lastMeasure();
        if ($last !== null) {
            @file_put_contents($this->file(), json_encode(['octets' => max(0, $last['octets'] + $bytes), 'le' => $last['le'], 'repartition' => $last['repartition']]));
        }
    }

    private function file(): string
    {
        return $this->projectDir . '/var/taille.json';
    }
}
