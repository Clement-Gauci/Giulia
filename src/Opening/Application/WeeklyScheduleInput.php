<?php
namespace App\Opening\Application;

/**
 * Saisie de la semaine. `days` est indexé par Weekday::value (1 = lundi …
 * 7 = dimanche) : ['open' => bool, 'slots' => [['10:00', '14:30'], …]].
 * Un jour absent est fermé ; les créneaux d'un jour fermé sont ignorés.
 */
final readonly class WeeklyScheduleInput
{
    /** @param array<int, array{open: bool, slots: list<array{string, string}>}> $days */
    public function __construct(public array $days) {}
}
