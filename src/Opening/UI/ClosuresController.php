<?php

namespace App\Opening\UI;

use App\Access\Domain\EmailAddress;
use App\Opening\Application\ClosureInput;
use App\Opening\Application\DeleteClosure;
use App\Opening\Application\DeleteSpecialDay;
use App\Opening\Application\SaveClosure;
use App\Opening\Application\SaveSpecialDay;
use App\Opening\Application\SpecialDayInput;
use App\Opening\Domain\Closure;
use App\Opening\Domain\ClosureNotFound;
use App\Opening\Domain\ClosureOverlaps;
use App\Opening\Domain\ClosurePeriodHasSpecialDay;
use App\Opening\Domain\ClosureRejected;
use App\Opening\Domain\ClosureStoreInterface;
use App\Opening\Domain\ScheduleRules;
use App\Opening\Domain\SpecialDay;
use App\Opening\Domain\SpecialDayNotFound;
use App\Opening\Domain\SpecialDayRejected;
use App\Opening\Domain\SpecialDayStoreInterface;
use App\Opening\Domain\TimeRange;
use App\Shared\Domain\CalendarDay;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Fermetures et jours spéciaux (CNT-04 v2). Un « jour » est soit fermé
 * (Closure), soit aux horaires spéciaux (SpecialDay, 1 à 4 créneaux qui
 * remplacent l'horaire habituel). Rendu côté serveur, sans JavaScript
 * obligatoire : la fenêtre d'ajout ou de modification, le choix du type
 * (?type=) et la confirmation de suppression ont chacun leur adresse ;
 * admin.js bascule le type sur place, tient à jour la frise et l'aperçu.
 */
#[Route('/admin/fermetures')]
final class ClosuresController extends AbstractController
{
    public const MAX_SLOTS = ScheduleRules::MAX_SLOTS_PER_DAY;

    public function __construct(
        private readonly ClosuresView $view,
        private readonly ClosureStoreInterface $closures,
        private readonly SpecialDayStoreInterface $specialDays,
    ) {}

    #[Route('', name: 'admin_closures', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->page($request);
    }

    #[Route('/nouvelle', name: 'admin_closure_new', methods: ['GET'])]
    public function new(Request $request): Response
    {
        return $this->page($request, ['form' => self::blank(null, null, self::kind($request, 'closed'))]);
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
            'id' => $id, 'origin' => 'closed', 'kind' => self::kind($request, 'closed'),
            'from' => $closure->from->format('Y-m-d'), 'until' => $closure->until->format('Y-m-d'), 'reason' => (string) $closure->reason,
            'slots' => [['18:00', '22:00']],
        ]]);
    }

    #[Route('/jour/{id<\d+>}/modifier', name: 'admin_special_day_edit', methods: ['GET'])]
    public function editSpecial(Request $request, int $id): Response
    {
        $day = $this->specialDays->find($id);
        if ($day === null) {
            $this->addFlash('toast', 'Ce jour spécial n’existe plus.');

            return $this->redirectToRoute('admin_closures');
        }

        return $this->page($request, ['form' => [
            'id' => $id, 'origin' => 'special', 'kind' => self::kind($request, 'special'),
            'from' => $day->from->format('Y-m-d'), 'until' => $day->until->format('Y-m-d'), 'reason' => (string) (property_exists($day, 'reason') ? $day->reason : ''),
            'slots' => array_map(static fn (TimeRange $r) => [self::hm($r->openMinute()), self::hm($r->closeMinute())], $day->ranges),
        ]]);
    }

    #[Route('/enregistrer', name: 'admin_closure_save', methods: ['POST'])]
    public function save(Request $request, SaveClosure $saveClosure, SaveSpecialDay $saveSpecial): Response
    {
        $r = $request->request;
        $origin = in_array($r->getString('origin'), ['closed', 'special'], true) ? $r->getString('origin') : null;
        $slots = [];
        foreach ($r->all('slots') as $slot) {
            $from = trim((string) ($slot['from'] ?? ''));
            $to = trim((string) ($slot['to'] ?? ''));
            if ($from !== '' || $to !== '') {
                $slots[] = [$from, $to];
            }
        }
        $form = [
            'id' => ctype_digit($r->getString('id')) && $origin !== null ? (int) $r->getString('id') : null,
            'origin' => $origin,
            'kind' => $r->getString('kind') === 'special' ? 'special' : 'closed',
            'from' => $r->getString('from'),
            'until' => $r->getString('until'),
            'reason' => $r->getString('reason'),
            'slots' => array_slice($slots, 0, self::MAX_SLOTS) ?: [['', '']],
        ];
        if (!$this->isCsrfTokenValid('submit', $r->getString('_token'))) {
            return $this->redirectToRoute('admin_closures');
        }

        $from = self::date($form['from']);
        $until = self::date($form['until']);
        if ($from === null || $until === null) {
            return $this->refuse($request, $form, ['error' => 'Indiquez les deux dates.', 'invalid' => $from === null ? 'from' : 'until']);
        }
        $by = EmailAddress::fromString($this->getUser()->getUserIdentifier());
        $changing = $form['origin'] !== null && $form['origin'] !== $form['kind'];

        // Chevauchement de dates : alerte à deux niveaux qui nomme l'autre jour.
        if (($other = $this->overlapping($from, $until, $form)) !== null) {
            return $this->refuse($request, $form, self::overlapError($other, $form['kind'], $this->view->label($other)));
        }

        if ($form['kind'] === 'special') {
            $slotErrors = self::slotErrors($slots);
            if ($slots === []) {
                return $this->refuse($request, $form, ['error' => 'Ajoutez au moins un créneau, ou choisissez « Fermé ».']);
            }
            if ($slotErrors !== []) {
                $n = count($slotErrors);

                return $this->refuse($request, $form, [
                    'error' => sprintf('%d %s à corriger.', $n, $n > 1 ? 'créneaux' : 'créneau'),
                    'errorDesc' => 'Le jour spécial n’est pas enregistré.', 'slotErrors' => $slotErrors,
                ]);
            }
        }

        try {
            if ($changing) {
                $this->changeKind($form, $from, $until, $by);
            } elseif ($form['kind'] === 'special') {
                $saveSpecial(self::specialInput($form['id'], $from, $until, $slots, $form['reason']), $by);
            } else {
                $saveClosure(new ClosureInput($form['id'], $from, $until, $form['reason']), $by);
            }
        } catch (ClosureNotFound|SpecialDayNotFound $e) {
            $this->addFlash('toast', $e->getMessage());

            return $this->redirectToRoute('admin_closures');
        } catch (ClosureOverlaps $e) {
            return $this->refuse($request, $form, self::overlapError($e->existing, 'closed', $this->view->label($e->existing), str_contains($e->getMessage(), 'touche')));
        } catch (ClosurePeriodHasSpecialDay $e) {
            return $this->refuse($request, $form, self::overlapError($e->existing, 'closed', $this->view->label($e->existing)));
        } catch (ClosureRejected|SpecialDayRejected $e) {
            return $this->refuse($request, $form, ['error' => $e->getMessage(), 'invalid' => str_contains(get_class($e), 'Period') || str_contains(get_class($e), 'Past') ? 'until' : null]);
        }

        $period = (new Closure(null, $from, $until))->periodLabel();
        $this->addFlash('toast', $form['kind'] === 'special'
            ? sprintf('%s : %s.', $form['id'] === null ? 'Jour spécial ajouté' : 'Jour spécial modifié', $period)
            : sprintf('%s : %s.', $form['id'] === null ? 'Fermeture ajoutée' : 'Fermeture modifiée', $period));

        return $this->redirectToRoute('admin_closures');
    }

    #[Route('/{id<\d+>}/supprimer', name: 'admin_closure_delete_confirm', methods: ['GET'])]
    public function confirmDelete(Request $request, int $id): Response
    {
        $closure = $this->closures->find($id);
        if ($closure === null) {
            return $this->redirectToRoute('admin_closures');
        }

        return $this->page($request, ['delete' => ['id' => $id, 'kind' => 'closed', 'period' => $closure->periodLabel()]]);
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

    #[Route('/jour/{id<\d+>}/supprimer', name: 'admin_special_day_delete_confirm', methods: ['GET'])]
    public function confirmDeleteSpecial(Request $request, int $id): Response
    {
        $day = $this->specialDays->find($id);
        if ($day === null) {
            return $this->redirectToRoute('admin_closures');
        }

        return $this->page($request, ['delete' => ['id' => $id, 'kind' => 'special', 'period' => $day->periodLabel()]]);
    }

    #[Route('/jour/{id<\d+>}/supprimer', name: 'admin_special_day_delete', methods: ['POST'])]
    public function deleteSpecial(Request $request, int $id, DeleteSpecialDay $delete): Response
    {
        if ($this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            $day = $this->specialDays->find($id);
            try {
                $delete($id, EmailAddress::fromString($this->getUser()->getUserIdentifier()));
                $this->addFlash('toast', sprintf('Jour spécial supprimé : %s.', $day?->periodLabel() ?? ''));
            } catch (SpecialDayNotFound $e) {
                $this->addFlash('toast', $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_closures');
    }

    /**
     * Aperçu en direct : « En congés · réouverture le … » ou « Horaires
     * exceptionnels · jeu. 24 déc. : 12h – 14h · 18h – 22h » (format du site).
     */
    #[Route('/apercu', name: 'admin_closure_preview', methods: ['GET'])]
    public function preview(Request $request): JsonResponse
    {
        $q = $request->query;
        $slots = array_values(array_filter(array_map(static fn ($s) => explode('-', (string) $s, 2), $q->all('c')), static fn ($s) => count($s) === 2));

        return new JsonResponse(['label' => $this->previewLabel($q->getString('type') === 'special' ? 'special' : 'closed', $q->getString('du'), $q->getString('au'), $slots)]);
    }

    /** @param array<string, mixed> $context */
    private function page(Request $request, array $context = [], int $status = Response::HTTP_OK): Response
    {
        if (isset($context['form'])) {
            $f = $context['form'];
            $context['preview'] ??= $this->previewLabel($f['kind'], (string) $f['from'], (string) $f['until'], $f['slots']);
            $context['track'] = self::track($f['slots'], array_keys($context['slotErrors'] ?? []));
        }

        return $this->render('admin/closures.html.twig', $this->view->lists() + $context + [
            'maxSlots' => self::MAX_SLOTS,
            // Motif d'un jour spécial : affiché seulement quand le métier le garde.
            'specialReason' => property_exists(SpecialDayInput::class, 'reason'),
        ], new Response(status: $status));
    }

    /**
     * @param array<string, mixed> $form
     * @param array<string, mixed> $error error, errorDesc, invalid, slotErrors, hidePreview
     */
    private function refuse(Request $request, array $form, array $error): Response
    {
        return $this->page($request, ['form' => $form] + array_filter($error, static fn ($v) => $v !== null), Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** @param list<array{string, string}> $slots */
    private function previewLabel(string $kind, string $from, string $until, array $slots): string
    {
        $fromDate = self::date($from);
        $untilDate = self::date($until);
        if ($kind === 'closed') {
            return $untilDate === null ? 'En congés' : $this->view->preview($untilDate);
        }
        $ranges = [];
        foreach ($slots as [$open, $close]) {
            $o = self::minutes($open);
            $c = self::minutes($close);
            $c = $c === 0 ? 1440 : $c;
            if ($o !== null && $c !== null && $c > $o) {
                $ranges[] = TimeRange::fromMinutes($o, $c);
            }
        }
        if ($fromDate === null || $ranges === []) {
            return 'Horaires exceptionnels';
        }
        usort($ranges, static fn (TimeRange $a, TimeRange $b) => $a->openMinute() <=> $b->openMinute());

        return $this->view->specialPreview($fromDate, $untilDate ?? $fromDate, $ranges);
    }

    /**
     * L'autre jour (fermé ou spécial) dont les dates chevauchent la saisie,
     * hors le jour modifié lui-même.
     *
     * @param array<string, mixed> $form
     */
    private function overlapping(\DateTimeImmutable $from, \DateTimeImmutable $until, array $form): Closure|SpecialDay|null
    {
        foreach ([...$this->closures->all(), ...$this->specialDays->all()] as $other) {
            $self = $form['id'] !== null && $other->id === $form['id'] && ($other instanceof SpecialDay ? 'special' : 'closed') === $form['origin'];
            // Dates comparées en jours calendaires de Paris (CalendarDay) : une
            // date relue en base peut porter un autre fuseau que la saisie.
            if (!$self && CalendarDay::key($other->from) <= CalendarDay::key($until) && CalendarDay::key($from) <= CalendarDay::key($other->until)) {
                return $other;
            }
        }

        return null;
    }

    /** @return array<string, mixed> « Ces dates chevauchent une fermeture. » + quoi faire */
    private static function overlapError(Closure|SpecialDay $other, string $kind, string $label, bool $adjacent = false): array
    {
        if ($other instanceof SpecialDay) {
            return ['error' => 'Ces dates chevauchent un jour spécial.', 'errorDesc' => sprintf('%s a déjà des horaires spéciaux. Modifiez ce jour, ou choisissez d’autres dates.', $label), 'invalid' => 'dates', 'hidePreview' => true];
        }
        if ($kind === 'closed') {
            // Fermeture contre fermeture : message validé en recette CNT-04 v1.
            return [
                'error' => $adjacent ? 'Ces dates touchent une autre fermeture.' : 'Ces dates chevauchent une autre fermeture.',
                'errorDesc' => sprintf('%s est déjà prévue. %s', $label, $adjacent ? 'Prolongez-la plutôt.' : 'Modifiez-la plutôt.'),
                'invalid' => 'dates', 'hidePreview' => true,
            ];
        }

        return ['error' => 'Ces dates chevauchent une fermeture.', 'errorDesc' => sprintf('%s est déjà fermé. Modifiez cette fermeture, ou choisissez d’autres dates.', $label), 'invalid' => 'dates', 'hidePreview' => true];
    }

    /**
     * Messages de l'écran, créneau par créneau (le métier revérifie).
     *
     * @param list<array{string, string}> $slots
     *
     * @return array<int, string>
     */
    private static function slotErrors(array $slots): array
    {
        $errors = [];
        $ok = [];
        foreach ($slots as $i => [$open, $close]) {
            $o = self::minutes($open);
            $c = self::minutes($close);
            if ($o === null || $c === null) {
                $errors[$i] = 'Indiquez l’ouverture et la fermeture, au format 18:00.';
                continue;
            }
            $c = $c === 0 ? 1440 : $c;
            if ($c <= $o) {
                $errors[$i] = 'L’heure de fermeture doit être après l’ouverture (pas de passage après minuit).';
                continue;
            }
            if ($c - $o < ScheduleRules::MIN_SLOT_MINUTES) {
                $errors[$i] = sprintf('Un créneau dure au moins %d minutes.', ScheduleRules::MIN_SLOT_MINUTES);
                continue;
            }
            foreach ($ok as [$po, $pc]) {
                if ($o < $pc && $po < $c) {
                    $errors[$i] = sprintf('Ce créneau chevauche le précédent (%s – %s).', self::hm($po), self::hm($pc));
                    continue 2;
                }
            }
            $ok[] = [$o, $c];
        }

        return $errors;
    }

    /**
     * Frise d'aperçu (lecture seule) : blocs en % de la journée.
     *
     * @param list<array{string, string}> $slots
     * @param list<int>                   $invalid
     *
     * @return list<array{left: float, width: float, error: bool}>
     */
    private static function track(array $slots, array $invalid = []): array
    {
        $blocks = [];
        foreach ($slots as $i => [$open, $close]) {
            $o = self::minutes($open);
            $c = self::minutes($close);
            $c = $c === 0 ? 1440 : $c;
            if ($o !== null && $c !== null && $c > $o) {
                $blocks[] = ['left' => round($o / 14.4, 3), 'width' => round(($c - $o) / 14.4, 3), 'error' => in_array($i, $invalid, true)];
            }
        }

        return $blocks;
    }

    /**
     * Changer le type d'un jour existant (« fermé le 25 » qui devient « ouvert
     * le soir ») : services atomiques du métier, jamais supprimer puis recréer
     * à la main (un échec laisserait un trou dans le calendrier).
     *
     * @param array<string, mixed> $form
     */
    private function changeKind(array $form, \DateTimeImmutable $from, \DateTimeImmutable $until, EmailAddress $by): void
    {
        // À brancher sur ChangeClosureToSpecialDay / ChangeSpecialDayToClosure
        // (giulia-public-website, transaction avec retour arrière) dès leur arrivée.
        throw new SpecialDayRejected('Changer le type d’un jour arrive bientôt : pour l’instant, supprimez ce jour puis ajoutez-le de nouveau.');
    }

    /** @param list<array{string, string}> $slots */
    private static function specialInput(?int $id, \DateTimeImmutable $from, \DateTimeImmutable $until, array $slots, string $reason): SpecialDayInput
    {
        // Le motif des jours spéciaux arrive avec le métier (reason ≤ 120).
        return property_exists(SpecialDayInput::class, 'reason')
            ? new SpecialDayInput($id, $from, $until, $slots, reason: $reason)
            : new SpecialDayInput($id, $from, $until, $slots);
    }

    /** @return array<string, mixed> */
    private static function blank(?int $id, ?string $origin, string $kind): array
    {
        return ['id' => $id, 'origin' => $origin, 'kind' => $kind, 'from' => '', 'until' => '', 'reason' => '', 'slots' => [['18:00', '22:00']]];
    }

    private static function kind(Request $request, string $default): string
    {
        return match ($request->query->getString('type')) {
            'special' => 'special',
            'ferme' => 'closed',
            default => $default,
        };
    }

    private static function minutes(string $time): ?int
    {
        return preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($time), $m) === 1 ? (int) $m[1] * 60 + (int) $m[2] : null;
    }

    private static function hm(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute % 1440, 60), $minute % 60);
    }

    private static function date(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Europe/Paris'));

        return $date === false || $date->format('Y-m-d') !== $value ? null : $date;
    }
}
