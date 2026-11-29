<?php

namespace App\Shared\UI;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * En-têtes de sécurité du dashboard (/admin) : jamais dans un cadre, jamais
 * en cache (pages personnelles, ordinateur partagé), pas de devinette de
 * type, adresse de provenance limitée au site.
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: -10)]
final class AdminSecurityHeaders
{
    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || !str_starts_with($event->getRequest()->getPathInfo(), '/admin')) {
            return;
        }
        $headers = $event->getResponse()->headers;
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Content-Security-Policy', "frame-ancestors 'none'");
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'same-origin');
        $headers->set('Cache-Control', 'no-store, private');
    }
}
