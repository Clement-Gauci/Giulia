<?php
namespace App\Tests\Access\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginCodeMailerException;
use App\Access\Infrastructure\SymfonyLoginCodeMailer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

final class SymfonyLoginCodeMailerTest extends KernelTestCase
{
    public function test_the_mail_carries_the_code_and_the_request_time_in_paris(): void
    {
        self::bootKernel();
        /** @var SymfonyLoginCodeMailer $mailer */
        $mailer = self::getContainer()->get(SymfonyLoginCodeMailer::class);

        // 17:42 UTC = 18:42 à Paris en novembre.
        $mailer->send(
            EmailAddress::fromString('hello@giulia-pizza-gorges.fr'),
            '204815',
            new \DateTimeImmutable('2026-11-18 17:42:00', new \DateTimeZone('UTC')),
        );

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailHeaderSame($email, 'Subject', 'Votre code de connexion : 204815');
        self::assertEmailAddressContains($email, 'To', 'hello@giulia-pizza-gorges.fr');
        self::assertEmailTextBodyContains($email, '204815');
        self::assertEmailTextBodyContains($email, 'Demande reçue le mercredi 18 novembre 2026 à 18:42.');
        self::assertEmailTextBodyContains($email, '1 rue de la Cité des Sports, Route de Saint-Fiacre, 44190 Gorges');
        self::assertEmailTextBodyNotContains($email, 'http', 'Aucun lien dans le mail : rien à imiter pour un hameçonneur.');
    }

    public function test_a_transport_failure_becomes_a_domain_exception(): void
    {
        $failing = new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void { throw new TransportException('SMTP down'); }
        };

        $this->expectException(LoginCodeMailerException::class);
        (new SymfonyLoginCodeMailer($failing, 'no-reply@giulia.fr'))
            ->send(EmailAddress::fromString('hello@giulia-pizza-gorges.fr'), '204815', new \DateTimeImmutable());
    }
}
