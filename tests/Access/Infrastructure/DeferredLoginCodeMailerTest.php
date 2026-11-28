<?php
namespace App\Tests\Access\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Access\Infrastructure\DeferredLoginCodeMailer;
use App\Access\Infrastructure\SymfonyLoginCodeMailer;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

final class DeferredLoginCodeMailerTest extends TestCase
{
    public function test_nothing_leaves_before_the_end_of_the_request(): void
    {
        $transport = new class implements MailerInterface {
            public int $sent = 0;
            public function send(RawMessage $message, ?Envelope $envelope = null): void { ++$this->sent; }
        };
        $deferred = new DeferredLoginCodeMailer(new SymfonyLoginCodeMailer($transport, 'no-reply@giulia.fr', \dirname(__DIR__, 3).'/templates/access/emails/images'), new NullLogger());

        $deferred->send(EmailAddress::fromString('hello@giulia-pizza-gorges.fr'), '204815', new \DateTimeImmutable());
        self::assertSame(0, $transport->sent);

        $deferred->flush();
        self::assertSame(1, $transport->sent);

        $deferred->flush();
        self::assertSame(1, $transport->sent, 'Chaque code ne part qu\'une fois.');
    }

    public function test_a_failure_is_logged_since_the_page_is_already_gone(): void
    {
        $transport = new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void { throw new TransportException('SMTP down'); }
        };
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $errors = [];
            public function log($level, \Stringable|string $message, array $context = []): void { $this->errors[] = (string) $message; }
        };
        $deferred = new DeferredLoginCodeMailer(new SymfonyLoginCodeMailer($transport, 'no-reply@giulia.fr', \dirname(__DIR__, 3).'/templates/access/emails/images'), $logger);

        $deferred->send(EmailAddress::fromString('hello@giulia-pizza-gorges.fr'), '204815', new \DateTimeImmutable());
        $deferred->flush();

        self::assertSame(['Échec de l\'envoi du code de connexion.'], $logger->errors);
    }
}
