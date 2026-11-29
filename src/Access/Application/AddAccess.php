<?php
namespace App\Access\Application;

use App\Access\Domain\AccessRejected;
use App\Access\Domain\AccessStoreInterface;
use App\Access\Domain\EmailAddress;
use App\Access\Domain\InvalidEmailAddress;
use App\Shared\Domain\Clock;

/**
 * Autorise une adresse à se connecter au dashboard (elle recevra un code à
 * sa première demande). 20 adresses au plus.
 */
final readonly class AddAccess
{
    public const MAX_ACCESSES = 20;

    public function __construct(
        private AccessStoreInterface $accesses,
        private Clock $clock,
    ) {}

    /** @throws AccessRejected */
    public function __invoke(string $email, EmailAddress $by): EmailAddress
    {
        try {
            $address = EmailAddress::fromString($email);
        } catch (InvalidEmailAddress $e) {
            throw new AccessRejected($e->getMessage(), previous: $e);
        }
        foreach ($this->accesses->entries() as $entry) {
            if ($entry->email->equals($address)) {
                throw new AccessRejected(sprintf('%s a déjà accès au dashboard.', $address->value));
            }
        }
        if (count($this->accesses->entries()) >= self::MAX_ACCESSES) {
            throw new AccessRejected(sprintf('%d adresses au maximum : retirez-en une avant d’en ajouter une autre.', self::MAX_ACCESSES));
        }

        $this->accesses->grant($address, $this->clock->now(), $by->value);

        return $address;
    }
}
