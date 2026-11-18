<?php
namespace App\Tests\Access\Domain;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginCode;
use PHPUnit\Framework\TestCase;

final class LoginCodeTest extends TestCase
{
    private \DateTimeImmutable $now;
    private EmailAddress $email;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-11-18 18:42:00', new \DateTimeZone('Europe/Paris'));
        $this->email = EmailAddress::fromString('marco@exemple.fr');
    }

    public function test_it_matches_only_its_own_code(): void
    {
        $code = LoginCode::issue($this->email, '204815', $this->now);

        self::assertTrue($code->matches('204815'));
        self::assertFalse($code->matches('204851'));
        self::assertFalse($code->matches(''));
    }

    public function test_it_lasts_ten_minutes(): void
    {
        $code = LoginCode::issue($this->email, '204815', $this->now);

        self::assertTrue($code->isUsable($this->now->modify('+9 minutes 59 seconds')));
        self::assertFalse($code->isUsable($this->now->modify('+10 minutes')));
    }

    public function test_it_is_spent_after_five_wrong_attempts(): void
    {
        $code = LoginCode::issue($this->email, '204815', $this->now);

        for ($i = 0; $i < 4; ++$i) {
            $code = $code->withFailedAttempt();
        }
        self::assertSame(1, $code->attemptsLeft);
        self::assertTrue($code->isUsable($this->now));

        self::assertFalse($code->withFailedAttempt()->isUsable($this->now));
    }

    public function test_a_decoy_never_matches(): void
    {
        $decoy = LoginCode::decoy($this->email, $this->now);

        self::assertFalse($decoy->matches('000000'));
        self::assertFalse($decoy->matches(''));
        self::assertTrue($decoy->isUsable($this->now));
    }

    public function test_a_code_has_exactly_six_digits(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        LoginCode::issue($this->email, '12345', $this->now);
    }
}
