<?php

namespace App\Shared\Infrastructure\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DateTimeImmutableType;

/**
 * Instants (DATETIME) stockés en UTC, quel que soit le fuseau de l'objet :
 * l'horloge du site est à l'heure de Paris, et SQLite ne garde pas le fuseau.
 * Sans cette conversion, une heure de Paris relue comme de l'UTC se décalait
 * d'1 h (2 h en été) à l'affichage. Les dates seules (DATE) ne sont pas
 * concernées : un jour reste un jour.
 */
final class UtcDateTimeImmutableType extends DateTimeImmutableType
{
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value instanceof \DateTimeImmutable) {
            $value = $value->setTimezone(new \DateTimeZone('UTC'));
        }

        return parent::convertToDatabaseValue($value, $platform);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?\DateTimeImmutable
    {
        if ($value === null || $value instanceof \DateTimeImmutable) {
            return $value;
        }
        $utc = new \DateTimeZone('UTC');
        $date = \DateTimeImmutable::createFromFormat('!' . $platform->getDateTimeFormatString(), (string) $value, $utc)
            ?: new \DateTimeImmutable((string) $value, $utc);

        return $date;
    }
}
