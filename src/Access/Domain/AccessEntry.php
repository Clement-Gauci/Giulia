<?php
namespace App\Access\Domain;

/** Une adresse autorisée, telle que l'écran Accès la liste. */
final readonly class AccessEntry
{
    public function __construct(
        public EmailAddress $email,
        public \DateTimeImmutable $addedAt,
        public ?string $addedBy,
        public ?\DateTimeImmutable $lastLoginAt = null,
    ) {}
}
