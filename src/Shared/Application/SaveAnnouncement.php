<?php
namespace App\Shared\Application;

use App\Access\Domain\EmailAddress;
use App\Shared\Domain\AnnouncementRejected;
use App\Shared\Domain\AnnouncementSettings;
use App\Shared\Domain\AnnouncementStoreInterface;
use App\Shared\Domain\Clock;

/** Enregistre l'annonce de l'accueil (une seule). */
final readonly class SaveAnnouncement
{
    public function __construct(
        private AnnouncementStoreInterface $announcements,
        private Clock $clock,
    ) {}

    /** @throws AnnouncementRejected */
    public function __invoke(AnnouncementInput $input, EmailAddress $by): void
    {
        $this->announcements->save(
            new AnnouncementSettings($input->active, $input->title, $input->text, $input->from, $input->until),
            $this->clock->now(),
            $by->value,
        );
    }
}
