<?php

namespace App\Access\UI;

use App\Access\Application\AddAccess;
use App\Access\Application\RemoveAccess;
use App\Access\Domain\AccessRejected;
use App\Access\Domain\AccessStoreInterface;
use App\Access\Domain\EmailAddress;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Accès (ACC-04) : les adresses autorisées à se connecter. Sans JavaScript
 * obligatoire ; la confirmation du retrait a sa propre adresse. Retirer une
 * adresse coupe ses sessions aussitôt : le fournisseur d'utilisateurs relit la
 * liste à chaque requête, « Rester connecté » compris.
 */
#[Route('/admin/acces')]
final class AccessController extends AbstractController
{
    public function __construct(private readonly AccessStoreInterface $accesses) {}

    #[Route('', name: 'admin_access', methods: ['GET'])]
    public function index(): Response
    {
        return $this->page();
    }

    #[Route('/ajouter', name: 'admin_access_add', methods: ['POST'])]
    public function add(Request $request, AddAccess $add): Response
    {
        $email = trim($request->request->getString('email'));
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $this->redirectToRoute('admin_access');
        }

        try {
            $added = $add($email, $this->me());
        } catch (AccessRejected $e) {
            return $this->page(['new_email' => $email, 'error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->addFlash('toast', sprintf('%s peut maintenant se connecter.', $added->value));

        return $this->redirectToRoute('admin_access');
    }

    #[Route('/{email}/retirer', name: 'admin_access_remove_confirm', methods: ['GET'], requirements: ['email' => '[^/]+'])]
    public function confirmRemove(string $email): Response
    {
        foreach ($this->accesses->entries() as $entry) {
            if ($entry->email->value === $email && !$entry->email->equals($this->me())) {
                return $this->page(['remove' => $email]);
            }
        }

        return $this->redirectToRoute('admin_access');
    }

    #[Route('/{email}/retirer', name: 'admin_access_remove', methods: ['POST'], requirements: ['email' => '[^/]+'])]
    public function remove(Request $request, string $email, RemoveAccess $remove): Response
    {
        if ($this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            try {
                $remove($email, $this->me());
                $this->addFlash('toast', sprintf('%s ne peut plus se connecter.', $email));
            } catch (AccessRejected $e) {
                $this->addFlash('toast', $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_access');
    }

    private function me(): EmailAddress
    {
        return EmailAddress::fromString($this->getUser()->getUserIdentifier());
    }

    /** @param array<string, mixed> $context */
    private function page(array $context = [], int $status = Response::HTTP_OK): Response
    {
        $me = $this->me();
        $members = [];
        foreach ($this->accesses->entries() as $entry) {
            $members[] = ['email' => $entry->email->value, 'me' => $entry->email->equals($me), 'lastLogin' => $entry->lastLoginAt];
        }
        // L'adresse connectée en tête, comme sur la maquette.
        usort($members, static fn (array $a, array $b) => [$b['me'], $a['email']] <=> [$a['me'], $b['email']]);

        return $this->render('admin/access.html.twig', $context + ['members' => $members, 'new_email' => ''], new Response(status: $status));
    }
}
