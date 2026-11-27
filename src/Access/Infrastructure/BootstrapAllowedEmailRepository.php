<?php

namespace App\Access\Infrastructure;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;
use App\Access\Domain\InvalidEmailAddress;
use App\Access\Infrastructure\Doctrine\DoctrineAllowedEmailRepository;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Première adresse autorisée, sans console : tant que la liste est VIDE,
 * l'adresse ADMIN_BOOTSTRAP_EMAIL (.env.local) est inscrite dès qu'on la
 * consulte, c'est-à-dire à sa première demande de code. Dès qu'une adresse
 * existe, la variable ne sert plus (et l'écran des accès empêche de retirer
 * la dernière).
 */
#[AsDecorator(decorates: DoctrineAllowedEmailRepository::class)]
final readonly class BootstrapAllowedEmailRepository implements AllowedEmailRepositoryInterface
{
    private ?EmailAddress $bootstrap;

    public function __construct(
        #[AutowireDecorated]
        private AllowedEmailRepositoryInterface $inner,
        #[Autowire('%env(default::ADMIN_BOOTSTRAP_EMAIL)%')]
        ?string $bootstrapEmail = null,
    ) {
        try {
            $this->bootstrap = $bootstrapEmail === null || trim($bootstrapEmail) === '' ? null : EmailAddress::fromString($bootstrapEmail);
        } catch (InvalidEmailAddress) {
            $this->bootstrap = null;
        }
    }

    public function add(EmailAddress $email): bool
    {
        return $this->inner->add($email);
    }

    public function remove(EmailAddress $email): bool
    {
        return $this->inner->remove($email);
    }

    public function contains(EmailAddress $email): bool
    {
        if ($this->inner->contains($email)) {
            return true;
        }
        if ($this->bootstrap !== null && $this->bootstrap->equals($email) && $this->inner->all() === []) {
            $this->inner->add($email);

            return true;
        }

        return false;
    }

    public function all(): array
    {
        return $this->inner->all();
    }

    public function bootstrapEmail(): ?EmailAddress
    {
        return $this->bootstrap;
    }
}
