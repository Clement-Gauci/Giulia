<?php
namespace App\Access\Infrastructure\Security;

use App\Access\UI\LoginSession;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Après la déconnexion, l'écran de connexion affiche « Vous êtes déconnecté ».
 * Le pare-feu invalide la session puis efface le cookie « Rester connecté » ;
 * la priorité négative place cet écouteur après eux, sur une session neuve.
 */
#[AsEventListener(event: LogoutEvent::class, dispatcher: 'security.event_dispatcher.admin', priority: -100)]
final readonly class LogoutNotice
{
    public function __construct(private LoginSession $session) {}

    public function __invoke(LogoutEvent $event): void
    {
        $this->session->reportLoggedOut();
    }
}
