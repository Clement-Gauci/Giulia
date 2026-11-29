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
            return $this->page($form, [$this->field($e->getMessage(), $form) => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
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
