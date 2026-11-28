<?php
namespace App\Tests\Opening\Application;

use App\Access\Domain\EmailAddress;
use App\Opening\Application\ClosureInput;
use App\Opening\Application\SaveClosure;
use App\Opening\Domain\Closure;
use App\Opening\Domain\ClosureInThePast;
use App\Opening\Domain\ClosureNotFound;
use App\Opening\Domain\ClosureOverlaps;
use App\Opening\Domain\TooManyClosures;
use App\Tests\Opening\Support\InMemoryClosureStore;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\TestCase;

final class SaveClosureTest extends TestCase
{
    private InMemoryClosureStore $store;
    private SaveClosure $save;

    protected function setUp(): void
    {
        $this->store = new InMemoryClosureStore();
        // Mercredi 25 novembre 2026, midi.
        $this->save = new SaveClosure($this->store, new FrozenClock(new \DateTimeImmutable('2026-11-25 12:00', new \DateTimeZone('Europe/Paris'))));
    }

    private function input(string $from, string $until, ?int $id = null, ?string $reason = null): ClosureInput
    {
        return new ClosureInput($id, new \DateTimeImmutable($from), new \DateTimeImmutable($until), $reason);
    }

    private function by(): EmailAddress
    {
        return EmailAddress::fromString('Gerant@Example.test');
    }

    public function test_it_creates_a_closure_and_traces_who_and_when(): void
    {
        $id = ($this->save)($this->input('2026-12-24', '2026-12-26', reason: 'Noël'), $this->by());

        $saved = $this->store->find($id);
        self::assertSame('2026-12-24', $saved->from->format('Y-m-d'));
        self::assertSame('Noël', $saved->reason);
        self::assertSame('gerant@example.test', $this->store->traces[$id]['by']);
        self::assertSame('2026-11-25 12:00', $this->store->traces[$id]['at']->format('Y-m-d H:i'));
    }

    public function test_it_modifies_an_existing_closure(): void
    {
        $id = $this->store->add('2026-12-24', '2026-12-26');

        self::assertSame($id, ($this->save)($this->input('2026-12-24', '2026-12-31', $id), $this->by()));
        self::assertSame('2026-12-31', $this->store->find($id)->until->format('Y-m-d'));
        self::assertCount(1, $this->store->all());
    }

    public function test_an_overlapping_closure_is_refused_with_a_readable_message(): void
    {
        $this->store->add('2026-12-24', '2026-12-26');

        $this->expectException(ClosureOverlaps::class);
        $this->expectExceptionMessage('Cette fermeture chevauche celle du 24 au 26 décembre.');
        ($this->save)($this->input('2026-12-26', '2026-12-28'), $this->by());
    }

    public function test_an_adjacent_closure_is_refused(): void
    {
        $this->store->add('2026-12-24', '2026-12-26');

        $this->expectException(ClosureOverlaps::class);
        $this->expectExceptionMessage('Cette fermeture touche celle du 24 au 26 décembre : prolongez plutôt celle-ci.');
        ($this->save)($this->input('2026-12-27', '2026-12-30'), $this->by());
    }

    public function test_a_closure_does_not_conflict_with_itself_when_modified(): void
    {
        $id = $this->store->add('2026-12-24', '2026-12-26');

        ($this->save)($this->input('2026-12-23', '2026-12-26', $id), $this->by());

        self::assertSame('2026-12-23', $this->store->find($id)->from->format('Y-m-d'));
    }

    public function test_a_closure_already_over_is_refused(): void
    {
        $this->expectException(ClosureInThePast::class);
        $this->expectExceptionMessage('Cette fermeture est déjà terminée.');
        ($this->save)($this->input('2026-11-20', '2026-11-24'), $this->by());
    }

    public function test_a_closure_ending_today_is_accepted(): void
    {
        ($this->save)($this->input('2026-11-23', '2026-11-25'), $this->by());

        self::assertCount(1, $this->store->all());
    }

    public function test_an_ongoing_closure_can_be_shortened_or_extended_but_not_ended_before_today(): void
    {
        $id = $this->store->add('2026-11-20', '2026-11-30');

        ($this->save)($this->input('2026-11-20', '2026-11-27', $id), $this->by());
        self::assertSame('2026-11-27', $this->store->find($id)->until->format('Y-m-d'));

        $this->expectException(ClosureInThePast::class);
        ($this->save)($this->input('2026-11-20', '2026-11-24', $id), $this->by());
    }

    public function test_modifying_a_deleted_closure_is_refused(): void
    {
        $this->expectException(ClosureNotFound::class);
        $this->expectExceptionMessage('Cette fermeture n’existe plus.');
        ($this->save)($this->input('2026-12-24', '2026-12-26', 42), $this->by());
    }

    public function test_upcoming_closures_are_capped_but_past_ones_do_not_count(): void
    {
        $this->store->add('2026-01-01', '2026-01-02'); // passée : ne compte pas
        $day = new \DateTimeImmutable('2026-12-01');
        for ($i = 0; $i < Closure::MAX_UPCOMING; ++$i) {
            $this->store->add($day->format('Y-m-d'), $day->format('Y-m-d'));
            $day = $day->modify('+2 days');
        }

        $this->expectException(TooManyClosures::class);
        $this->expectExceptionMessage('50 fermetures à venir au maximum : supprimez-en une avant d’en ajouter une autre.');
        ($this->save)($this->input('2028-01-01', '2028-01-02'), $this->by());
    }

    public function test_an_existing_closure_stays_editable_at_the_cap(): void
    {
        $day = new \DateTimeImmutable('2026-12-01');
        $first = null;
        for ($i = 0; $i < Closure::MAX_UPCOMING; ++$i) {
            $id = $this->store->add($day->format('Y-m-d'), $day->format('Y-m-d'));
            $first ??= $id;
            $day = $day->modify('+2 days');
        }

        ($this->save)($this->input('2026-12-01', '2026-12-01', $first, 'modifiée'), $this->by());

        self::assertSame('modifiée', $this->store->find($first)->reason);
    }
}
