<?php

namespace App\Content\UI;

use App\Content\Infrastructure\YamlContentImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reprise des contenus YAML en base. Sans option, refuse d'écraser une base
 * déjà remplie ; `--si-vide` ne fait rien dans ce cas (utilisé par
 * `make deploy`) ; `--force` remplace tout le contenu.
 */
#[AsCommand(name: 'app:contenus:importer', description: 'Importe les contenus du site (carte, horaires…) depuis des fichiers YAML')]
final class ImportContentCommand
{
    public function __construct(
        private YamlContentImporter $importer,
        #[Autowire('%kernel.project_dir%/migrations/reprise')]
        private string $defaultSource,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Dossier des fichiers YAML')] ?string $source = null,
        #[Option('Ne rien faire si la base contient déjà des contenus', name: 'si-vide')] bool $ifEmpty = false,
        #[Option('Remplacer les contenus déjà en base')] bool $force = false,
    ): int {
        if ($this->importer->hasContent()) {
            if ($ifEmpty) {
                $io->writeln('Contenus déjà en base : rien à importer.');

                return Command::SUCCESS;
            }
            if (!$force) {
                $io->error('La base contient déjà des contenus. Utiliser --force pour les remplacer.');

                return Command::FAILURE;
            }
        }

        $counts = $this->importer->import($source ?? $this->defaultSource);
        $io->success(sprintf(
            'Contenus importés : %s.',
            implode(', ', array_map(static fn (string $t, int $n) => "$t $n", array_keys($counts), $counts)),
        ));

        return Command::SUCCESS;
    }
}
