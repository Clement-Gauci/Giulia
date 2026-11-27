<?php

namespace App\Maintenance\UI;

use App\Maintenance\Infrastructure\Maintenance;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * « Pseudo-cron » : l'hébergement n'a pas de tâche planifiée. Après l'envoi
 * de la réponse (fastcgi_finish_request, appelé par Symfony), une requête GET
 * déclenche au plus une fois par heure le nettoyage du cache et au plus une
 * fois par jour l'entretien complet. Le visiteur n'attend rien.
 *
 * Verrou flock non bloquant : si un entretien tourne déjà, on passe. Toute
 * erreur est journalisée, jamais affichée.
 */
#[AsEventListener(event: KernelEvents::TERMINATE, priority: -1024)]
final readonly class MaintenanceTrigger
{
    public const DAILY = 86400;
    public const HOURLY = 3600;

    public function __construct(
        private Maintenance $maintenance,
        private LoggerInterface $logger,
        #[Autowire('%giulia.auto_maintenance%')]
        private bool $enabled,
        #[Autowire('%kernel.project_dir%/var')]
        private string $varDir,
    ) {}

    public function __invoke(TerminateEvent $event): void
    {
        if (!$this->enabled || !$event->isMainRequest() || !$event->getRequest()->isMethod('GET')) {
            return;
        }
        $dailyDue = $this->due('entretien.last', self::DAILY);
        $hourlyDue = $this->due('cache.last', self::HOURLY);
        if (!$dailyDue && !$hourlyDue) {
            return;
        }

        $lock = @fopen($this->varDir . '/entretien.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return;
        }
        try {
            if ($dailyDue && $this->due('entretien.last', self::DAILY)) {
                $this->logger->info('Entretien automatique : ' . $this->maintenance->daily());
            } elseif ($hourlyDue) {
                $this->maintenance->pruneCache();
            }
            @file_put_contents($this->varDir . '/cache.last', (string) time());
        } catch (\Throwable $e) {
            // Même en échec, on n'insiste pas avant la prochaine échéance.
            @file_put_contents($this->varDir . '/entretien.last', (string) time());
            $this->logger->error('Échec de l\'entretien automatique.', ['exception' => $e]);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function due(string $marker, int $every): bool
    {
        $last = @file_get_contents($this->varDir . '/' . $marker);

        return $last === false || time() - (int) $last >= $every;
    }
}
