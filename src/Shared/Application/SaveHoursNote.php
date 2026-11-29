<?php
namespace App\Shared\Application;

use App\Access\Domain\EmailAddress;
use App\Shared\Domain\Clock;
use App\Shared\Domain\HoursNote;
use App\Shared\Domain\HoursNoteRejected;
use App\Shared\Domain\HoursNoteStoreInterface;

/** Enregistre la phrase sous les horaires et son affichage. */
final readonly class SaveHoursNote
{
    public function __construct(
        private HoursNoteStoreInterface $notes,
        private Clock $clock,
    ) {}

    /** @throws HoursNoteRejected */
    public function __invoke(string $text, bool $active, EmailAddress $by): void
    {
        $this->notes->save(new HoursNote($text, $active), $this->clock->now(), $by->value);
    }
}
