<?php
namespace App\Shared\Domain;

/** Port d'écriture de l'annonce (la lecture publique passe par EstablishmentRepositoryInterface). */
interface AnnouncementStoreInterface
{
    public function save(AnnouncementSettings $announcement, \DateTimeImmutable $at, string $by): void;
}
