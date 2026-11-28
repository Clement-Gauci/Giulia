<?php
namespace App\Tests\Access\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginCodeMailerException;
use App\Access\Infrastructure\SymfonyLoginCodeMailer;
use App\Tests\Support\ContentFixtures;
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
        ContentFixtures::seed(self::getContainer());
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
        self::assertEmailTextBodyContains($email, 'Demande reçue le mercredi 18 novembre 2026 à 18:42 (heure de Paris).');
        self::assertEmailTextBodyContains($email, '1 rue de la Cité des Sports, Route de Saint-Fiacre, 44190 Gorges');
        self::assertEmailTextBodyNotContains($email, 'http', 'Aucun lien dans le mail : rien à imiter pour un hameçonneur.');

        // Partie HTML : mêmes informations, toujours sans lien.
        self::assertEmailHtmlBodyContains($email, '>204815</span>');
        self::assertEmailHtmlBodyContains($email, 'Demande reçue le mercredi 18 novembre 2026 à 18:42 (heure de Paris).');
        self::assertEmailHtmlBodyContains($email, '1 rue de la Cité des Sports, Route de Saint-Fiacre, 44190 Gorges');
        self::assertEmailHtmlBodyNotContains($email, '<a ');
        self::assertEmailHtmlBodyNotContains($email, 'href=');

        // Mots-signes embarqués, référencés par CID.
        self::assertEmailAttachmentCount($email, 2);
        // Le gabarit vise `cid:<nom>` ; Symfony le réécrit à la génération du
        // message avec le Content-ID réel de la pièce embarquée.
        $raw = $email->toString();
        $parts = [];
        foreach ($email->getAttachments() as $part) {
            self::assertSame('inline', $part->getPreparedHeaders()->getHeaderBody('Content-Disposition'));
            self::assertSame('image/png', $part->getContentType());
            self::assertStringContainsString('cid:'.$part->getName().'"', (string) $email->getHtmlBody());
            self::assertStringContainsString('Content-ID: <'.$part->getContentId().'>', $raw);
            $parts[] = $part->getName();
        }
        sort($parts);
        self::assertSame(['giulia-wordmark', 'giulia-wordmark-light'], $parts);
        self::assertSame('Giulia', $email->getFrom()[0]->getName());
    }

    public function test_a_transport_failure_becomes_a_domain_exception(): void
    {
        $failing = new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void { throw new TransportException('SMTP down'); }
        };

        $this->expectException(LoginCodeMailerException::class);
        (new SymfonyLoginCodeMailer($failing, 'no-reply@giulia.fr', \dirname(__DIR__, 3).'/templates/access/emails/images'))
            ->send(EmailAddress::fromString('hello@giulia-pizza-gorges.fr'), '204815', new \DateTimeImmutable());
    }
}
