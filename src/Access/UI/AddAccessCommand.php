<?php
namespace App\Access\UI;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;
use App\Access\Domain\InvalidEmailAddress;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:acces:ajouter', description: 'Autorise une adresse e-mail à se connecter au dashboard')]
final readonly class AddAccessCommand
{
    public function __construct(private AllowedEmailRepositoryInterface $allowedEmails) {}

    public function __invoke(SymfonyStyle $io, #[Argument('Adresse e-mail à autoriser')] string $email): int
    {
        try {
            $address = EmailAddress::fromString($email);
        } catch (InvalidEmailAddress $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        if (!$this->allowedEmails->add($address)) {
            $io->note(sprintf('%s est déjà autorisée.', $address->value));

            return Command::SUCCESS;
        }

        $io->success(sprintf('%s peut désormais se connecter au dashboard.', $address->value));

        return Command::SUCCESS;
    }
}
