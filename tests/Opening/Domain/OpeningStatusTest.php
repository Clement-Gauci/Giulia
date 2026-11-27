<?php
namespace App\Tests\Opening\Domain;

use App\Opening\Domain\ClosureCalendar;
use App\Opening\Domain\ClosurePeriod;
use App\Opening\Domain\OpeningStatus;
use App\Opening\Domain\TimeRange;
use App\Opening\Domain\WeeklySchedule;
use App\Shared\Domain\Weekday;
use PHPUnit\Framework\TestCase;

final class OpeningStatusTest extends TestCase
{
    private function schedule(): WeeklySchedule
    {
        $week = [600, 870, 1020, 1290];
        return new WeeklySchedule([
            Weekday::Tuesday->value   => [TimeRange::fromMinutes(600, 870), TimeRange::fromMinutes(1020, 1290)],
            Weekday::Wednesday->value => [TimeRange::fromMinutes(600, 870), TimeRange::fromMinutes(1020, 1290)],
            Weekday::Thursday->value  => [TimeRange::fromMinutes(600, 870), TimeRange::fromMinutes(1020, 1290)],
            Weekday::Friday->value    => [TimeRange::fromMinutes(600, 870), TimeRange::fromMinutes(1020, 1320)],
            Weekday::Saturday->value  => [TimeRange::fromMinutes(600, 870), TimeRange::fromMinutes(1020, 1320)],
            Weekday::Sunday->value    => [TimeRange::fromMinutes(1080, 1290)],
        ]);
    }

    private function at(string $datetime): \DateTimeImmutable
    {
        return new \DateTimeImmutable($datetime, new \DateTimeZone('Europe/Paris'));
    }

    public function test_open_now_shows_closing_time(): void
    {
        // Mardi 2026-07-21 12h00 → dans 600-870
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-07-21 12:00'));
        self::assertTrue($status->isOpen());
        self::assertSame('Ouvert', $status->label());
        self::assertSame('Ouvert jusqu’à 14h30', $status->detail());
    }

    public function test_before_a_later_slot_today(): void
    {
        // Mardi 15h30 → fermé entre les deux créneaux, ouvre à 17h
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-07-21 15:30'));
        self::assertFalse($status->isOpen());
        self::assertSame('Fermé', $status->label());
        self::assertSame('Ouvre aujourd’hui à 17h', $status->detail());
    }

    public function test_after_last_slot_opens_tomorrow(): void
    {
        // Mardi 22h00 → ouvre demain (mercredi) à 10h
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-07-21 22:00'));
        self::assertFalse($status->isOpen());
        self::assertSame("Ouvre demain à 10h", $status->detail());
    }

    public function test_monday_closed_opens_tuesday(): void
    {
        // Lundi 2026-07-20 12h00 → fermé, ouvre demain (mardi) à 10h
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-07-20 12:00'));
        self::assertFalse($status->isOpen());
        self::assertSame("Ouvre demain à 10h", $status->detail());
    }

    public function test_sunday_evening_after_close_opens_named_day(): void
    {
        // Dimanche 2026-07-26 22h00 → après 21h30, lundi fermé, ouvre mardi
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-07-26 22:00'));
        self::assertFalse($status->isOpen());
        self::assertSame("Ouvre mardi à 10h", $status->detail());
    }

    public function test_boundary_close_minute_is_closed(): void
    {
        // Mardi 14h30 pile → fermé (borne haute exclue)
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-07-21 14:30'));
        self::assertFalse($status->isOpen());
        self::assertSame('Ouvre aujourd’hui à 17h', $status->detail());
    }

    private function summerBreak(): ClosureCalendar
    {
        return new ClosureCalendar([
            new ClosurePeriod($this->at('2026-07-27 00:00'), $this->at('2026-08-13 00:00')),
        ]);
    }

