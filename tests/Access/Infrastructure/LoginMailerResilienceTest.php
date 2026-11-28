<?php

namespace App\Tests\Access\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Access\Infrastructure\DeferredLoginCodeMailer;
use App\Access\Infrastructure\SymfonyLoginCodeMailer;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * Le code doit partir même si une image du mail manque (cas du premier
 * déploiement : assets/ n'était pas livré), et tout échec est journalisé.
 */
final class LoginMailerResilienceTest extends TestCase
{
    private function logger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            public array $errors = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                if ($level === 'error') {
                    $this->errors[] = (string) $message;
                }
            }
        };
    }

    public function test_a_missing_image_never_prevents_the_code_from_being_sent(): void
    {
        $spy = new class implements MailerInterface {
            public ?RawMessage $sent = null;

            public function send(RawMessage $message, ?Envelope $envelope = null): void { $this->sent = $message; }
        };
        $logger = $this->logger();

        (new SymfonyLoginCodeMailer($spy, 'hello@giulia-pizza-gorges.fr', '/dossier/inexistant', $logger))
            ->send(EmailAddress::fromString('hello@giulia-pizza-gorges.fr'), '204815', new \DateTimeImmutable());

        self::assertNotNull($spy->sent, 'Le mail part.');
        self::assertCount(2, $logger->errors, 'Chaque image absente est journalisée en erreur.');
    }

    public function test_any_failure_on_terminate_is_logged_as_an_error(): void
    {
        $broken = new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void { throw new \LogicException('panne inattendue'); }
        };
        $logger = $this->logger();
        $deferred = new DeferredLoginCodeMailer(new SymfonyLoginCodeMailer($broken, 'hello@giulia-pizza-gorges.fr', \dirname(__DIR__, 3) . '/templates/access/emails/images'), $logger);

        $deferred->send(EmailAddress::fromString('hello@giulia-pizza-gorges.fr'), '204815', new \DateTimeImmutable());
        $deferred->flush();

        self::assertSame(['Échec de l\'envoi du code de connexion.'], $logger->errors);
    }

    public function test_the_images_ship_with_the_build(): void
    {
        $build = (string) file_get_contents(\dirname(__DIR__, 3) . '/tools/build.php');
        preg_match('/const RUNTIME_FILES = \[(.*?)\];/s', $build, $m);
        preg_match_all("/'([^']+)'/", $m[1], $entries);

        self::assertContains('templates', $entries[1], 'Le dossier des images du mail est livré par le build.');
        foreach (array_keys(SymfonyLoginCodeMailer::IMAGES) as $file) {
            self::assertFileExists(\dirname(__DIR__, 3) . '/templates/access/emails/images/' . $file);
        }
        self::assertStringContainsString('templates/access/emails/images/giulia-wordmark.png', $build, 'Contrôlé dans chaque build.');
    }
}
