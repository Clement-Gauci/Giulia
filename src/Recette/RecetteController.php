<?php

namespace App\Recette;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;

/**
 * Démonstration des écrans du dashboard pour la recette visuelle
 * (.claude/design-system/tools/recette) : le vrai gabarit, dans l'état
 * demandé, avec des données de démo figées au samedi 28/11/2026 18:42.
 * Ni base, ni sécurité, ni limiteurs.
 *
 * Route déclarée en dev SEULEMENT (config/routes/dev/recette.yaml) ; en
 * dehors du dev, ce contrôleur répond 404 de toute façon.
 */
final class RecetteController extends AbstractController
{
    private const EMAIL = 'marco@exemple.fr';

    public function __construct(
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {}

    public function __invoke(string $ecran, string $etat): Response
    {
        if ($this->environment !== 'dev') {
            throw $this->createNotFoundException();
        }

        [$template, $context] = match ($ecran) {
            'connexion' => ['access/login.html.twig', $this->login($etat)],
            'accueil' => ['access/home.html.twig', $this->home($etat)],
            default => throw $this->createNotFoundException("Écran inconnu : $ecran"),
        };

        return $this->render($template, $context + ['demo_email' => self::EMAIL, 'demo_health' => 'ok', 'demo_phone' => '02 85 52 87 42']);
    }

    /** @return array<string, mixed> */
    private function login(string $etat): array
    {
        $retryAt = new \DateTimeImmutable('2026-11-28 18:57', new \DateTimeZone('Europe/Paris'));
        $base = ['email' => self::EMAIL, 'invalid' => false, 'notice' => null];

        return match ($etat) {
            'a1' => ['step' => 'email'] + $base,
            'a1c' => ['step' => 'email', 'busy' => true] + $base,
            'a2' => ['step' => 'email', 'email' => 'marco@exemple', 'invalid' => true] + $base,
            'a3' => ['step' => 'email', 'notice' => ['type' => 'too_many_requests', 'retry_at' => $retryAt]] + $base,
            'a4' => ['step' => 'email', 'email' => null, 'notice' => ['type' => 'logged_out']] + $base,
            'b1' => ['step' => 'code'] + $base,
            'b1c' => ['step' => 'code', 'busy' => true, 'code' => '204815'] + $base,
            'b2' => ['step' => 'code', 'notice' => ['type' => 'resent']] + $base,
            'b3' => ['step' => 'code', 'notice' => ['type' => 'wrong', 'attempts_left' => 4, 'entered' => '204851']] + $base,
            'b3d' => ['step' => 'code', 'notice' => ['type' => 'wrong', 'attempts_left' => 1, 'entered' => '204851']] + $base,
            'b4' => ['step' => 'expired', 'notice' => ['type' => 'expired']] + $base,
            'c1' => ['step' => 'blocked', 'retry_at' => $retryAt] + $base,
            default => throw $this->createNotFoundException("État inconnu : $etat"),
        };
    }

    /** @return array<string, mixed> */
    private function home(string $etat): array
    {
        $timeline = [['left' => 12.5, 'width' => 28.13], ['left' => 56.25, 'width' => 31.25]];
        $open = [
            'state' => 'open', 'label' => 'Aujourd’hui · samedi 28 novembre', 'title' => 'Ouvert jusqu’à 22:00',
            'text' => 'Midi 10:00 – 14:30 · soir 17:00 – 22:00. Aucune fermeture exceptionnelle prévue.',
            'slots' => $timeline, 'now' => 66.88, 'aria' => 'Ouvert de 10:00 à 14:30 et de 17:00 à 22:00, il est 18:42',
        ];
        $special = [
            'kind' => 'special', 'label' => 'Pizza du moment · Alerte au banger', 'name' => 'L’Anatra',
            'text' => 'Magret de canard fumé, caciotta de chèvre, groseilles, cerneaux de noix.', 'price' => '16,90 €',
        ];

        $today = match ($etat) {
            'ouvert', 'signature' => $open,
            'ferme' => [
                'state' => 'closed', 'label' => 'Aujourd’hui · lundi 30 novembre', 'title' => 'Fermé aujourd’hui',
                'text' => 'Fermé le lundi, comme chaque semaine. Réouverture demain à 10:00.',
                'slots' => [], 'now' => null, 'aria' => 'Fermé aujourd’hui',
            ],
            'conges' => [
                'state' => 'conges', 'label' => 'En congés · du 24 décembre au 26 décembre', 'title' => 'En congés jusqu’au 26 décembre',
                'text' => 'Le site affiche « En congés » et la réouverture le dimanche 27 décembre à 18:00.',
                'slots' => [], 'now' => null, 'aria' => 'En congés',
            ],
            default => throw $this->createNotFoundException("État inconnu : $etat"),
        };

        if ($etat === 'signature') {
            $special = [
                'kind' => 'signature', 'label' => 'Pizza signature · aucune pizza du moment active', 'name' => 'Giulia',
                'text' => 'San Marzano, mozzarella fior di latte, jambon de Parme, confiture de figues.', 'price' => '15,90 €',
            ];
        }

        return ['today' => $today, 'special' => $special];
    }
}