    public function test_during_a_closure_shows_holiday_and_reopening_date(): void
    {
        // Mercredi 2026-08-05 12h00 : ouvert d’habitude, mais en pleine fermeture estivale
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-08-05 12:00'), $this->summerBreak());
        self::assertFalse($status->isOpen());
        self::assertSame('En congés', $status->label());
        self::assertSame('Réouverture le vendredi 14 août à 10h', $status->detail());
    }

    private function closedFrom(string $from, string $until): ClosureCalendar
    {
        return new ClosureCalendar([new ClosurePeriod($this->at($from), $this->at($until))]);
    }

    public function test_closure_ending_on_saturday_reopens_on_sunday_evening(): void
    {
        // Fermeture jusqu’au samedi 2026-12-26 : le dimanche ouvre à 18h
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-12-24 19:00'), $this->closedFrom('2026-12-20', '2026-12-26'));
        self::assertSame('Réouverture le dimanche 27 décembre à 18h', $status->detail());
    }

    public function test_closure_ending_on_sunday_skips_the_closed_monday(): void
    {
        // Fermeture jusqu’au dimanche 2026-12-27 : lundi fermé, réouverture mardi
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-12-24 19:00'), $this->closedFrom('2026-12-20', '2026-12-27'));
        self::assertSame('Réouverture le mardi 29 décembre à 10h', $status->detail());
    }

    public function test_closure_ending_today_reopens_on_the_next_open_day(): void
    {
        // Dernier jour de fermeture : on est encore en congés, réouverture le lendemain ouvert
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-08-13 12:00'), $this->summerBreak());
        self::assertSame('En congés', $status->label());
        self::assertSame('Réouverture le vendredi 14 août à 10h', $status->detail());
    }

    public function test_back_to_back_closures_are_both_skipped(): void
    {
        $closures = new ClosureCalendar([
            new ClosurePeriod($this->at('2026-12-20'), $this->at('2026-12-27')),
            new ClosurePeriod($this->at('2026-12-29'), $this->at('2027-01-03')),
        ]);
        // Le lundi 28 est fermé d’habitude, la seconde fermeture couvre jusqu’au dimanche 3
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-12-24 19:00'), $closures);
        self::assertSame('Réouverture le mardi 5 janvier à 10h', $status->detail());
    }

    public function test_closure_without_any_opening_slot_gives_no_reopening_date(): void
    {
        $status = OpeningStatus::compute(new WeeklySchedule([]), $this->at('2026-08-05 12:00'), $this->summerBreak());
        self::assertSame('En congés', $status->label());
        self::assertSame('', $status->detail());
    }

    public function test_no_opening_slot_at_all_gives_no_detail(): void
    {
        $status = OpeningStatus::compute(new WeeklySchedule([]), $this->at('2026-07-21 12:00'));
        self::assertSame('Fermé', $status->label());
        self::assertSame('', $status->detail());
    }

    public function test_tomorrow_is_not_announced_when_a_closure_starts_tomorrow(): void
    {
        // Samedi 2026-12-19 23h00, fermeture dès le dimanche 20 jusqu’au mardi 22 : ouvre mercredi
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-12-19 23:00'), $this->closedFrom('2026-12-20', '2026-12-22'));
        self::assertSame('Fermé', $status->label());
        self::assertSame('Ouvre mercredi à 10h', $status->detail());
    }

    public function test_next_opening_beyond_a_week_is_given_as_a_date(): void
    {
        // Samedi 2026-12-19 23h00, fermeture du dimanche 20 au dimanche 27 : ouvre le mardi 29
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-12-19 23:00'), $this->closedFrom('2026-12-20', '2026-12-27'));
        self::assertSame('Ouvre le mardi 29 décembre à 10h', $status->detail());
    }

    public function test_after_a_closure_falls_back_to_weekly_schedule(): void
    {
        // Vendredi 2026-08-14 12h00 : jour de réouverture, horaires habituels
        $status = OpeningStatus::compute($this->schedule(), $this->at('2026-08-14 12:00'), $this->summerBreak());
        self::assertTrue($status->isOpen());
        self::assertSame('Ouvert', $status->label());
    }
}
