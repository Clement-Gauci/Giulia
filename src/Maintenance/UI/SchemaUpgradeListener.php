<?php

namespace App\Maintenance\UI;

use App\Maintenance\Infrastructure\SchemaUpgrader;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Applique les migrations au premier passage après un déploiement (voir
 * SchemaUpgrader), avant le routage et la sécurité. Tant que la base n'est
 * pas à niveau, le site répond par une page de maintenance (503) plutôt que
 * par une erreur.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 4096)]
final readonly class SchemaUpgradeListener
{
    public function __construct(
        private SchemaUpgrader $upgrader,
        #[Autowire('%giulia.auto_upgrade%')]
        private bool $enabled,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        if (!$this->enabled || !$event->isMainRequest() || $this->upgrader->isUpToDate()) {
            return;
        }

        if ($this->upgrader->upgrade() !== 'ok') {
            $event->setResponse(self::maintenance());
        }
    }

    private static function maintenance(): Response
    {
        $html = <<<'HTML'
            <!doctype html>
            <html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="robots" content="noindex"><title>Giulia — un instant</title>
            <style>body{margin:0;min-height:100vh;display:grid;place-items:center;font:17px/1.5 system-ui,sans-serif;background:#faf7f2;color:#2b2420;text-align:center;padding:16px}</style>
            </head><body><main><h1>Un instant…</h1><p>Le site de Giulia se met à jour. Revenez dans une minute.</p></main></body></html>
            HTML;

        return new Response($html, Response::HTTP_SERVICE_UNAVAILABLE, ['Retry-After' => '60', 'Cache-Control' => 'no-store']);
    }
}
