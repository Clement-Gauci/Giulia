<?php
namespace App\Tests\Opening\Domain;

use App\Opening\Domain\Closure;
use App\Opening\Domain\InvalidClosurePeriod;
use App\Opening\Domain\InvalidClosureReason;
use PHPUnit\Framework\TestCase;

final class ClosureTest extends TestCase
{
    private function closure(string $from, string $until, ?string $reason = null): Closure
    {
        return new Closure(null, new \DateTimeImmutable($from), new \DateTimeImmutable($until), $reason);
    }

    public function test_a_single_day_is_a_valid_closure(): void
    {
        self::assertSame('du 24 décembre', $this->closure('2026-12-24', '2026-12-24')->periodLabel());
    }

    public function test_the_end_cannot_precede_the_start(): void
    {
        $this->expectException(InvalidClosurePeriod::class);
        $this->expectExceptionMessage('La date de fin doit être le même jour que la date de début, ou après.');
        $this->closure('2026-12-26', '2026-12-24');
    }

    public function test_times_are_ignored(): void
    {
        $c = new Closure(null, new \DateTimeImmutable('2026-12-24 18:30'), new \DateTimeImmutable('2026-12-26 08:00'));
        self::assertSame('2026-12-24 00:00', $c->from->format('Y-m-d H:i'));
        self::assertSame('2026-12-26 00:00', $c->until->format('Y-m-d H:i'));
    }

    public function test_the_reason_is_optional_trimmed_and_capped(): void
    {
        self::assertNull($this->closure('2026-12-24', '2026-12-26', '   ')->reason);
        self::assertSame('Noël', $this->closure('2026-12-24', '2026-12-26', ' Noël ')->reason);
        self::assertSame(str_repeat('é', 120), $this->closure('2026-12-24', '2026-12-26', str_repeat('é', 120))->reason);

        $this->expectException(InvalidClosureReason::class);
        $this->expectExceptionMessage('Le motif ne peut pas dépasser 120 caractères.');
        $this->closure('2026-12-24', '2026-12-26', str_repeat('é', 121));
    }

    public function test_overlap_and_adjacency(): void
    {
        $noel = $this->closure('2026-12-24', '2026-12-26');

        self::assertTrue($noel->overlaps($this->closure('2026-12-26', '2026-12-28')));
        self::assertFalse($noel->overlaps($this->closure('2026-12-27', '2026-12-28')));
        self::assertTrue($noel->touches($this->closure('2026-12-27', '2026-12-28')));
        self::assertTrue($noel->touches($this->closure('2026-12-20', '2026-12-23')));
        self::assertFalse($noel->touches($this->closure('2026-12-28', '2026-12-30')));
    }

    public function test_period_labels(): void
    {
        self::assertSame('du 24 au 26 décembre', $this->closure('2026-12-24', '2026-12-26')->periodLabel());
        self::assertSame('du 28 novembre au 3 décembre', $this->closure('2026-11-28', '2026-12-03')->periodLabel());
        self::assertSame('du 28 décembre 2026 au 3 janvier 2027', $this->closure('2026-12-28', '2027-01-03')->periodLabel());
    }
}
