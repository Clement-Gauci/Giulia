<?php
namespace App\Access\Domain;

/**
 * Port d'écriture des accès pour l'écran Accès (la connexion, elle, passe par
 * AllowedEmailRepositoryInterface et l'adresse d'amorçage).
 */
interface AccessStoreInterface
{
    /** @return list<AccessEntry> par ordre alphabétique */
    public function entries(): array;

    /** @return bool false si l'adresse était déjà autorisée */
    public function grant(EmailAddress $email, \DateTimeImmutable $at, string $by): bool;

    /** @return bool false si l'adresse n'était pas autorisée */
    public function revoke(EmailAddress $email): bool;

    /** Note une connexion réussie (affichée « Dernière connexion … »). */
    public function recordLogin(EmailAddress $email, \DateTimeImmutable $at): void;
}
