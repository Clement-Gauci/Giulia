<?php

namespace App\Maintenance\UI;

use App\Maintenance\Infrastructure\HealthCheck;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Diagnostic de l'installation (voir HealthCheck ; mêmes contrôles que la page
 * /admin/systeme). Une ligne par contrôle :
 *   ✔ bon · ⚠ à surveiller (n'empêche rien) · ✖ bloquant (code de sortie 1).
 *
 * --avant-deploiement : seulement ce qui doit être prêt AVANT le déploiement.
 */
#[AsCommand(name: 'app:verifier', description: 'Vérifie la configuration, PHP, les fichiers, la base et l\'hébergement')]
final readonly class VerifyCommand
{
    private const ICONS = ['ok' => '✔', 'warning' => '⚠', 'error' => '✖'];

    public function __construct(private HealthCheck $health) {}

    public function __invoke(
        OutputInterface $output,
        #[Option('Seulement les contrôles nécessaires avant le déploiement', name: 'avant-deploiement')] bool $beforeDeploy = false,
    ): int {
        $section = null;
        $count = ['ok' => 0, 'warning' => 0, 'error' => 0];
        foreach ($this->health->run($beforeDeploy) as $row) {
            if ($row['section'] !== $section) {
                $output->writeln(['', $section = $row['section']]);
            }
            $output->writeln(sprintf('  %s %s', self::ICONS[$row['level']], $row['message']));
            ++$count[$row['level']];
        }

        $output->writeln('');
        if ($count['error'] > 0) {
            $output->writeln(sprintf('✖ %d problème(s) bloquant(s), %d avertissement(s).', $count['error'], $count['warning']));

            return Command::FAILURE;
        }
        $output->writeln($count['warning'] > 0 ? sprintf('✔ Rien de bloquant, %d avertissement(s).', $count['warning']) : '✔ Tout est en ordre.');

        return Command::SUCCESS;
    }
}
