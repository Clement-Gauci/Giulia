<?php

namespace App\Opening\UI;

use App\Access\Domain\EmailAddress;
use App\Opening\Application\SaveWeeklySchedule;
use App\Opening\Application\WeeklyScheduleInput;
use App\Opening\Domain\ScheduleRejected;
use App\Opening\Domain\ScheduleRules;
use App\Opening\Domain\ScheduleStoreInterface;
use App\Shared\Application\SaveHoursNote;
use App\Shared\Domain\HoursNote;
use App\Shared\Domain\HoursNoteRejected;
use App\Shared\Domain\HoursNoteStoreInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Horaires (CNT-03) : la semaine et la note sous les horaires, enregistrées
 * d'un bloc. Sans JavaScript, chaque jour montre ses champs d'heure ;
 * admin.js dessine la frise par-dessus (glisser, étirer, clavier, « Appliquer
 * à… ») et demande le récapitulatif au serveur, qui le calcule comme le site.
 */
#[Route('/admin/horaires')]
final class HoursController extends AbstractController
{
    public function __construct(
        private readonly HoursView $view,
        private readonly ScheduleStoreInterface $schedules,
        private readonly HoursNoteStoreInterface $notes,
    ) {}

    #[Route('', name: 'admin_hours', methods: ['GET'])]
    public function edit(): Response
    {
        $note = $this->notes->load();

        return $this->page($this->view->days($this->schedules->load()), ['text' => $note->text, 'active' => $note->active]);
    }

    #[Route('', name: 'admin_hours_save', methods: ['POST'])]
    public function save(Request $request, SaveWeeklySchedule $saveSchedule, SaveHoursNote $saveNote): Response
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $this->redirectToRoute('admin_hours');
        }
        $days = $this->view->read($request->request->all('days'));
        $note = ['text' => $request->request->getString('note'), 'active' => $request->request->getBoolean('note_active')];

        // Tout est vérifié avant d'enregistrer : rien ne part à moitié.
        $errors = $this->view->errors($days);
        $noteError = self::noteError($note['text'], $note['active']);
        if ($errors === []) {
            try {
                ScheduleRules::build($this->view->input($days));
            } catch (ScheduleRejected $e) {
                $errors[0] = ['message' => $e->getMessage(), 'slot' => null];
            }
        }
        if ($errors !== [] || $noteError !== null) {
            return $this->page($days, $note, $errors, $noteError, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $by = EmailAddress::fromString($this->getUser()->getUserIdentifier());
        $saveSchedule(new WeeklyScheduleInput($this->view->input($days)), $by);
        $saveNote($note['text'], $note['active'], $by);
        $this->addFlash('toast', 'Horaires enregistrés. Le site est à jour.');

        return $this->redirectToRoute('admin_hours');
    }

    /** Récapitulatif « tel qu'affiché sur le site » de la saisie en cours (non enregistrée). */
    #[Route('/apercu', name: 'admin_hours_preview', methods: ['POST'])]
    public function preview(Request $request): JsonResponse
    {
        $days = $this->view->read($request->request->all('days'));
        if ($this->view->errors($days) !== []) {
            return new JsonResponse(['html' => null]);
        }
        try {
            $schedule = ScheduleRules::build($this->view->input($days));
        } catch (ScheduleRejected) {
            return new JsonResponse(['html' => null]);
        }

        return new JsonResponse(['html' => $this->renderView('admin/_hours_recap.html.twig', ['recap' => $this->view->recap($schedule)])]);
    }

    /**
     * @param list<array<string, mixed>>                     $days
     * @param array{text: string, active: bool}              $note
     * @param array<int, array{message: string, slot: ?int}> $errors
     */
    private function page(array $days, array $note, array $errors = [], ?string $noteError = null, int $status = Response::HTTP_OK): Response
    {
        $recap = null;
        if ($errors === []) {
            try {
                $recap = $this->view->recap(ScheduleRules::build($this->view->input($days)));
            } catch (ScheduleRejected) {
            }
        }
        $recap ??= $this->view->recap($this->schedules->load());

        return $this->render('admin/hours.html.twig', [
            'days' => $this->view->withBlocks($days),
            'note' => $note,
            'errors' => $errors,
            'noteError' => $noteError,
            'notePreview' => $this->notes->load()->text,
            'recap' => $recap,
            'maxSlots' => ScheduleRules::MAX_SLOTS_PER_DAY,
        ], new Response(status: $status));
    }

    /** « Texte trop long : 334 caractères pour 300 au plus. Raccourcissez-le de 34 caractères. » */
    private static function noteError(string $text, bool $active): ?string
    {
        $length = mb_strlen(trim($text));
        if ($length > HoursNote::MAX_LENGTH) {
            return sprintf('Texte trop long : %d caractères pour %d au plus. Raccourcissez-le de %d caractères.', $length, HoursNote::MAX_LENGTH, $length - HoursNote::MAX_LENGTH);
        }
        try {
            new HoursNote($text, $active);
        } catch (HoursNoteRejected $e) {
            return $e->getMessage();
        }

        return null;
    }
}
