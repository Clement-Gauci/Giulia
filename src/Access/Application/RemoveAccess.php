<?php
namespace App\Access\Application;

use App\Access\Domain\AccessRejected;
use App\Access\Domain\AccessStoreInterface;
use App\Access\Domain\EmailAddress;
use App\Access\Domain\InvalidEmailAddress;

/**
 * Retire un accès ; il est coupé aussitôt, « Rester connecté » compris. On ne
 * retire ni son propre accès ni la dernière adresse : le dashboard ne doit
 * jamais se retrouver sans personne (seule la console pourrait le rouvrir).
 */
final readonly class RemoveAccess
{
    public function __construct(private AccessStoreInterface $accesses) {}

    /** @throws AccessRejected */
    public function __invoke(string $email, EmailAddress $by): void
    {
        try {
            $address = EmailAddress::fromString($email);
        } catch (InvalidEmailAddress $e) {
            throw new AccessRejected($e->getMessage(), previous: $e);
        }
        if ($address->equals($by)) {
            throw new AccessRejected('Vous ne pouvez pas retirer votre propre accès : demandez-le à une autre personne autorisée.');
        }
        $entries = $this->accesses->entries();
        $known = false;
        foreach ($entries as $entry) {
            $known = $known || $entry->email->equals($address);
        }
        if (!$known) {
            throw new AccessRejected(sprintf('%s n’a déjà plus accès.', $address->value));
        }
        if (count($entries) <= 1) {
            throw new AccessRejected('C’est la dernière adresse autorisée : ajoutez-en une autre avant de la retirer.');
        }

        $this->accesses->revoke($address);
    }
}
