<?php

namespace App\Shared\Infrastructure\Doctrine;

use App\Shared\Domain\AnnouncementSettings;
use App\Shared\Domain\AnnouncementStoreInterface;
use Doctrine\ORM\EntityManagerInterface;

final class DoctrineAnnouncementStore implements AnnouncementStoreInterface
{
    public function __construct(private EntityManagerInterface $em) {}

    public function current(): ?AnnouncementSettings
    {
        $e = $this->em->find(AnnouncementEntity::class, AnnouncementEntity::ID);

        return $e === null ? null : new AnnouncementSettings($e->active, $e->title, $e->text, $e->startsOn, $e->endsOn);
    }

    public function save(AnnouncementSettings $announcement, \DateTimeImmutable $at, string $by): void
    {
        $entity = $this->em->find(AnnouncementEntity::class, AnnouncementEntity::ID);
        if ($entity === null) {
            $entity = new AnnouncementEntity(false, '', '');
            $this->em->persist($entity);
        }
        $entity->active = $announcement->active;
        $entity->title = $announcement->title;
        $entity->text = $announcement->text;
        $entity->startsOn = $announcement->from;
        $entity->endsOn = $announcement->until;
        $entity->updatedAt = $at;
        $entity->updatedBy = $by;
        $this->em->flush();
    }
}
