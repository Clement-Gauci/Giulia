<?php
namespace App\Shared\Domain;

/** Port d'écriture de l'annonce (la lecture publique passe par EstablishmentRepositoryInterface). */
interface AnnouncementStoreInterface
{
    /** Pour pré-remplir l'écran, affichée ou non ; null si aucune n'a jamais été saisie. */
    public function current(): ?AnnouncementSettings;

    public function save(AnnouncementSettings $announcement, \DateTimeImmutable $at, string $by): void;
}
