<?php
namespace App\Tests\Shared\Application;

use App\Access\Domain\EmailAddress;
use App\Shared\Application\AnnouncementInput;
use App\Shared\Application\SaveAnnouncement;
use App\Shared\Domain\AnnouncementRejected;
use App\Tests\Shared\Support\InMemoryAnnouncementStore;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\TestCase;

final class SaveAnnouncementTest extends TestCase
{
    private InMemoryAnnouncementStore $store;
    private SaveAnnouncement $save;

    protected function setUp(): void
    {
        $this->store = new InMemoryAnnouncementStore();
        $this->save = new SaveAnnouncement($this->store, new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris'))));
    }

    private function by(): EmailAddress
    {
        return EmailAddress::fromString('gerant@example.test');
    }

    public function test_it_saves_a_scheduled_announcement_with_emoji_and_traces_it(): void
    {
        ($this->save)(new AnnouncementInput(true, ' Fermeture estivale ☀️ ', 'Fermés du 27 juillet au 13 août 🍕', new \DateTimeImmutable('2027-07-20 09:00'), new \DateTimeImmutable('2027-08-13')), $this->by());

        $a = $this->store->saved;
        self::assertTrue($a->active);
        self::assertSame('Fermeture estivale ☀️', $a->title);
        self::assertSame('2027-07-20 00:00', $a->from->format('Y-m-d H:i'));
        self::assertSame('2027-08-13', $a->until->format('Y-m-d'));
        self::assertSame('gerant@example.test', $this->store->by);
        self::assertSame('2026-11-25 12:00', $this->store->at->format('Y-m-d H:i'));
    }

    public function test_lengths_are_counted_in_characters(): void
    {
        ($this->save)(new AnnouncementInput(true, str_repeat('🍕', 60), str_repeat('é', 300)), $this->by());

        self::assertSame(60, mb_strlen($this->store->saved->title));
    }

    public function test_a_title_over_60_characters_is_refused(): void
    {
        $this->expectException(AnnouncementRejected::class);
        $this->expectExceptionMessage('Le titre ne peut pas dépasser 60 caractères.');
        ($this->save)(new AnnouncementInput(true, str_repeat('a', 61), 'Texte'), $this->by());
    }

    public function test_a_text_over_300_characters_is_refused(): void
    {
        $this->expectException(AnnouncementRejected::class);
        $this->expectExceptionMessage('Le texte ne peut pas dépasser 300 caractères.');
        ($this->save)(new AnnouncementInput(false, 'Titre', str_repeat('a', 301)), $this->by());
    }

    public function test_an_active_announcement_needs_a_title_and_a_text(): void
    {
        $this->expectException(AnnouncementRejected::class);
        $this->expectExceptionMessage('Une annonce active a besoin d’un titre et d’un texte.');
        ($this->save)(new AnnouncementInput(true, 'Titre', '  '), $this->by());
    }

    public function test_an_inactive_draft_may_be_incomplete(): void
    {
        ($this->save)(new AnnouncementInput(false, '', ''), $this->by());

        self::assertFalse($this->store->saved->active);
    }

    public function test_the_end_cannot_precede_the_start(): void
    {
        $this->expectException(AnnouncementRejected::class);
        $this->expectExceptionMessage('La date de fin doit être le même jour que la date de début, ou après.');
        ($this->save)(new AnnouncementInput(true, 'Titre', 'Texte', new \DateTimeImmutable('2026-12-24'), new \DateTimeImmutable('2026-12-23')), $this->by());
    }

    public function test_a_one_day_or_open_ended_schedule_is_accepted(): void
    {
        ($this->save)(new AnnouncementInput(true, 'Titre', 'Texte', new \DateTimeImmutable('2026-12-24'), new \DateTimeImmutable('2026-12-24')), $this->by());
        ($this->save)(new AnnouncementInput(true, 'Titre', 'Texte', null, new \DateTimeImmutable('2026-12-24')), $this->by());

        self::assertNull($this->store->saved->from);
    }
}
