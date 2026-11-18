<?php
namespace App\Tests\Access\Application;

use App\Access\Application\VerifyLoginCode;
use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginCode;
use App\Access\Domain\LoginThrottle;
use App\Access\Domain\VerificationOutcome;
use App\Tests\Access\Support\InMemoryLoginCodeStore;
use App\Tests\Access\Support\Throttles;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\TestCase;

final class VerifyLoginCodeTest extends TestCase
{
    private const string IP = '1.2.3.4';

    private \DateTimeImmutable $requestedAt;
    private EmailAddress $email;
    private InMemoryLoginCodeStore $codes;
    private LoginThrottle $throttle;

    protected function setUp(): void
    {
        $this->requestedAt = new \DateTimeImmutable('2026-11-18 18:42:00');
        $this->email = EmailAddress::fromString('hello@giulia-pizza-gorges.fr');
        $this->codes = new InMemoryLoginCodeStore();
        $this->codes->save(LoginCode::issue($this->email, '204815', $this->requestedAt));
        $this->throttle = Throttles::real();
    }

    private function verify(string $candidate, string $at = '+1 minute', string $ip = self::IP): VerificationOutcome
    {
        $verify = new VerifyLoginCode($this->codes, $this->throttle, new FrozenClock($this->requestedAt->modify($at)));

        return $verify($this->email, $candidate, $ip)->outcome;
    }

    public function test_the_right_code_is_accepted_once(): void
    {
        self::assertSame(VerificationOutcome::Accepted, $this->verify('204815'));
        self::assertSame(VerificationOutcome::Expired, $this->verify('204815'), 'Usage unique.');
    }

    public function test_a_code_is_refused_after_ten_minutes(): void
    {
        self::assertSame(VerificationOutcome::Expired, $this->verify('204815', '+10 minutes'));
    }

    public function test_a_wrong_code_tells_how_many_attempts_are_left(): void
    {
        $verify = new VerifyLoginCode($this->codes, $this->throttle, new FrozenClock($this->requestedAt));

        self::assertSame(4, $verify($this->email, '000000', self::IP)->attemptsLeft);
        self::assertSame(3, $verify($this->email, '000000', self::IP)->attemptsLeft);
    }

    public function test_the_fifth_failure_blocks_for_fifteen_minutes(): void
    {
        for ($i = 0; $i < 4; ++$i) {
            self::assertSame(VerificationOutcome::Wrong, $this->verify('000000'));
        }

        $verify = new VerifyLoginCode($this->codes, $this->throttle, new FrozenClock($this->requestedAt));
        $verification = $verify($this->email, '000000', self::IP);

        self::assertSame(VerificationOutcome::Blocked, $verification->outcome);
        $wait = $verification->retryAt->getTimestamp() - time();
        self::assertEqualsWithDelta(15 * 60, $wait, 2, 'Le blocage dure 15 minutes à partir du 5e échec.');

        // Même le bon code est refusé pendant le blocage.
        self::assertSame(VerificationOutcome::Blocked, $this->verify('204815'));
    }

    public function test_failures_survive_a_new_code(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->verify('000000');
        }
        $this->codes->save(LoginCode::issue($this->email, '318264', $this->requestedAt));

        self::assertSame(VerificationOutcome::Wrong, $this->verify('000000'));
        self::assertSame(VerificationOutcome::Blocked, $this->verify('000000'), 'Le limiteur fait foi, pas le compteur du code.');
    }

    public function test_the_block_is_per_address_and_ip(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->verify('000000');
        }

        // Depuis une autre IP, l'adresse n'est pas bloquée : nul ne peut
        // condamner à distance l'accès de hello@.
        $this->codes->save(LoginCode::issue($this->email, '318264', $this->requestedAt));
        self::assertSame(VerificationOutcome::Accepted, $this->verify('318264', ip: '5.6.7.8'));
    }

    public function test_success_clears_previous_failures(): void
    {
        for ($i = 0; $i < 4; ++$i) {
            $this->verify('000000');
        }
        self::assertSame(VerificationOutcome::Accepted, $this->verify('204815'));
        self::assertNull($this->throttle->blockedUntil($this->email, self::IP));

        $this->codes->save(LoginCode::issue($this->email, '318264', $this->requestedAt));
        self::assertSame(VerificationOutcome::Wrong, $this->verify('000000'));
    }

    public function test_without_any_code_the_visitor_must_ask_again(): void
    {
        $this->codes->remove($this->email);

        self::assertSame(VerificationOutcome::Expired, $this->verify('204815'));
    }
}
