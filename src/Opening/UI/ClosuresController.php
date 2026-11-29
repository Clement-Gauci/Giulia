<?php

namespace App\Opening\UI;

use App\Access\Domain\EmailAddress;
use App\Opening\Application\ClosureInput;
use App\Opening\Application\DeleteClosure;
use App\Opening\Application\SaveClosure;
use App\Opening\Domain\ClosureNotFound;
use App\Opening\Domain\ClosureOverlaps;
use App\Opening\Domain\ClosureRejected;
use App\Opening\Domain\ClosureStoreInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Fermetures exceptionnelles (CNT-04). Rendu côté serveur, sans JavaScript
 * obligatoire : la petite fenêtre d'ajout ou de modification et la
 * confirmation de suppression ont chacune leur adresse ; admin.js n'ajoute
 * que l'aperçu en direct et la fermeture par Échap.
 */
#[Route('/admin/fermetures')]
final class ClosuresController extends AbstractController
{
    public function __construct(
        private readonly ClosuresView $view,
        private readonly ClosureStoreInterface $closures,
    ) {}

    #[Route('', name: 'admin_closures', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->page($request);
    }

    #[Route('/nouvelle', name: 'admin_closure_new', methods: ['GET'])]
    public function new(Request $request): Response
    {
        return $this->page($request, ['form' => ['id' => null, 'from' => '', 'until' => '', 'reason' => '']]);
    }

    #[Route('/{id<\d+>}/modifier', name: 'admin_closure_edit', methods: ['GET'])]
    public function edit(Request $request, int $id): Response
    {
        $closure = $this->closures->find($id);
        if ($closure === null) {
            $this->addFlash('toast', 'Cette fermeture n’existe plus.');

            return $this->redirectToRoute('admin_closures');
        }

        return $this->page($request, ['form' => [
            'id' => $id, 'from' => $closure->from->format('Y-m-d'), 'until' => $closure->until->format('Y-m-d'), 'reason' => (string) $closure->reason,
        ]]);
    }

    #[Route('/enregistrer', name: 'admin_closure_save', methods: ['POST'])]
    public function save(Request $request, SaveClosure $save): Response
    {
        $form = [
            'id' => ctype_digit($request->request->getString('id')) ? (int) $request->request->getString('id') : null,
            'from' => $request->request->getString('from'),
            'until' => $request->request->getString('until'),
            'reason' => $request->request->getString('reason'),
        ];
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $this->redirectToRoute('admin_closures');
        }

        $from = self::date($form['from']);
        $until = self::date($form['until']);
        if ($from === null || $until === null) {
            return $this->page($request, ['form' => $form, 'error' => 'Indiquez les deux dates.', 'invalid' => $from === null ? 'from' : 'until'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $save(new ClosureInput($form['id'], $from, $until, $form['reason']), EmailAddress::fromString($this->getUser()->getUserIdentifier()));
        } catch (ClosureNotFound $e) {
            $this->addFlash('toast', $e->getMessage());

            return $this->redirectToRoute('admin_closures');
        } catch (ClosureOverlaps $e) {
            // Deux niveaux : ce qui ne va pas, puis quoi faire (spec CNT-04).
            $adjacent = str_contains($e->getMessage(), 'touche');

            return $this->page($request, [
                'form' => $form,
                'error' => $adjacent ? 'Ces dates touchent une autre fermeture.' : 'Ces dates chevauchent une autre fermeture.',
                'errorDesc' => sprintf('%s est déjà prévue. %s', $this->view->label($e->existing), $adjacent ? 'Prolongez-la plutôt.' : 'Modifiez-la plutôt.'),
                'invalid' => 'until',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (ClosureRejected $e) {
            return $this->page($request, [
                'form' => $form,
                'error' => $e->getMessage(),
                'invalid' => $e instanceof ClosureOverlaps || str_contains(get_class($e), 'Period') || str_contains(get_class($e), 'Past') ? 'until' : 'reason',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $period = (new \App\Opening\Domain\Closure(null, $from, $until))->periodLabel();
        $this->addFlash('toast', sprintf('%s : %s.', $form['id'] === null ? 'Fermeture ajoutée' : 'Fermeture modifiée', $period));

        return $this->redirectToRoute('admin_closures');
    }

    #[Route('/{id<\d+>}/supprimer', name: 'admin_closure_delete_confirm', methods: ['GET'])]
    public function confirmDelete(Request $request, int $id): Response
    {
        $closure = $this->closures->find($id);
        if ($closure === null) {
            return $this->redirectToRoute('admin_closures');
        }

        return $this->page($request, ['delete' => ['id' => $id, 'period' => $closure->periodLabel()]]);
    }

    #[Route('/{id<\d+>}/supprimer', name: 'admin_closure_delete', methods: ['POST'])]
    public function delete(Request $request, int $id, DeleteClosure $delete): Response
    {
        if ($this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            $closure = $this->closures->find($id);
            try {
                $delete($id, EmailAddress::fromString($this->getUser()->getUserIdentifier()));
                $this->addFlash('toast', sprintf('Fermeture supprimée : %s.', $closure?->periodLabel() ?? ''));
            } catch (ClosureNotFound $e) {
                $this->addFlash('toast', $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_closures');
    }

    /** Aperçu en direct du formulaire : « En congés · réouverture le … ». */
    #[Route('/apercu', name: 'admin_closure_preview', methods: ['GET'])]
    public function preview(Request $request): JsonResponse
    {
        $until = self::date($request->query->getString('au'));

        return new JsonResponse(['label' => $until === null ? 'En congés' : $this->view->preview($until)]);
    }

    /** @param array<string, mixed> $context */
    private function page(Request $request, array $context = [], int $status = Response::HTTP_OK): Response
    {
        if (isset($context['form'])) {
            $until = self::date((string) $context['form']['until']);
            $context['preview'] = $until === null ? 'En congés' : $this->view->preview($until);
        }

        return $this->render('admin/closures.html.twig', $this->view->lists() + $context, new Response(status: $status));
    }

    private static function date(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Europe/Paris'));

        return $date === false || $date->format('Y-m-d') !== $value ? null : $date;
    }
}
