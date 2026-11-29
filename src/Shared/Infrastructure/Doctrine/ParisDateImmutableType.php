<?php

namespace App\Shared\Infrastructure\Doctrine;

use App\Shared\Domain\CalendarDay;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DateImmutableType;

/**
 * Remplace le type « date_immutable » (config/packages/doctrine.yaml) : une
 * date calendaire est écrite par son jour à Paris et relue à minuit, à Paris,
 * quel que soit date_default_timezone (sinon PHP la relit dans le fuseau par
 * défaut : minuit UTC en local, minuit Paris chez OVH, et les comparaisons
 * diffèrent selon l'environnement).
 */
final class ParisDateImmutableType extends DateImmutableType
{
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value instanceof \DateTimeImmutable) {
            return CalendarDay::key($value);
        }

        return parent::convertToDatabaseValue($value, $platform);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?\DateTimeImmutable
    {
        if ($value === null || $value instanceof \DateTimeImmutable) {
            return $value;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $value, 0, 10), new \DateTimeZone(CalendarDay::TIMEZONE));
        if ($date === false) {
            return parent::convertToPHPValue($value, $platform);
        }

        return $date;
    }
}
