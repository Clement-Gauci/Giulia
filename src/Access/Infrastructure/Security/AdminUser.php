<?php
namespace App\Access\Infrastructure\Security;

use Symfony\Component\Security\Core\User\UserInterface;

/** Personne connectée au dashboard : une adresse autorisée, rien de plus. */
final readonly class AdminUser implements UserInterface
{
    public function __construct(private string $email) {}

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        return ['ROLE_ADMIN'];
    }

    public function eraseCredentials(): void {}
}
