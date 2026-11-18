<?php
namespace App\Access\UI;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;
use App\Access\Domain\InvalidEmailAddress;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:acces:retirer', description: 'Retire à une adresse e-mail l\'accès au dashboard')]
final readonly class RemoveAccessCommand
{
    public function __construct(private AllowedEmailRepositoryInterface $allowedEmails) {}

    public function __invoke(SymfonyStyle $io, #[Argument('Adresse e-mail à retirer')] string $email): int
    {
        try {
            $address = EmailAddress::fromString($email);
        } catch (InvalidEmailAddress $e) {
            $io->error($e->getMessage());

            return Command::INVALID;
        }

        if (!$this->allowedEmails->remove($address)) {
            $io->warning(sprintf('%s n\'était pas autorisée.', $address->value));

            return Command::FAILURE;
        }

        $io->success(sprintf('%s ne peut plus se connecter. Ses sessions ouvertes sont coupées.', $address->value));

        return Command::SUCCESS;
    }
}
