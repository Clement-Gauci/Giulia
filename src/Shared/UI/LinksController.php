<?php

namespace App\Shared\UI;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\MenuPdfStoreInterface;
use App\Shared\Application\SaveSiteSettings;
use App\Shared\Application\SiteSettingsInput;
use App\Shared\Domain\SiteSettings;
use App\Shared\Domain\SiteSettingsRejected;
use App\Shared\Domain\SiteSettingsStoreInterface;
use App\Shared\Domain\SocialLinkSettings;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Liens et coordonnées (CNT-08, pattern Paramètres) : un interrupteur par
 * lien (désactivé = masqué du site, adresse gardée), téléphone, e-mail et
 * directeur de la publication jamais vides (mentions légales). Formulaire
 * classique ; admin.js ajoute la barre d'enregistrement, l'état « masqué »
 * et l'avertissement « plus aucun moyen de commander » en direct.
 */
#[Route('/admin/liens')]
final class LinksController extends AbstractController
{
    /** Préfixe des refus du métier → champ en cause. */
    private const FIELDS = [
        'Commande en ligne' => 'order', 'Itinéraire' => 'directions', 'Avis Google' => 'reviews', 'Groupe WhatsApp' => 'whatsapp',
        'Téléphone' => 'phone', 'Courriel' => 'email', 'Le directeur' => 'director',
    ];

    public function __construct(
        private readonly SiteSettingsStoreInterface $store,
        private readonly MenuPdfStoreInterface $menuPdf,
    ) {}

    #[Route('', name: 'admin_links', methods: ['GET'])]
    public function edit(): Response
    {
        $s = $this->store->load();

        return $this->page([
            'phone' => $s->phone, 'phone_active' => $s->phoneActive, 'email' => $s->email, 'email_active' => $s->emailActive,
            'director' => $s->publicationDirector,
            'order_url' => $s->orderUrl, 'order_active' => $s->orderActive,
            'directions_url' => $s->directionsUrl, 'directions_active' => $s->directionsActive,
            'reviews_url' => $s->googleReviewsUrl, 'reviews_active' => $s->googleReviewsActive,
            'whatsapp_url' => $s->whatsappUrl, 'whatsapp_active' => $s->whatsappActive,
            'menu_pdf_active' => $s->menuPdfActive,
            'social' => array_map(static fn (SocialLinkSettings $l) => ['label' => $l->label, 'url' => $l->url, 'icon' => $l->icon, 'active' => $l->active], $s->socialLinks),
        ]);
    }

    #[Route('', name: 'admin_links_save', methods: ['POST'])]
    public function save(Request $request, SaveSiteSettings $save): Response
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $this->redirectToRoute('admin_links');
        }
        $r = $request->request;
        $form = [
            'phone' => $r->getString('phone'), 'phone_active' => $r->getBoolean('phone_active'),
            'email' => $r->getString('email'), 'email_active' => $r->getBoolean('email_active'),
            'director' => $r->getString('director'),
            'order_url' => $r->getString('order_url'), 'order_active' => $r->getBoolean('order_active'),
            'directions_url' => $r->getString('directions_url'), 'directions_active' => $r->getBoolean('directions_active'),
            'reviews_url' => $r->getString('reviews_url'), 'reviews_active' => $r->getBoolean('reviews_active'),
            'whatsapp_url' => $r->getString('whatsapp_url'), 'whatsapp_active' => $r->getBoolean('whatsapp_active'),
            'menu_pdf_active' => $r->getBoolean('menu_pdf_active'),
            'social' => array_values(array_map(static fn ($l) => [
                'label' => (string) ($l['label'] ?? ''), 'url' => (string) ($l['url'] ?? ''),
                'icon' => (string) ($l['icon'] ?? 'autre'), 'active' => (bool) ($l['active'] ?? false),
            ], array_filter($r->all('social'), 'is_array'))),
        ];

        try {
            $save(new SiteSettingsInput(
                $form['phone'], $form['email'], $form['director'],
                $form['order_url'], $form['directions_url'], $form['reviews_url'], $form['whatsapp_url'],
                $form['phone_active'], $form['email_active'], $form['order_active'], $form['directions_active'],
                $form['reviews_active'], $form['whatsapp_active'], $form['menu_pdf_active'], $form['social'],
            ), EmailAddress::fromString($this->getUser()->getUserIdentifier()));
        } catch (SiteSettingsRejected $e) {
            $field = $this->field($e->getMessage(), $form);

            return $this->page($form, [$field => self::hint($field, $e->getMessage(), $form)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->addFlash('toast', 'Liens enregistrés.');

        return $this->redirectToRoute('admin_links');
    }

    /**
     * @param array<string, mixed>  $form
     * @param array<string, string> $errors champ → message
     */
    private function page(array $form, array $errors = [], int $status = Response::HTTP_OK): Response
    {
        return $this->render('admin/links.html.twig', [
            'form' => $form, 'errors' => $errors, 'pdf' => $this->menuPdf->info(),
            'directorMax' => SiteSettings::DIRECTOR_MAX_LENGTH,
        ], new Response(status: $status));
    }

    /**
     * Mauvais domaine : dire quoi copier, et d'où (le message du métier ne
     * nomme que les domaines permis).
     *
     * @param array<string, mixed> $form
     */
    private static function hint(string $field, string $message, array $form): string
    {
        if (!str_contains($message, 'doit mener à')) {
            return $message;
        }
        $icon = str_starts_with($field, 'social_') ? ($form['social'][(int) substr($field, 7)]['icon'] ?? '') : '';

        return match (true) {
            $field === 'reviews' => 'Ce lien ne mène pas à Google. Copiez le lien « Partager le formulaire d’avis » depuis votre fiche Google.',
            $field === 'directions' => 'Ce lien ne mène pas à Google Maps. Copiez le lien « Partager » de votre fiche dans Google Maps.',
            $field === 'whatsapp' => 'Ce lien ne mène pas à un groupe WhatsApp. Copiez le lien d’invitation du groupe (chat.whatsapp.com/…).',
            $icon === 'instagram' => 'Ce lien ne mène pas à Instagram. Copiez l’adresse de votre page Instagram depuis la barre d’adresse.',
            $icon === 'facebook' => 'Ce lien ne mène pas à Facebook. Copiez l’adresse de votre page Facebook depuis la barre d’adresse.',
            default => $message,
        };
    }

    /** @param array<string, mixed> $form */
    private function field(string $message, array $form): string
    {
        foreach (self::FIELDS as $prefix => $field) {
            if (str_starts_with($message, $prefix)) {
                return $field;
            }
        }
        foreach ($form['social'] as $i => $link) {
            if (trim($link['label']) !== '' && str_starts_with($message, trim($link['label']))) {
                return 'social_' . $i;
            }
        }

        return 'form';
    }
}
