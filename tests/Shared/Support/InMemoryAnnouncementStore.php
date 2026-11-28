<?php
namespace App\Tests\Shared\Support;

use App\Shared\Domain\AnnouncementSettings;
use App\Shared\Domain\AnnouncementStoreInterface;

final class InMemoryAnnouncementStore implements AnnouncementStoreInterface
{
    public ?AnnouncementSettings $saved = null;
    public ?\DateTimeImmutable $at = null;
    public ?string $by = null;

    public function current(): ?AnnouncementSettings
    {
        return $this->saved;
    }

    public function save(AnnouncementSettings $announcement, \DateTimeImmutable $at, string $by): void
    {
        $this->saved = $announcement;
        $this->at = $at;
        $this->by = $by;
    }
}
