<?php
namespace App\Access\Domain;

/**
 * Code de connexion à 6 chiffres : valable 10 minutes, 5 essais, usage unique.
 *
 * Pour une adresse non autorisée, on tire un code « leurre » qui n'est jamais
 * envoyé et ne correspond à rien : le parcours reste identique à celui d'une
 * adresse autorisée, sans rien révéler.
 */
final readonly class LoginCode
{
    public const string VALIDITY = 'PT10M';
    public const int MAX_ATTEMPTS = 5;

    private function __construct(
        public EmailAddress $email,
        private ?string $code,
        public \DateTimeImmutable $requestedAt,
        public int $attemptsLeft,
    ) {}

    public static function issue(EmailAddress $email, string $code, \DateTimeImmutable $now): self
    {
        if (1 !== preg_match('/^\d{6}$/', $code)) {
            throw new \InvalidArgumentException('Un code de connexion compte exactement 6 chiffres.');
        }

        return new self($email, $code, $now, self::MAX_ATTEMPTS);
    }

    public static function decoy(EmailAddress $email, \DateTimeImmutable $now): self
    {
        return new self($email, null, $now, self::MAX_ATTEMPTS);
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->requestedAt->add(new \DateInterval(self::VALIDITY));
    }

    /** Expiré, ou épuisé par trop d'essais : dans les deux cas, il ne sert plus. */
    public function isUsable(\DateTimeImmutable $now): bool
    {
        return $now < $this->expiresAt() && $this->attemptsLeft > 0;
    }

    public function matches(string $candidate): bool
    {
        return null !== $this->code && hash_equals($this->code, $candidate);
    }

    public function withFailedAttempt(): self
    {
        return new self($this->email, $this->code, $this->requestedAt, max(0, $this->attemptsLeft - 1));
    }
}
