<?php

namespace App\Access\Infrastructure\Security;

use App\Access\Domain\AccessStoreInterface;
use App\Access\Domain\EmailAddress;
use App\Shared\Domain\Clock;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Note chaque connexion réussie au dashboard (code ou « Rester connecté »),
 * pour l'écran Accès : « Dernière connexion … ».
 */
#[AsEventListener]
final readonly class LoginRecorder
{
    public function __construct(
        private AccessStoreInterface $accesses,
        private Clock $clock,
    ) {}

    public function __invoke(LoginSuccessEvent $event): void
    {
        if ($event->getFirewallName() !== 'admin') {
            return;
        }
        try {
            $this->accesses->recordLogin(EmailAddress::fromString($event->getUser()->getUserIdentifier()), $this->clock->now());
        } catch (\Throwable) {
            // Une date de connexion manquée ne doit jamais empêcher d'entrer.
        }
    }
}
