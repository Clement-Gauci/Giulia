<?php

namespace App\Tests\Opening\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Opening\Application\ChangeClosureToSpecialDay;
use App\Opening\Application\ChangeSpecialDayToClosure;
use App\Opening\Application\ClosureInput;
use App\Opening\Application\SaveClosure;
use App\Opening\Application\SaveSpecialDay;
use App\Opening\Application\SpecialDayInput;
use App\Opening\Domain\ClosureNotFound;
use App\Opening\Domain\ClosureOverlaps;
use App\Opening\Domain\ClosureStoreInterface;
use App\Opening\Domain\SpecialDayRejected;
use App\Opening\Domain\SpecialDayStoreInterface;
use App\Tests\Support\DatabaseTestCase;

/**
 * Changement de type atomique Fermé ↔ Horaires spéciaux, sur la vraie base
 * (actions du conteneur ; dates en 2027, donc à venir). En cas de refus,
 * l'ancien élément reste, et la base relue est intacte.
 */
final class ChangeTypeTest extends DatabaseTestCase
{
    private static function d(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date, new \DateTimeZone('Europe/Paris'));
    }

    private static function by(): EmailAddress
    {
        return EmailAddress::fromString('gerant@example.test');
    }

    private function closure(string $from, string $until, ?string $reason = null): int
    {
        return self::getContainer()->get(SaveClosure::class)(new ClosureInput(null, self::d($from), self::d($until), $reason), self::by());
    }

    private function special(string $from, string $until, ?string $reason = null): int
    {
        return self::getContainer()->get(SaveSpecialDay::class)(new SpecialDayInput(null, self::d($from), self::d($until), [['18:00', '22:00']], $reason), self::by());
    }

    /** @return list<string> « fermé 2027-12-25…2027-12-25 (Noël) », relu en base */
    private function state(): array
    {
        $this->em->clear();
        $out = [];
        foreach (self::getContainer()->get(ClosureStoreInterface::class)->all() as $c) {
            $out[] = sprintf('fermé %s…%s (%s)', $c->from->format('Y-m-d'), $c->until->format('Y-m-d'), $c->reason ?? '-');
        }
        foreach (self::getContainer()->get(SpecialDayStoreInterface::class)->all() as $s) {
            $out[] = sprintf('spécial %s…%s (%s) %s', $s->from->format('Y-m-d'), $s->until->format('Y-m-d'), $s->reason ?? '-', implode(',', array_map(static fn ($r) => $r->openLabel(), $s->ranges)));
        }

        return $out;
    }

    public function test_closed_becomes_open_in_the_evening_in_one_step_keeping_the_reason(): void
    {
        $id = $this->closure('2027-12-25', '2027-12-25', 'Noël');

        self::getContainer()->get(ChangeClosureToSpecialDay::class)($id, new SpecialDayInput(null, self::d('2027-12-25'), self::d('2027-12-25'), [['18:00', '22:00']]), self::by());

        self::assertSame(['spécial 2027-12-25…2027-12-25 (Noël) 18h'], $this->state());
    }

    public function test_a_refusal_keeps_the_closure_and_leaves_the_store_usable(): void
    {
        $id = $this->closure('2027-12-25', '2027-12-25', 'Noël');
        $this->special('2027-12-26', '2027-12-26', 'Saint-Étienne');
        $before = $this->state();

        try {
            self::getContainer()->get(ChangeClosureToSpecialDay::class)($id, new SpecialDayInput(null, self::d('2027-12-25'), self::d('2027-12-26'), [['18:00', '22:00']]), self::by());
            self::fail('Le chevauchement avec un autre jour spécial devait être refusé.');
        } catch (SpecialDayRejected $e) {
            self::assertSame('Ce jour spécial chevauche celui du 26 décembre.', $e->getMessage());
        }

        self::assertSame($before, $this->state(), 'fermeture conservée, rien créé');
    }

    public function test_an_invalid_slot_keeps_the_closure(): void
    {
        $id = $this->closure('2027-12-25', '2027-12-25');
        $before = $this->state();

        $this->expectException(SpecialDayRejected::class);
        try {
            self::getContainer()->get(ChangeClosureToSpecialDay::class)($id, new SpecialDayInput(null, self::d('2027-12-25'), self::d('2027-12-25'), [['22:00', '18:00']]), self::by());
        } finally {
            self::assertSame($before, $this->state());
        }
    }

    public function test_a_vanished_closure_is_refused(): void
    {
        $this->expectException(ClosureNotFound::class);
        self::getContainer()->get(ChangeClosureToSpecialDay::class)(999, new SpecialDayInput(null, self::d('2027-12-25'), self::d('2027-12-25'), [['18:00', '22:00']]), self::by());
    }

    public function test_special_hours_become_closed_with_a_new_reason(): void
    {
        $id = $this->special('2027-12-24', '2027-12-24', 'Réveillon');

        self::getContainer()->get(ChangeSpecialDayToClosure::class)($id, new ClosureInput(null, self::d('2027-12-24'), self::d('2027-12-25'), 'Noël en famille'), self::by());

        self::assertSame(['fermé 2027-12-24…2027-12-25 (Noël en famille)'], $this->state());
    }

    public function test_special_hours_to_closed_keeps_its_reason_when_none_is_given(): void
    {
        $id = $this->special('2027-12-24', '2027-12-24', 'Réveillon');

        self::getContainer()->get(ChangeSpecialDayToClosure::class)($id, new ClosureInput(null, self::d('2027-12-24'), self::d('2027-12-24')), self::by());

        self::assertSame(['fermé 2027-12-24…2027-12-24 (Réveillon)'], $this->state());
    }

    public function test_a_refused_closure_keeps_the_special_day(): void
    {
        $this->closure('2027-12-26', '2027-12-27');
        $id = $this->special('2027-12-24', '2027-12-24', 'Réveillon');
        $before = $this->state();

        try {
            // Accolée à la fermeture du 26 : refusée par SaveClosure (« prolongez plutôt celle-ci »).
            self::getContainer()->get(ChangeSpecialDayToClosure::class)($id, new ClosureInput(null, self::d('2027-12-24'), self::d('2027-12-25')), self::by());
            self::fail('La fermeture accolée devait être refusée.');
        } catch (ClosureOverlaps) {
        }

        self::assertSame($before, $this->state(), 'jour spécial conservé, rien créé');
    }

    public function test_the_reason_is_stored_and_limited_like_closures(): void
    {
        $this->special('2027-04-05', '2027-04-05', '  Lundi de Pâques  ');
        self::assertSame(['spécial 2027-04-05…2027-04-05 (Lundi de Pâques) 18h'], $this->state());

        $this->expectExceptionMessage('Le motif ne peut pas dépasser 120 caractères.');
        $this->special('2027-04-06', '2027-04-06', str_repeat('a', 121));
    }
}
