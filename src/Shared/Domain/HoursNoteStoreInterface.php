<?php
namespace App\Shared\Domain;

interface HoursNoteStoreInterface
{
    /** Pour pré-remplir l'écran, affichée ou non. */
    public function load(): HoursNote;

    public function save(HoursNote $note, \DateTimeImmutable $at, string $by): void;
}
