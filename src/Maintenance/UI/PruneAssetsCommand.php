<?php

namespace App\Maintenance\UI;

use App\Maintenance\Infrastructure\CompiledAssetsPruner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:assets:nettoyer', description: 'Supprime les anciennes versions des assets compilés (après asset-map:compile)')]
final readonly class PruneAssetsCommand
{
    public function __construct(private CompiledAssetsPruner $pruner) {}

    public function __invoke(OutputInterface $output): int
    {
        $result = $this->pruner->prune();
        $output->writeln(sprintf('Assets : %d ancien(s) fichier(s) supprimé(s), %d Ko libérés.', $result['files'], intdiv($result['bytes'], 1024)));

        return Command::SUCCESS;
    }
}
