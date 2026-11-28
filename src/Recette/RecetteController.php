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
            'systeme' => ['access/system.html.twig', $this->system($etat)],
            default => throw $this->createNotFoundException("Écran inconnu : $ecran"),
        };

        return $this->render($template, $context + ['demo_email' => self::EMAIL, 'demo_health' => 'ok', 'demo_phone' => '02 85 52 87 42', 'demo_backup_url' => '#']);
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
    private function system(string $etat): array
    {
        $ok = static fn (string $label, string $value, string $help) => ['label' => $label, 'status' => 'ok', 'value' => $value, 'help' => $help];
        $server = [
            $ok('Version de PHP', '8.5.13', 'Le langage qui fait tourner le site, à jour.'),
            $ok('Base de données (pdo_sqlite)', 'activée', 'Nécessaire pour enregistrer vos contenus.'),
            $ok('Images (gd avec WebP)', 'activée', 'Pour redimensionner et optimiser vos photos.'),
            $ok('Orientation des photos (exif)', 'activée', 'Pour remettre droites les photos prises au téléphone.'),
        ];
        $config = [
            $ok('Base SQLite', 'var/data_prod.db · 92 Ko', 'Vos pizzas, horaires et réglages y sont enregistrés.'),
            $ok('Adresse du site', 'https://giulia-pizza-gorges.fr', 'Utilisée dans les liens et les e-mails.'),
            $ok('Envoi des e-mails', 'opérationnel', 'Les codes de connexion partent bien.'),
        ];
        $data = [
            $ok('Dernière sauvegarde', 'aujourd’hui, 03:00', 'Une sauvegarde complète chaque jour, gardée 7 jours.'),
            $ok('Dernier entretien', 'aujourd’hui, 04:10', 'Nettoyages automatiques (fermetures passées, journaux anciens).'),
            $ok('Dernière mise à jour de la base', '27/11, 22:14 · réussie', 'Appliquée automatiquement à la dernière mise en ligne.'),
        ];
        $parts = ['code' => 38 * 1048576, 'photos' => 9 * 1048576, 'pdf' => (int) (1.5 * 1048576), 'sauvegardes' => 12 * 1048576, 'journaux' => 2 * 1048576];
        [$status, $title, $summary] = ['ok', 'Tout va bien', '10 contrôles au vert · vérifié aujourd’hui à 18:42.'];

        switch ($etat) {
            case 'ok':
                break;
            case 'avertissement':
                $data[0] = ['label' => 'Dernière sauvegarde', 'status' => 'warn', 'value' => '25/11, 03:00', 'help' => 'Plus de 36 h sans sauvegarde : la tâche automatique ne tourne peut-être plus. Téléchargez la dernière par précaution.'];
                [$status, $title, $summary] = ['warn', '1 point à vérifier', 'La dernière sauvegarde date de plus de 3 jours. Le reste fonctionne normalement.'];
                break;
            case 'erreur':
                $config[0] = ['label' => 'Base SQLite', 'status' => 'error', 'value' => 'lecture seule', 'help' => 'Le fichier de la base ne peut pas être modifié : vérifiez les droits du dossier var/.'];
                [$status, $title, $summary] = ['error', '1 problème à corriger', 'Le site ne peut plus enregistrer vos modifications : la base de données est inaccessible. Prévenez la personne qui s’occupe du site.'];
                break;
            case 'plein':
                $parts['photos'] = 11 * 1048576;
                $parts['code'] = 46 * 1048576;
                $parts['sauvegardes'] = 18 * 1048576;
                [$status, $title, $summary] = ['warn', '1 point à vérifier', 'La place est presque pleine : rien à faire, le site fera le ménage tout seul. Le reste fonctionne normalement.'];
                break;
            default:
                throw $this->createNotFoundException("État inconnu : $etat");
        }

        return [
            'demo_health' => $status,
            'health' => [
                'status' => $status, 'title' => $title, 'summary' => $summary,
                'groups' => [['label' => 'Serveur', 'checks' => $server], ['label' => 'Configuration', 'checks' => $config], ['label' => 'Données', 'checks' => $data]],
                'disk' => ['used' => array_sum($parts), 'quota' => 104857600, 'warning' => 78643200, 'limit' => 89128960, 'parts' => $parts],
                'backup' => ['name' => 'giulia-2026-11-28-030000.db.gz', 'size' => 4801, 'date' => new \DateTimeImmutable('2026-11-28 03:00', new \DateTimeZone('Europe/Paris'))],
            ],
        ];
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
