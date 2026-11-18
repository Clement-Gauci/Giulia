<?php
namespace App\Access\Domain;

/**
 * Un seul code en cours par adresse, quel que soit l'appareil : en ranger un
 * nouveau remplace (donc invalide) le précédent.
 */
interface LoginCodeStoreInterface
{
    public function save(LoginCode $code): void;

    public function find(EmailAddress $email): ?LoginCode;

    public function remove(EmailAddress $email): void;
}
