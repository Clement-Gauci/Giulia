<?php

namespace App\Shared\Domain;

/**
 * Jours du calendrier de la pizzeria (Europe/Paris), indépendants du fuseau
 * par défaut de PHP (UTC en local et en test, Europe/Paris chez OVH). Les
 * dates calendaires (fermetures, jours spéciaux…) se comparent en JOURS,
 * jamais en instants : minuit UTC du 25 n'est pas minuit à Paris.
 */
final class CalendarDay
{
    public const TIMEZONE = 'Europe/Paris';

    /** Minuit, à Paris, du jour où tombe `$date` à Paris. */
    public static function of(\DateTimeImmutable $date): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!Y-m-d', self::key($date), new \DateTimeZone(self::TIMEZONE));
    }

    /**
     * Nombre de jours calendaires de `$from` à `$to` (négatif si `$to` est
     * avant), sans l'écart d'une heure des changements d'heure.
     */
    public static function daysBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        $utc = new \DateTimeZone('UTC');
        $interval = (new \DateTimeImmutable(self::key($from), $utc))->diff(new \DateTimeImmutable(self::key($to), $utc));

        return $interval->invert ? -$interval->days : $interval->days;
    }

    /** « 2026-12-25 » : le jour à Paris, pour comparer. */
    public static function key(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y-m-d');
    }
}
