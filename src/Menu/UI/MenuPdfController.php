<?php

namespace App\Menu\UI;

use App\Access\Domain\EmailAddress;
use App\Menu\Application\ReplaceMenuPdf;
use App\Menu\Domain\MenuPdfRejected;
use App\Menu\Domain\MenuPdfStoreInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Carte PDF (CNT-06) : la carte à télécharger, remplacée à la même adresse.
 * Sans JavaScript, un envoi classique ; admin.js ajoute la barre de
 * progression et l'envoi dès le choix du fichier.
 */
#[Route('/admin/carte-pdf')]
final class MenuPdfController extends AbstractController
{
    public function __construct(private readonly MenuPdfStoreInterface $pdfs) {}

    #[Route('', name: 'admin_menu_pdf', methods: ['GET'])]
    public function index(): Response
    {
        return $this->page();
    }

    #[Route('/remplacer', name: 'admin_menu_pdf_replace', methods: ['POST'])]
    public function replace(Request $request, ReplaceMenuPdf $replace): Response
    {
        // Envoi plus lourd que post_max_size : PHP vide le formulaire entier.
        if ($request->request->count() === 0 && (int) $request->server->get('CONTENT_LENGTH') > 0) {
            return $this->page(['error' => 'Le PDF dépasse 10 Mo. Réduisez-le (export « taille réduite ») puis renvoyez-le.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $this->redirectToRoute('admin_menu_pdf');
        }
        $file = $request->files->get('pdf');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            $tooLarge = $file instanceof UploadedFile && in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true);

            return $this->page(['error' => $tooLarge
                ? 'Le PDF dépasse 10 Mo. Réduisez-le (export « taille réduite ») puis renvoyez-le.'
                : 'Choisissez un fichier PDF. Aucun fichier n’a été reçu.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $replace($file->getPathname(), EmailAddress::fromString($this->getUser()->getUserIdentifier()), $file->getClientOriginalName());
        } catch (MenuPdfRejected $e) {
            return $this->page(['error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->addFlash('toast', 'Nouvelle carte en ligne.');

        return $this->redirectToRoute('admin_menu_pdf');
    }

    /** @param array<string, mixed> $context */
    private function page(array $context = [], int $status = Response::HTTP_OK): Response
    {
        if (isset($context['error'])) {
            // « Titre. Détail… » : le titre en gras, le détail dessous, comme sur la maquette.
            [$title, $desc] = array_pad(explode('. ', (string) $context['error'], 2), 2, '');
            $context['error'] = ['title' => rtrim($title, '.') . '.', 'desc' => $desc];
        }

        return $this->render('admin/menu_pdf.html.twig', ['pdf' => $this->pdfs->info(), 'max' => ReplaceMenuPdf::MAX_BYTES] + $context, new Response(status: $status));
    }
}
