<?php

namespace App\Shared\UI;

use App\Access\Domain\EmailAddress;
use App\Shared\Application\AnnouncementInput;
use App\Shared\Application\SaveAnnouncement;
use App\Shared\Domain\AnnouncementRejected;
use App\Shared\Domain\AnnouncementStoreInterface;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Month;
use App\Shared\Domain\Weekday;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Annonce de l'accueil (CNT-05) : un seul message, activé ou non, programmé
 * ou non. Formulaire classique (fonctionne sans JavaScript) ; admin.js ajoute
 * la barre « Modifications non enregistrées », les compteurs et l'aperçu.
 */
final class AnnouncementController extends AbstractController
{
    public function __construct(
        private readonly AnnouncementStoreInterface $store,
        private readonly Clock $clock,
    ) {}

    #[Route('/admin/annonce', name: 'admin_announcement', methods: ['GET'])]
    public function edit(): Response
    {
        $current = $this->store->current();

        return $this->page([
            'active' => $current?->active ?? false,
            'title' => $current?->title ?? '',
            'text' => $current?->text ?? '',
            'from' => $current?->from?->format('Y-m-d') ?? '',
            'until' => $current?->until?->format('Y-m-d') ?? '',
            'scheduled' => $current?->from !== null || $current?->until !== null,
        ]);
    }

    #[Route('/admin/annonce', name: 'admin_announcement_save', methods: ['POST'])]
    public function save(Request $request, SaveAnnouncement $save): Response
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $this->redirectToRoute('admin_announcement');
        }
        $scheduled = $request->request->getBoolean('scheduled');
        $form = [
            'active' => $request->request->getBoolean('active'),
            'title' => $request->request->getString('title'),
            'text' => $request->request->getString('text'),
            'from' => $scheduled ? $request->request->getString('from') : '',
            'until' => $scheduled ? $request->request->getString('until') : '',
            'scheduled' => $scheduled,
        ];
        $from = self::date($form['from']);
        $until = self::date($form['until']);
        if ($scheduled && (($form['from'] !== '' && $from === null) || ($form['until'] !== '' && $until === null))) {
            return $this->page($form, 'Date invalide.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $save(new AnnouncementInput($form['active'], $form['title'], $form['text'], $from, $until), EmailAddress::fromString($this->getUser()->getUserIdentifier()));
        } catch (AnnouncementRejected $e) {
            return $this->page($form, $e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->addFlash('toast', 'Annonce enregistrée.');

        return $this->redirectToRoute('admin_announcement');
    }

    /** @param array<string, mixed> $form */
    private function page(array $form, ?string $error = null, int $status = Response::HTTP_OK): Response
    {
        return $this->render('admin/announcement.html.twig', [
            'form' => $form,
            'error' => $error,
            'state' => $this->state($form),
        ], new Response(status: $status));
    }

    /**
     * Pastille et phrases d'état : « En ligne », « Programmée · 1er – 31 déc. », « Inactive ».
     *
     * @param array<string, mixed> $form
     *
     * @return array{badge: string, tone: string, help: string, preview: string}
     */
    private function state(array $form): array
    {
        $today = $this->clock->now()->format('Y-m-d');
        $from = self::date((string) $form['from']);
        $until = self::date((string) $form['until']);
        $window = $from !== null || $until !== null;
        $range = match (true) {
            $from !== null && $until !== null => sprintf('du %s au %s', self::dayMonth($from, $until->format('Y-m') !== $from->format('Y-m')), self::dayMonth($until, true)),
            $from !== null => 'à partir du ' . self::dayMonth($from, true),
            $until !== null => 'jusqu’au ' . self::dayMonth($until, true),
            default => '',
        };

        if (!$form['active']) {
            return ['badge' => 'Inactive', 'tone' => '', 'help' => 'Désactivée : rien ne s’affiche en haut du site.', 'preview' => 'Aucune annonce : le haut du site reste vide.'];
        }
        if ($until !== null && $until->format('Y-m-d') < $today) {
            return ['badge' => 'Terminée', 'tone' => '', 'help' => 'Activée, mais sa période est terminée : rien ne s’affiche.', 'preview' => 'Période terminée : le haut du site reste vide.'];
        }
        if ($from !== null && $from->format('Y-m-d') > $today) {
            return [
                'badge' => 'Programmée · ' . self::shortRange($from, $until), 'tone' => 'brand',
                'help' => 'Activée : elle s’affichera ' . $range . '.', 'preview' => 'En haut du site, ' . $range,
            ];
        }

        return [
            'badge' => 'En ligne', 'tone' => 'success',
            'help' => 'Activée : elle est affichée sur le site' . ($window ? ' ' . $range : '') . '.',
            'preview' => $window ? 'En haut du site, ' . $range : 'En haut de toutes les pages du site',
        ];
    }

    /** « 1er – 31 déc. », « 20 déc. – 3 janv. » */
    private static function shortRange(\DateTimeImmutable $from, ?\DateTimeImmutable $until): string
    {
        $months = [1 => 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
        $day = static fn (\DateTimeImmutable $d) => $d->format('j') === '1' ? '1er' : $d->format('j');
        if ($until === null) {
            return 'dès le ' . $day($from) . ' ' . $months[(int) $from->format('n')];
        }
        $sameMonth = $from->format('Y-m') === $until->format('Y-m');

        return $day($from) . ($sameMonth ? '' : ' ' . $months[(int) $from->format('n')]) . ' – ' . $day($until) . ' ' . $months[(int) $until->format('n')];
    }

    /** « mardi 1er décembre » (le mois seulement si demandé). */
    private static function dayMonth(\DateTimeImmutable $d, bool $withMonth): string
    {
        return mb_strtolower(Weekday::fromDate($d)->label()) . ' ' . ($d->format('j') === '1' ? '1er' : $d->format('j')) . ($withMonth ? ' ' . Month::fromDate($d)->label() : '');
    }

    private static function date(string $value): ?\DateTimeImmutable
    {
        if ($value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Europe/Paris'));

        return $date === false || $date->format('Y-m-d') !== $value ? null : $date;
    }
}
