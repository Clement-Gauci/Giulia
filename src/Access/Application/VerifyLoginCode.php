<?php
namespace App\Access\Application;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginCodeStoreInterface;
use App\Access\Domain\LoginThrottle;
use App\Access\Domain\Verification;
use App\Shared\Domain\Clock;

/**
 * Étape 2 de la connexion : vérifier le code saisi.
 *
 * Deux compteurs : celui du code (5 essais, puis il ne sert plus) et le
 * limiteur adresse + IP (5 échecs, puis 15 minutes de blocage). C'est ce
 * dernier qui fait foi : il survit à la suppression du cookie de session et au
 * renouvellement du code.
 */
final readonly class VerifyLoginCode
{
    public function __construct(
        private LoginCodeStoreInterface $codes,
        private LoginThrottle $throttle,
        private Clock $clock,
    ) {}

    public function __invoke(EmailAddress $email, string $candidate, string $ip): Verification
    {
        if (null !== $retryAt = $this->throttle->blockedUntil($email, $ip)) {
            return Verification::blocked($retryAt);
        }

        $code = $this->codes->find($email);

        if (null === $code || !$code->isUsable($this->clock->now())) {
            $this->codes->remove($email);

            return Verification::expired();
        }

        if ($code->matches($candidate)) {
            // Usage unique : le code disparaît dès qu'il a servi.
            $this->codes->remove($email);
            $this->throttle->clearFailures($email, $ip);

            return Verification::accepted();
        }

        $code = $code->withFailedAttempt();
        $this->codes->save($code);
        $left = $this->throttle->recordFailure($email, $ip);

        if (0 === $left) {
            $this->codes->remove($email);

            return Verification::blocked($this->throttle->blockedUntil($email, $ip) ?? $this->clock->now()->modify('+15 minutes'));
        }

        if (0 === $code->attemptsLeft) {
            $this->codes->remove($email);

            return Verification::expired();
        }

        return Verification::wrong(min($left, $code->attemptsLeft));
    }
}
