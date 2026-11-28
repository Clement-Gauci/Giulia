<?php
namespace App\Shared\Application;

/** Saisie de l'annonce de l'accueil (dates facultatives, incluses). */
final readonly class AnnouncementInput
{
    public function __construct(
        public bool $active,
        public string $title,
        public string $text,
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $until = null,
    ) {}
}
