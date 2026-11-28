<?php
namespace App\Opening\Domain;

/** Fermeture refusée ; le message, en français, s'affiche tel quel à l'écran. */
abstract class ClosureRejected extends \DomainException {}
