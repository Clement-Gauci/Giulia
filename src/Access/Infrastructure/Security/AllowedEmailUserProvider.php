<?php
namespace App\Access\Infrastructure\Security;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;
use App\Access\Domain\InvalidEmailAddress;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Relit la liste à chaque requête : retirer une adresse (`app:acces:retirer`)
 * coupe aussitôt les sessions ouvertes et les cookies « Rester connecté ».
 *
 * @implements UserProviderInterface<AdminUser>
 */
final readonly class AllowedEmailUserProvider implements UserProviderInterface
{
    public function __construct(private AllowedEmailRepositoryInterface $allowedEmails) {}

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        try {
            $email = EmailAddress::fromString($identifier);
        } catch (InvalidEmailAddress) {
            throw new UserNotFoundException();
        }

        if (!$this->allowedEmails->contains($email)) {
            $exception = new UserNotFoundException();
            $exception->setUserIdentifier($identifier);

            throw $exception;
        }

        return new AdminUser($email->value);
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof AdminUser) {
            throw new UnsupportedUserException();
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return AdminUser::class === $class;
    }
}
