<?php
namespace App\Access\Domain;

/**
 * Liste des adresses autorisées à entrer dans le dashboard. Pas de rôles, pas
 * de comptes : une adresse présente ici ouvre l'accès, la retirer le coupe.
 */
interface AllowedEmailRepositoryInterface
{
    /** @return bool false si l'adresse était déjà autorisée */
    public function add(EmailAddress $email): bool;

    /** @return bool false si l'adresse n'était pas autorisée */
    public function remove(EmailAddress $email): bool;

    public function contains(EmailAddress $email): bool;

    /** @return list<EmailAddress> par ordre alphabétique */
    public function all(): array;
}
