<?php
namespace App\Access\Infrastructure;

use App\Access\Domain\EmailAddress;
use App\Access\Domain\LoginCodeMailerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Remet le code au transport APRÈS l'envoi de la réponse, sur `kernel.terminate`.
 *
 * Pourquoi : envoyé pendant la requête, le mail (plusieurs centaines de
 * millisecondes de SMTP) ne partirait que pour une adresse autorisée, et le
 * temps de réponse suffirait à distinguer une adresse connue d'une inconnue,
 * malgré le message neutre. Sous php-fpm, `Response::send()` appelle
 * `fastcgi_finish_request()` : le visiteur reçoit la page avant que le mail ne
 * parte, et les deux cas répondent aussi vite.
 *
 * L'envoi reste synchrone (même processus, pas de worker ni de Messenger
 * asynchrone). En contrepartie, un échec ne peut plus être signalé à l'écran :
 * il est journalisé.
 */
final class DeferredLoginCodeMailer implements LoginCodeMailerInterface, EventSubscriberInterface
{
    /** @var list<array{EmailAddress, string, \DateTimeImmutable}> */
    private array $queue = [];

    public function __construct(
        private readonly SymfonyLoginCodeMailer $mailer,
        private readonly LoggerInterface $logger,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'flush'];
    }

    public function send(EmailAddress $to, string $code, \DateTimeImmutable $requestedAt): void
    {
        $this->queue[] = [$to, $code, $requestedAt];
    }

    public function flush(): void
    {
        $queue = $this->queue;
        $this->queue = [];

        foreach ($queue as [$to, $code, $requestedAt]) {
            try {
                $this->mailer->send($to, $code, $requestedAt);
            } catch (\Throwable $e) {
                // Jamais silencieux : en production, ce journal part sur stderr
                // (journaux de l'hébergeur).
                $this->logger->error('Échec de l\'envoi du code de connexion.', ['exception' => $e, 'destinataire' => $to->value]);
            }
        }
    }
}
