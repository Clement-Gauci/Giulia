<?php

namespace App\Maintenance\UI;

use App\Maintenance\Infrastructure\Maintenance;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Entretien à la demande (en production, il se déclenche tout seul une fois
 * par jour : voir MaintenanceTrigger). Une seule ligne en sortie ; rien avec
 * --quiet, sauf en cas d'erreur.
 */
#[AsCommand(name: 'app:entretien', description: 'Entretien : sauvegarde, purge et nettoyage (automatique en production)')]
final readonly class MaintenanceCommand
{
    public function __construct(private Maintenance $maintenance) {}

    public function __invoke(
        OutputInterface $output,
        #[Option('Seulement la sauvegarde (avec sa rotation)')] bool $sauvegarde = false,
    ): int {
        $output->writeln($sauvegarde ? $this->maintenance->backupOnly() : $this->maintenance->daily());

        return Command::SUCCESS;
    }
}
