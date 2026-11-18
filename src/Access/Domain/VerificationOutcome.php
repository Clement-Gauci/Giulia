<?php
namespace App\Access\Domain;

enum VerificationOutcome
{
    case Accepted;
    /** Code faux, des essais restent. */
    case Wrong;
    /** Code périmé, épuisé ou inexistant : il faut en redemander un. */
    case Expired;
    /** Trop d'échecs : connexion bloquée jusqu'à l'heure de reprise. */
    case Blocked;
}
