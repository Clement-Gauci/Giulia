<?php

namespace App\Recette;

use App\Menu\Application\ReplaceMenuPdf;
use App\Menu\Application\SaveSupplements;
use App\Menu\Domain\MenuPdfInfo;
use App\Shared\Domain\SiteSettings;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Money;
use App\Opening\Domain\ScheduleRules;
use App\Opening\UI\HoursView;
use App\Menu\Domain\Tag;
use App\Menu\UI\PizzasView;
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

    /** Écrans et états de la recette (adresse /admin/_recette/<écran>/<état>). */
    public const SCREENS = [
        'connexion' => ['a1', 'a1c', 'a2', 'a3', 'a4', 'b1', 'b1c', 'b2', 'b3', 'b3d', 'b4', 'c1'],
        'accueil' => ['ouvert', 'signature', 'ferme', 'conges'],
        'systeme' => ['ok', 'avertissement', 'erreur', 'plein'],
        'acces' => ['base', 'erreur', 'retrait', 'seul', 'ajoutee'],
        'pizzas' => ['liste', 'recherche-vide', 'modifier', 'nouvelle-erreurs', 'photo-traitement', 'recadrage', 'recadrage-rotation-0', 'recadrage-rotation-90', 'suppression', 'masquee', 'reordonner', 'reordonner-mobile', 'categories', 'categories-non-vide', 'categories-erreur', 'categories-maximum'],
        'pizza-du-moment' => ['affichee', 'masquee', 'modifiee', 'erreur', 'enregistree', 'photo-traitement', 'photo', 'recadrage', 'recadrage-rotation-0', 'recadrage-rotation-90'],
        'horaires' => ['base', 'selection', 'appliquer', 'erreur', 'enregistres', 'note-masquee', 'note-longue'],
        'fermetures' => ['vide', 'liste', 'en-cours', 'ajout', 'ajout-special', 'special-2-creneaux', 'erreur-creneau', 'erreur-dates', 'erreur-dates-special', 'suppression', 'ajoutee'],
        'annonce' => ['active', 'programmee', 'vide', 'modifiee', 'enregistree'],
        'carte-pdf' => ['base', 'envoi', 'erreur', 'trop-lourd', 'remplacee'],
        'supplements' => ['liste', 'deplie', 'ajout-element', 'prix-modifie', 'ajout', 'retrait', 'enregistres'],
        'liens' => ['tous', 'masque', 'erreur', 'enregistres', 'plus-de-commande'],
    ];

    public function __construct(
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        // Données de démo sans base (contenus de reprise) : la recette marche
        // aussi là où aucune base n'existe.
        private readonly RecetteData $data,
        private readonly Clock $clock,
    ) {}

    public function __invoke(string $ecran, string $etat): Response
    {
        if (!in_array($this->environment, ['dev', 'test'], true)) {
            throw $this->createNotFoundException();
        }

        [$template, $context] = match ($ecran) {
            'connexion' => ['access/login.html.twig', $this->login($etat)],
            'accueil' => ['access/home.html.twig', $this->home($etat)],
            'systeme' => ['access/system.html.twig', $this->system($etat)],
            'fermetures' => ['admin/closures.html.twig', $this->closures($etat)],
            'annonce' => ['admin/announcement.html.twig', $this->announcement($etat)],
            'pizza-du-moment' => ['admin/special.html.twig', $this->special($etat)],
            'pizzas' => ['admin/pizzas.html.twig', $this->pizzas($etat)],
            'acces' => ['admin/access.html.twig', $this->access($etat)],
            'carte-pdf' => ['admin/menu_pdf.html.twig', $this->menuPdf($etat)],
            'horaires' => ['admin/hours.html.twig', $this->hours($etat)],
            'supplements' => ['admin/supplements.html.twig', $this->supplements($etat)],
            'liens' => ['admin/links.html.twig', $this->links($etat)],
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
            $ok('Accélération PHP (OPcache)', 'actif · 14,2 Mo utilisés · 99 % de succès', 'Le site garde son code prêt en mémoire : les pages s’affichent plus vite.'),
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
        [$status, $title, $summary] = ['ok', 'Tout va bien', '11 contrôles au vert · vérifié aujourd’hui à 18:42.'];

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

    /** CNT-04 : vide, liste, en-cours, ajout, erreur-dates, suppression, ajoutee. */
    private function closures(string $etat): array
    {
        $row = static fn (int $id, string $kind, string $day, string $month, string $title, string $desc, bool $past = false, bool $ongoing = false) => [
            'id' => $id, 'kind' => $kind, 'day' => $day, 'month' => $month, 'title' => $title, 'desc' => $desc, 'period' => '', 'past' => $past, 'ongoing' => $ongoing,
        ];
        // Données de la planche CNT-04 v2 (états A à G).
        $upcoming = [
            $row(1, 'special', '24', 'déc.', 'Jeu. 24 décembre', '10:00 – 14:30 · Réveillon'),
            $row(2, 'closed', '25', 'déc.', 'Du ven. 25 au sam. 26 décembre', '2 jours · réouverture le dimanche 27 décembre · Noël'),
            $row(3, 'special', '1er', 'janv.', 'Ven. 1er janvier 2027', '18:00 – 22:00 · Jour de l’an'),
        ];
        $past = [$row(4, 'closed', '11', 'nov.', 'Mer. 11 novembre', '1 jour · Armistice', past: true)];
        $lists = ['upcoming' => $upcoming, 'past' => $past, 'ongoing' => null, 'maxSlots' => ScheduleRules::MAX_SLOTS_PER_DAY, 'specialReason' => true];
        $closed = ['id' => null, 'origin' => null, 'kind' => 'closed', 'from' => '2026-12-25', 'until' => '2026-12-26', 'reason' => 'Noël', 'slots' => [['18:00', '22:00']]];
        $special = ['id' => null, 'origin' => null, 'kind' => 'special', 'from' => '2026-12-24', 'until' => '2026-12-24', 'reason' => 'Réveillon', 'slots' => [['10:00', '14:30']]];
        $block = static fn (string $a, string $b, bool $error = false) => ['left' => round(((int) substr($a, 0, 2) * 60 + (int) substr($a, 3)) / 14.4, 3), 'width' => round((((int) substr($b, 0, 2) * 60 + (int) substr($b, 3)) - ((int) substr($a, 0, 2) * 60 + (int) substr($a, 3))) / 14.4, 3), 'error' => $error];
        $two = ['slots' => [['12:00', '14:00'], ['18:00', '22:00']]] + $special;

        return match ($etat) {
            'vide' => ['upcoming' => [], 'past' => []] + $lists,
            'liste' => $lists,
            'en-cours' => [
                'upcoming' => [$row(5, 'closed', '27', 'nov.', 'Du ven. 27 au lun. 30 novembre', 'En cours · réouverture le mardi 1er décembre · Travaux', ongoing: true), ...$upcoming],
                'ongoing' => ['until' => 'lundi 30 novembre', 'reopening' => 'mardi 1er décembre à 11:30'],
            ] + $lists,
            'ajout' => $lists + ['form' => $closed, 'preview' => 'En congés · réouverture le dimanche 27 décembre', 'track' => []],
            'ajout-special' => $lists + ['form' => $special, 'preview' => 'Horaires exceptionnels · jeu. 24 déc. : 10h – 14h30', 'track' => [$block('10:00', '14:30')]],
            'special-2-creneaux' => $lists + ['form' => $two, 'preview' => 'Horaires exceptionnels · jeu. 24 déc. : 12h – 14h · 18h – 22h', 'track' => [$block('12:00', '14:00'), $block('18:00', '22:00')]],
            'erreur-creneau' => $lists + [
                'form' => ['slots' => [['12:00', '14:00'], ['13:30', '22:00']]] + $special, 'preview' => 'Horaires exceptionnels · jeu. 24 déc. : 12h – 14h',
                'track' => [$block('12:00', '14:00'), $block('13:30', '22:00', true)],
                'error' => '1 créneau à corriger.', 'errorDesc' => 'Le jour spécial n’est pas enregistré.', 'slotErrors' => [1 => 'Ce créneau chevauche le précédent (12:00 – 14:00).'],
            ],
            'erreur-dates' => $lists + [
                'form' => ['from' => '2026-12-25', 'until' => '2026-12-28', 'reason' => ''] + $closed, 'preview' => '', 'track' => [], 'hidePreview' => true,
                'error' => 'Ces dates chevauchent une autre fermeture.', 'errorDesc' => 'Du ven. 25 au sam. 26 décembre est déjà prévue. Modifiez-la plutôt.', 'invalid' => 'dates',
            ],
            'erreur-dates-special' => $lists + [
                'form' => ['from' => '2026-12-25', 'until' => '2026-12-25'] + $special, 'preview' => '', 'track' => [$block('10:00', '14:30')], 'hidePreview' => true,
                'error' => 'Ces dates chevauchent une fermeture.', 'errorDesc' => 'Du ven. 25 au sam. 26 décembre est déjà fermé. Modifiez cette fermeture, ou choisissez d’autres dates.', 'invalid' => 'dates',
            ],
            'suppression' => $lists + ['delete' => ['id' => 2, 'kind' => 'closed', 'period' => 'du 25 au 26 décembre']],
            'ajoutee' => $this->toast($lists, 'Fermeture ajoutée : du 25 au 26 décembre.'),
            default => throw $this->createNotFoundException("État inconnu : $etat"),
        };
    }

    /** CNT-05 : active, programmee, vide, modifiee, enregistree. */
    private function announcement(string $etat): array
    {
        $form = ['active' => true, 'title' => 'Nouveau : la pizza du moment', 'text' => 'Ce mois-ci, la Tartufata : crème de truffe, champignons, fior di latte.', 'from' => '', 'until' => '', 'scheduled' => false];
        $online = ['badge' => 'En ligne', 'tone' => 'success', 'help' => 'Activée : elle est affichée sur le site.', 'preview' => 'En haut de toutes les pages du site'];
        $base = ['form' => $form, 'error' => null, 'state' => $online];

        return match ($etat) {
            'active' => $base,
            'programmee' => ['form' => ['title' => 'Fêtes de fin d’année', 'text' => 'Ouvert le 24 décembre midi, fermé du 25 au 26.', 'from' => '2026-12-01', 'until' => '2026-12-31', 'scheduled' => true] + $form, 'error' => null, 'state' => [
                'badge' => 'Programmée · 1er – 31 déc.', 'tone' => 'brand',
                'help' => 'Activée : elle s’affichera du mardi 1er au jeudi 31 décembre.', 'preview' => 'En haut du site, du mardi 1er au jeudi 31 décembre',
            ]],
            'vide' => ['form' => ['active' => false, 'title' => '', 'text' => ''] + $form, 'error' => null, 'state' => [
                'badge' => 'Inactive', 'tone' => '', 'help' => 'Désactivée : rien ne s’affiche en haut du site.', 'preview' => 'Aucune annonce : le haut du site reste vide.',
            ]],
            'modifiee' => ['dirty' => true] + $base,
            'enregistree' => $this->toast($base, 'Annonce enregistrée.'),
            default => throw $this->createNotFoundException("État inconnu : $etat"),
        };
    }

    /** CNT-02 : affichee, masquee, modifiee, erreur, enregistree, photo-traitement, photo (A à G). */
    private function special(string $etat): array
    {
        $form = [
            'active' => true, 'name' => 'L’Anatra', 'price' => '16,90', 'period' => 'Alerte au banger',
            'pitch' => 'Anatra, c’est « canard » en italien : magret fumé, caciotta de chèvre (un fromage italien à pâte tendre, doux et fondant), éclats de groseille acidulée et croquant des noix. Notre création du moment, en édition limitée.',
            'ingredients' => ['Crème onctueuse', 'Mozzarella fior di latte', 'Magret de canard fumé', 'Caciotta de chèvre, fromage italien à pâte tendre', 'Groseilles rouges', 'Cerneaux de noix', 'Basilic frais'],
            'tags' => [],
        ];
        $base = ['form' => $form, 'errors' => [], 'photo' => null, 'tags' => \App\Menu\Domain\Tag::cases()];

        return match ($etat) {
            'affichee' => $base,
            'masquee' => ['form' => ['active' => false] + $form] + $base,
            'modifiee' => ['dirty' => true] + $base,
            'erreur' => ['form' => ['price' => ''] + $form, 'errors' => ['price' => 'Saisissez un prix, par exemple 16,90.'], 'dirty' => true] + $base,
            'enregistree' => $this->toast($base, 'Pizza du moment enregistrée.'),
            'photo-traitement' => ['processing' => true, 'dirty' => true] + $base,
            'photo' => ['photo' => 'demo', 'demo_photo_src' => 'images/pizzas/pistacchio.webp'] + $base,
            'recadrage', 'recadrage-rotation-0' => ['photo' => 'demo', 'demo_photo_src' => 'images/pizzas/pistacchio.webp', 'crop' => true, 'dirty' => true] + $base,
            'recadrage-rotation-90' => ['photo' => 'demo', 'demo_photo_src' => 'images/pizzas/pistacchio.webp', 'crop' => true, 'cropTurn' => 1, 'dirty' => true] + $base,
            default => throw $this->createNotFoundException("État inconnu : $etat"),
        };
    }

    /**
     * CNT-01, avec les vraies pizzas de la base de dev : liste (L1),
     * recherche-vide (C3), modifier (E1), nouvelle-erreurs (E2),
     * photo-traitement (P1), recadrage (P2), suppression (S1), masquee (T1),
     * reordonner (R1). C1 et C2 (chargement, erreur de chargement) n'existent
     * pas : la liste est rendue par le serveur avec la page.
     */
    private function pizzas(string $etat): array
    {
        $store = $this->data->pizzaStore();
        $view = new PizzasView($store, $this->clock);
        $pizzas = $store->pizzas();
        $first = $pizzas[0] ?? throw $this->createNotFoundException('Base de dev sans pizza : make db.');
        $withPhoto = array_values(array_filter($pizzas, static fn ($p) => $p->photo !== null))[0] ?? $first;
        $query = $etat === 'recherche-vide' ? 'burrata' : '';
        $base = $view->lists($query) + [
            'query' => $query, 'filter' => 'toutes', 'errors' => [],
            'sections_choice' => $store->sections(), 'tags' => Tag::cases(), 'allergens' => PizzasView::ALLERGEN_LABELS,
        ];
        $edit = static fn ($p) => ['form' => ['sectionLabel' => $view->sectionLabel($p->details->sectionId)] + $view->form($p)];

        return match ($etat) {
            'liste', 'recherche-vide' => $base,
            'modifier' => $edit($withPhoto) + $base,
            'nouvelle-erreurs' => ['form' => ['name' => '', 'price' => '', 'ingredients' => [''], 'sectionLabel' => $view->sectionLabel($first->details->sectionId)] + $view->blank(),
                'errors' => ['name' => 'Saisissez le nom de la pizza.', 'price' => 'Saisissez un prix, par exemple 14,50.']] + $base,
            'photo-traitement' => ['processing' => true] + $edit($withPhoto) + $base,
            'recadrage', 'recadrage-rotation-0' => ['crop' => true] + $edit($withPhoto) + $base,
            'recadrage-rotation-90' => ['crop' => true, 'cropTurn' => 1] + $edit($withPhoto) + $base,
            'suppression' => $edit($withPhoto) + ['delete' => ['id' => $withPhoto->id, 'name' => $withPhoto->details->name]] + $base,
            'masquee' => $this->undo($this->toast($base, sprintf('%s masquée sur le site.', $first->details->name)), $first->id),
            'reordonner' => ['grabbed' => $first->id] + $base,
            'reordonner-mobile' => ['reordering' => true] + $base,
            'categories', 'categories-non-vide', 'categories-erreur', 'categories-maximum' => $this->categoriesDrawer($etat, $store) + $base,
            default => throw $this->createNotFoundException("État inconnu : $etat"),
        };
    }

    /** ACC-04 : base, erreur, retrait, seul, ajoutee (états A à E). */
    private function access(string $etat): array
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $me = ['email' => self::EMAIL, 'me' => true, 'lastLogin' => new \DateTimeImmutable('today 18:42', $paris)];
        $giulia = ['email' => 'giulia@exemple.fr', 'me' => false, 'lastLogin' => new \DateTimeImmutable('2026-11-26 20:10', $paris)];
        $base = ['members' => [$me, $giulia], 'new_email' => ''];

        return match ($etat) {
            'base' => $base,
            'erreur' => ['new_email' => 'giulia@exemple.fr', 'error' => 'Cette adresse a déjà accès.'] + $base,
            'retrait' => ['remove' => 'giulia@exemple.fr'] + $base,
            'seul' => ['members' => [$me]] + $base,
            'ajoutee' => $this->toast($base, 'nina@exemple.fr peut maintenant se connecter.'),
            default => throw $this->createNotFoundException("État inconnu : $etat"),
        };
    }

    /** CNT-06 : base, envoi, erreur, trop-lourd, remplacee (états A à E). */
    private function menuPdf(string $etat): array
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $base = ['pdf' => new MenuPdfInfo(true, (int) (1.5 * 1048576), new \DateTimeImmutable('2026-07-22 12:00', $paris), null), 'max' => ReplaceMenuPdf::MAX_BYTES];

        return match ($etat) {
            'base' => $base,
            'envoi' => ['uploading' => ['name' => 'carte-hiver-2026.pdf', 'status' => '2,1 Mo · envoi en cours, 64 %', 'percent' => 64]] + $base,
            'erreur' => ['error' => ['title' => 'Ce fichier n’est pas un PDF.', 'desc' => 'carte-hiver.docx n’a pas été envoyé. Exportez la carte en PDF, puis renvoyez-la.']] + $base,
            'trop-lourd' => ['error' => ['title' => 'Le PDF dépasse 10 Mo.', 'desc' => 'carte-hiver-2026.pdf fait 14,2 Mo. Réduisez-le (export « taille réduite ») puis renvoyez-le.']] + $base,
            'remplacee' => $this->toast(['pdf' => new MenuPdfInfo(true, (int) (2.1 * 1048576), new \DateTimeImmutable('today 18:42', $paris), self::EMAIL, 'carte-hiver-2026.pdf')] + $base, 'Nouvelle carte en ligne.'),
            default => throw $this->createNotFoundException("État inconnu : $etat"),
        };
    }

    /** @param array<string, mixed> $context */
    private function undo(array $context, int $id): array
    {
        $this->addFlash('undo', ['id' => $id, 'active' => true]);

        return $context;
    }

    /**
     * CNT-03, avec les vrais horaires de la base de dev : base (A),
     * selection (B), appliquer (C), erreur (D), enregistres (E),
     * note-masquee (F), note-longue (G).
     */
    private function hours(string $etat): array
    {
        $view = new HoursView($this->data->noClosures(), $this->clock);
        $schedule = $this->data->schedule();
        $days = $view->days($schedule);
        $note = ['text' => 'Nous proposons les **grandes pizzas à la demande**, de 11h30 à 14h00 et de 18h00 jusqu’à la fermeture.', 'active' => true];
        $friday = array_values(array_filter($days, static fn ($d) => $d['value'] === 5))[0];
        $context = fn (array $days, array $extra = []) => $extra + [
            'days' => $view->withBlocks($days), 'note' => $note, 'errors' => [], 'noteError' => null,
            'recap' => $view->recap($schedule), 'maxSlots' => ScheduleRules::MAX_SLOTS_PER_DAY,
        ];
        $last = max(0, count($friday['slots']) - 1);

        return match ($etat) {
            'base' => $context($days),
            'selection' => $context($days, ['selected' => [5, $last], 'dirty' => true]),
            'appliquer' => $context($days, ['apply' => 5, 'dirty' => true]),
            'erreur' => $context(array_map(static fn ($d) => $d['value'] === 5 ? ['open' => true, 'slots' => [$d['slots'][0] ?? ['10:00', '14:30'], ['14:00', '22:00']]] + $d : $d, $days), [
                'errors' => [5 => ['message' => sprintf('Ce créneau chevauche celui de %s – %s. Décalez son début après %2$s.', ...($friday['slots'][0] ?? ['10:00', '14:30'])), 'slot' => 1]], 'dirty' => true,
            ]),
            'enregistres' => $this->toast($context($days), 'Horaires enregistrés. Le site est à jour.'),
            'note-masquee' => $context($days, ['note' => ['active' => false] + $note, 'dirty' => true]),
            'note-longue' => $context($days, [
                'note' => ['text' => $note['text'] . ' Pensez à les commander au moins une heure à l’avance par téléphone ou sur place ; certaines garnitures peuvent manquer en fin de service, et les week-ends de forte affluence le délai peut s’allonger.', 'active' => true],
                'noteError' => 'Texte trop long : 334 caractères pour 300 au plus. Raccourcissez-le de 34 caractères.', 'dirty' => true,
                'notePreview' => $note['text'],
            ]),
            default => throw $this->createNotFoundException("État inconnu : $etat"),
        };
    }

    /** CNT-07, avec les vrais suppléments de la base de dev : liste (A), prix-modifie (B), ajout (C), retrait (D), enregistres (E). */
    private function supplements(string $etat): array
    {
        $rows = array_map(static fn ($l) => ['name' => $l->name, 'price' => Money::fromCents($l->priceCents)->amount(), 'items' => $l->items, 'open' => false], $this->data->supplements());
        $legumes = array_search('Légumes', array_column($rows, 'name'), true) ?: 1;
        $base = ['rows' => $rows, 'errors' => [], 'general' => null, 'max' => SaveSupplements::MAX_SUPPLEMENTS];
        $changed = min(2, max(0, count($rows) - 1));

        return match ($etat) {
            'liste' => $base,
            'prix-modifie' => ['rows' => array_replace($rows, [$changed => ['price' => '2,80'] + ($rows[$changed] ?? ['name' => '', 'items' => [], 'open' => false])]), 'changed' => $changed, 'dirty' => true] + $base,
            'ajout' => ['added' => true, 'dirty' => true] + $base,
            'retrait' => ['rows' => array_values(array_filter($rows, static fn ($r, $i) => $i !== count($rows) - 1, ARRAY_FILTER_USE_BOTH)), 'removed' => end($rows)['name'] ?? '', 'dirty' => true] + $base,
            'deplie' => ['rows' => array_replace($rows, [$legumes => ['open' => true] + $rows[$legumes]])] + $base,
            'ajout-element' => ['rows' => array_replace($rows, [$legumes => ['open' => true, 'items' => [...$rows[$legumes]['items'], '']] + $rows[$legumes]]), 'dirty' => true] + $base,
            'enregistres' => $this->toast($base, 'Suppléments enregistrés.'),
            default => throw $this->createNotFoundException("État inconnu : $etat"),
        };
    }

    /** CNT-08, avec les vrais liens de la base de dev : tous (A), masque (B), erreur (C), enregistres (D), plus-de-commande (E). */
    private function links(string $etat): array
    {
        $s = $this->data->siteSettings();
        $form = [
            'phone' => $s->phone, 'phone_active' => $s->phoneActive, 'email' => $s->email, 'email_active' => $s->emailActive,
            'director' => $s->publicationDirector, 'order_url' => $s->orderUrl, 'order_active' => $s->orderActive,
            'directions_url' => $s->directionsUrl, 'directions_active' => $s->directionsActive,
            'reviews_url' => $s->googleReviewsUrl, 'reviews_active' => $s->googleReviewsActive,
            'whatsapp_url' => $s->whatsappUrl, 'whatsapp_active' => $s->whatsappActive, 'menu_pdf_active' => $s->menuPdfActive,
            'social' => array_map(static fn ($l) => ['label' => $l->label, 'url' => $l->url, 'icon' => $l->icon, 'active' => $l->active], $s->socialLinks),
        ];
        $base = ['form' => $form, 'errors' => [], 'pdf' => new MenuPdfInfo(true, (int) (1.5 * 1048576), new \DateTimeImmutable('2026-07-22 12:00', new \DateTimeZone('Europe/Paris')), null), 'directorMax' => SiteSettings::DIRECTOR_MAX_LENGTH];

        return match ($etat) {
            'tous' => $base,
            'masque' => ['form' => ['order_active' => false, 'whatsapp_active' => false] + $form, 'dirty' => true] + $base,
            'erreur' => ['form' => ['reviews_url' => 'https://www.exemple.fr/avis-giulia'] + $form, 'dirty' => true,
                'errors' => ['reviews' => 'Ce lien ne mène pas à Google. Copiez le lien « Partager le formulaire d’avis » depuis votre fiche Google.']] + $base,
            'enregistres' => $this->toast($base, 'Liens enregistrés.'),
            'plus-de-commande' => ['form' => ['order_active' => false, 'phone_active' => false] + $form, 'dirty' => true] + $base,
            default => throw $this->createNotFoundException("État inconnu : $etat"),
        };
    }

    /** Tiroir « Catégories » de la recette (lot 3, références CNT01-K-*). */
    private function categoriesDrawer(string $etat, \App\Menu\Domain\PizzaStoreInterface $store): array
    {
        $counts = array_count_values(array_map(static fn ($p) => $p->details->sectionId, $store->pizzas()));
        $rows = array_map(static fn ($s) => ['id' => $s->id, 'label' => $s->label, 'kicker' => $s->kicker, 'remove' => false, 'pizzas' => $counts[$s->id] ?? 0], $store->sections());
        $rows[] = ['id' => 99, 'label' => 'Pizzas du chef', 'kicker' => '', 'remove' => false, 'pizzas' => 0];
        $context = ['catForm' => $rows, 'maxCategories' => \App\Menu\Domain\CategoryDetails::MAX_CATEGORIES];

        return match ($etat) {
            'categories-non-vide' => ['catErrors' => [0 => ['note' => true]]] + $context,
            'categories-erreur' => ['catForm' => [...$rows, ['id' => null, 'label' => '', 'kicker' => '', 'remove' => false, 'pizzas' => 0]], 'catErrors' => [count($rows) => ['label' => 'Saisissez le titre de la catégorie.']], 'dirty' => true] + $context,
            'categories-maximum' => ['catForm' => [...$rows, ...array_map(static fn ($l, $i) => ['id' => 100 + $i, 'label' => $l, 'kicker' => '', 'remove' => false, 'pizzas' => 2], ['Pizzas blanches', 'Calzones', 'Focaccias', 'Desserts'], range(0, 3))]] + $context,
            default => $context,
        };
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private function toast(array $context, string $message): array
    {
        $this->addFlash('toast', $message);

        return $context;
    }
}
