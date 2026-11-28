<?php
namespace App\Tests\Access\Application;

use App\Access\Application\RequestLoginCode;
use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginBlocked;
use App\Access\Domain\LoginThrottle;
use App\Access\Domain\TooManyCodeRequests;
use App\Tests\Access\Support\InMemoryAllowedEmailRepository;
use App\Tests\Access\Support\InMemoryLoginCodeStore;
use App\Tests\Access\Support\RecordingLoginCodeMailer;
use App\Tests\Access\Support\SequenceCodeGenerator;
use App\Tests\Access\Support\Throttles;
use App\Tests\Support\FrozenClock;
use PHPUnit\Framework\TestCase;

final class RequestLoginCodeTest extends TestCase
{
    private InMemoryLoginCodeStore $codes;
    private RecordingLoginCodeMailer $mailer;
    private LoginThrottle $throttle;
    private RequestLoginCode $request;

    protected function setUp(): void
    {
        $this->codes = new InMemoryLoginCodeStore();
        $this->mailer = new RecordingLoginCodeMailer();
        $this->throttle = Throttles::real();
        $this->request = new RequestLoginCode(
            new InMemoryAllowedEmailRepository('hello@giulia-pizza-gorges.fr'),
            $this->codes,
            new SequenceCodeGenerator('204815', '318264', '402513', '555555'),
            $this->mailer,
            $this->throttle,
            new FrozenClock(new \DateTimeImmutable('2026-11-18 18:42:00')),
        );
    }

    private static function email(string $email): EmailAddress
    {
        return EmailAddress::fromString($email);
    }

    public function test_an_allowed_address_receives_a_code(): void
    {
        ($this->request)(self::email('Hello@giulia-pizza-gorges.fr'), '1.2.3.4');

        self::assertSame([['to' => 'hello@giulia-pizza-gorges.fr', 'code' => '204815']], $this->mailer->sent);
        self::assertTrue($this->codes->find(self::email('hello@giulia-pizza-gorges.fr'))?->matches('204815'));
    }

    public function test_an_unknown_address_gets_no_mail_and_nothing_is_stored(): void
    {
        ($this->request)(self::email('inconnu@exemple.fr'), '1.2.3.4');

        self::assertSame([], $this->mailer->sent);
        self::assertNull($this->codes->find(self::email('inconnu@exemple.fr')), 'Aucune écriture ne dépend d\'une adresse inconnue.');
    }

    public function test_beyond_the_site_wide_ceiling_requests_are_refused_from_any_ip(): void
    {
        foreach (range(1, 60) as $i) {
            ($this->request)(self::email("inconnu$i@exemple.fr"), "10.0.0.$i");
        }

        $this->expectException(TooManyCodeRequests::class);
        ($this->request)(self::email('hello@giulia-pizza-gorges.fr'), '10.0.1.1');
    }

    public function test_a_new_code_replaces_the_previous_one(): void
    {
        ($this->request)(self::email('hello@giulia-pizza-gorges.fr'), '1.2.3.4');
        ($this->request)(self::email('hello@giulia-pizza-gorges.fr'), '5.6.7.8');

        $code = $this->codes->find(self::email('hello@giulia-pizza-gorges.fr'));
        self::assertFalse($code?->matches('204815'));
        self::assertTrue($code?->matches('318264'));
    }

    public function test_an_ip_may_ask_five_codes_per_window(): void
    {
        foreach (['a', 'b', 'c', 'd', 'e'] as $who) {
            ($this->request)(self::email($who.'@exemple.fr'), '1.2.3.4');
        }

        try {
            ($this->request)(self::email('f@exemple.fr'), '1.2.3.4');
            self::fail('La 6e demande aurait dû être refusée.');
        } catch (TooManyCodeRequests $e) {
            self::assertGreaterThan(new \DateTimeImmutable(), $e->retryAt);
        }

        // Une autre IP n'est pas concernée.
        ($this->request)(self::email('f@exemple.fr'), '9.9.9.9');
        self::addToAssertionCount(1);
    }

    public function test_an_address_receives_at_most_three_mails_whatever_the_ip(): void
    {
        foreach (['1.1.1.1', '2.2.2.2', '3.3.3.3', '4.4.4.4'] as $ip) {
            ($this->request)(self::email('hello@giulia-pizza-gorges.fr'), $ip);
        }

        self::assertCount(3, $this->mailer->sent);
        // Le 4e envoi refusé ne remplace pas le dernier code reçu.
        self::assertTrue($this->codes->find(self::email('hello@giulia-pizza-gorges.fr'))?->matches('402513'));
    }

    public function test_a_blocked_address_and_ip_receive_nothing(): void
    {
        $email = self::email('hello@giulia-pizza-gorges.fr');
        for ($i = 0; $i < 5; ++$i) {
            $this->throttle->recordFailure($email, '1.2.3.4');
        }

        try {
            ($this->request)($email, '1.2.3.4');
            self::fail('La demande aurait dû être refusée pendant le blocage.');
        } catch (LoginBlocked) {
            self::assertSame([], $this->mailer->sent);
        }
    }
}
