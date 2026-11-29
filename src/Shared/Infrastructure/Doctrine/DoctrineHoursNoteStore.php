<?php

namespace App\Shared\Infrastructure\Doctrine;

use App\Shared\Domain\HoursNote;
use App\Shared\Domain\HoursNoteStoreInterface;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineHoursNoteStore implements HoursNoteStoreInterface
{
    public function __construct(private EntityManagerInterface $em) {}

    public function load(): HoursNote
    {
        $s = $this->settings();
        // Une valeur ancienne invalide ne bloque pas l'écran : elle est relue telle quelle, masquée si vide.
        return new HoursNote(mb_substr($s->hoursNote, 0, HoursNote::MAX_LENGTH), $s->hoursNoteActive && trim($s->hoursNote) !== '');
    }

    public function save(HoursNote $note, \DateTimeImmutable $at, string $by): void
    {
        $s = $this->settings();
        $s->hoursNote = $note->text;
        $s->hoursNoteActive = $note->active;
        $s->updatedAt = $at;
        $s->updatedBy = $by;
        $this->em->flush();
    }

    private function settings(): SiteSettingsEntity
    {
        return $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID)
            ?? throw new \LogicException('Coordonnées absentes de la base : lancer « php bin/console app:contenus:importer ».');
    }
}
