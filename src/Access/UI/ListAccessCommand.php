<?php
namespace App\Access\UI;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:acces:lister', description: 'Liste les adresses e-mail autorisées à se connecter au dashboard')]
final readonly class ListAccessCommand
{
    public function __construct(private AllowedEmailRepositoryInterface $allowedEmails) {}

    public function __invoke(SymfonyStyle $io): int
    {
        $emails = $this->allowedEmails->all();

        if ([] === $emails) {
            $io->warning('Aucune adresse autorisée : personne ne peut se connecter. Ajoutez-en une avec app:acces:ajouter.');

            return Command::SUCCESS;
        }

        $io->listing(array_map(static fn (EmailAddress $e) => $e->value, $emails));

        return Command::SUCCESS;
    }
}
