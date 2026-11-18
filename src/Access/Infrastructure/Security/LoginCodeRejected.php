<?php
namespace App\Access\Infrastructure\Security;

use App\Access\Domain\Verification;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/** Code refusé : porte le verdict jusqu'à `onAuthenticationFailure`. */
final class LoginCodeRejected extends AuthenticationException
{
    public function __construct(
        public readonly Verification $verification,
        public readonly string $entered = '',
    )
    {
        parent::__construct('Code de connexion refusé.');
    }
}
