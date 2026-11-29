<?php
namespace App\Tests\Shared\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Shared\Application\SaveHoursNote;
use App\Shared\Domain\HoursNoteRejected;
use App\Shared\Infrastructure\Doctrine\DoctrineHoursNoteStore;
use App\Shared\Infrastructure\Doctrine\SiteSettingsEntity;
use App\Tests\Support\ContentFixtures;
use App\Tests\Support\DatabaseTestCase;
use App\Tests\Support\FrozenClock;

final class DoctrineHoursNoteStoreTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ContentFixtures::seed(self::getContainer());
    }

    private function save(): SaveHoursNote
    {
        return new SaveHoursNote(new DoctrineHoursNoteStore($this->em), new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris'))));
    }

    public function test_the_container_wires_the_dashboard_action(): void
    {
        self::assertInstanceOf(SaveHoursNote::class, self::getContainer()->get(SaveHoursNote::class));
    }

    public function test_the_imported_note_is_readable_and_saving_traces_it(): void
    {
        $note = (new DoctrineHoursNoteStore($this->em))->load();
        self::assertTrue($note->active);
        self::assertStringContainsString('**grandes pizzas à la demande**', $note->text);

        ($this->save())('  Pâte maturée **72 h** 🍕 ', true, EmailAddress::fromString('gerant@example.test'));
        $this->em->clear();
        $row = $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID);
        self::assertSame('Pâte maturée **72 h** 🍕', $row->hoursNote);
        self::assertSame('gerant@example.test', $row->updatedBy);
    }

    public function test_a_hidden_note_may_be_empty_but_a_shown_one_may_not(): void
    {
        ($this->save())('', false, EmailAddress::fromString('gerant@example.test'));
        self::assertFalse((new DoctrineHoursNoteStore($this->em))->load()->active);

        $this->expectException(HoursNoteRejected::class);
        $this->expectExceptionMessage('Une phrase affichée ne peut pas être vide : écrivez-la, ou masquez-la.');
        ($this->save())('  ', true, EmailAddress::fromString('gerant@example.test'));
    }

    public function test_the_note_is_capped_at_300_characters(): void
    {
        $this->expectException(HoursNoteRejected::class);
        $this->expectExceptionMessage('La phrase ne peut pas dépasser 300 caractères.');
        ($this->save())(str_repeat('é', 301), true, EmailAddress::fromString('gerant@example.test'));
    }
}
