<?php

namespace App\Opening\Domain;

/** Lecture des jours spéciaux pour les calculs publics (statut, réouverture, JSON-LD). */
interface SpecialDayRepositoryInterface
{
    public function specialDays(): SpecialDayCalendar;
}
