<?php
namespace App\Access\Application;

use App\Access\Domain\AllowedEmailRepositoryInterface;
use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginCode;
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
 *
 * Pour une adresse inconnue, aucun code n'a été rangé : tant que la demande
 * est dans sa validité, chaque saisie compte comme un code erroné, avec les
 * mêmes messages et le même blocage qu'une adresse autorisée. Pour une adresse
 * autorisée, un code absent a servi ou expiré.
 */
final readonly class VerifyLoginCode
{
    public function __construct(
        private LoginCodeStoreInterface $codes,
        private AllowedEmailRepositoryInterface $allowedEmails,
        private LoginThrottle $throttle,
        private Clock $clock,
    ) {}

    /**
     * @param \DateTimeImmutable|null $requestedAt heure de la demande de code,
     *        retenue par la session : sans code rangé, elle seule dit si la
     *        demande est encore valable
     */
    public function __invoke(EmailAddress $email, string $candidate, string $ip, ?\DateTimeImmutable $requestedAt = null): Verification
    {
        if (null !== $retryAt = $this->throttle->consumeGlobalAttempt()) {
            return Verification::blocked($retryAt);
        }
        if (null !== $retryAt = $this->throttle->blockedUntil($email, $ip)) {
            return Verification::blocked($retryAt);
        }

        $code = $this->codes->find($email);

        if (null === $code && $this->stillValid($requestedAt) && !$this->allowedEmails->contains($email)) {
            return $this->failed($email, $ip, LoginCode::MAX_ATTEMPTS);
        }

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

        return $this->failed($email, $ip, $code->attemptsLeft);
    }

    private function failed(EmailAddress $email, string $ip, int $codeAttemptsLeft): Verification
    {
        $left = $this->throttle->recordFailure($email, $ip);

        if (0 === $left) {
            $this->codes->remove($email);

            return Verification::blocked($this->throttle->blockedUntil($email, $ip) ?? $this->clock->now()->modify('+15 minutes'));
        }

        if (0 === $codeAttemptsLeft) {
            $this->codes->remove($email);

            return Verification::expired();
        }

        return Verification::wrong(min($left, $codeAttemptsLeft));
    }

    private function stillValid(?\DateTimeImmutable $requestedAt): bool
    {
        return null !== $requestedAt
            && $this->clock->now() < $requestedAt->add(new \DateInterval(LoginCode::VALIDITY));
    }
}
