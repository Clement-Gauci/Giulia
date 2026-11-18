<?php
namespace App\Access\Domain;

/** Issue de la vérification d'un code saisi. */
final readonly class Verification
{
    private function __construct(
        public VerificationOutcome $outcome,
        public int $attemptsLeft = 0,
        public ?\DateTimeImmutable $retryAt = null,
    ) {}

    public static function accepted(): self { return new self(VerificationOutcome::Accepted); }
    public static function wrong(int $attemptsLeft): self { return new self(VerificationOutcome::Wrong, $attemptsLeft); }
    public static function expired(): self { return new self(VerificationOutcome::Expired); }
    public static function blocked(\DateTimeImmutable $retryAt): self { return new self(VerificationOutcome::Blocked, retryAt: $retryAt); }
}
