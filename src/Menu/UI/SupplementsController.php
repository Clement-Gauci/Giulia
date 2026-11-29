<?php

namespace App\Menu\UI;

use App\Access\Domain\EmailAddress;
use App\Menu\Application\SaveSupplements;
use App\Menu\Application\SupplementInput;
use App\Menu\Domain\SupplementLine;
use App\Menu\Domain\SupplementsRejected;
use App\Menu\Domain\SupplementStoreInterface;
use App\Shared\Domain\Money;
use App\Shared\UI\PriceInput;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Suppléments (CNT-07) : liste éditable enregistrée d'un bloc. Sans
 * JavaScript, une ligne vide en bas sert à ajouter et vider une ligne la
 * retire ; admin.js ajoute « Ajouter un supplément », le retrait annulable
 * et le tri (souris, doigt, clavier).
 */
#[Route('/admin/supplements')]
final class SupplementsController extends AbstractController
{
    public function __construct(private readonly SupplementStoreInterface $store) {}

    #[Route('', name: 'admin_supplements', methods: ['GET'])]
    public function edit(): Response
    {
        $rows = array_map(static fn (SupplementLine $l) => [
            'name' => $l->name, 'price' => Money::fromCents($l->priceCents)->amount(), 'detail' => implode(' · ', $l->items), // écran CNT-07 : texte « a · b » en attendant la saisie en liste
        ], $this->store->lines());

        return $this->page($rows);
    }

    #[Route('', name: 'admin_supplements_save', methods: ['POST'])]
    public function save(Request $request, SaveSupplements $save): Response
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $this->redirectToRoute('admin_supplements');
        }
        $rows = [];
        foreach ($request->request->all('supp') as $row) {
            $row = ['name' => trim((string) ($row['name'] ?? '')), 'price' => trim((string) ($row['price'] ?? '')), 'detail' => trim((string) ($row['detail'] ?? ''))];
            if ($row['name'] !== '' || $row['price'] !== '' || $row['detail'] !== '') {
                $rows[] = $row; // une ligne entièrement vide est ignorée (ajout non rempli, retrait sans JavaScript)
            }
        }

        $errors = [];
        $lines = [];
        foreach ($rows as $i => $row) {
            if ($row['name'] === '') {
                $errors[$i]['name'] = 'Saisissez le nom du supplément.';
            }
            $cents = PriceInput::cents($row['price']);
            if ($cents === null) {
                $errors[$i]['price'] = 'Saisissez un prix, par exemple 2,50.';
            }
            if (!isset($errors[$i])) {
                $items = array_values(array_filter(array_map('trim', explode('·', $row['detail'])), static fn (string $s): bool => $s !== ''));
                $lines[] = new SupplementInput($row['name'], $cents, $items);
            }
        }
        $general = null;
        if ($errors === []) {
            try {
                $save($lines, EmailAddress::fromString($this->getUser()->getUserIdentifier()));
            } catch (SupplementsRejected $e) {
                $general = $e->getMessage();
            }
        }
        if ($errors !== [] || $general !== null) {
            return $this->page($rows, $errors, $general, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->addFlash('toast', 'Suppléments enregistrés.');

        return $this->redirectToRoute('admin_supplements');
    }

    /**
     * @param list<array{name: string, price: string, detail: string}> $rows
     * @param array<int, array<string, string>>                       $errors
     */
    private function page(array $rows, array $errors = [], ?string $general = null, int $status = Response::HTTP_OK): Response
    {
        return $this->render('admin/supplements.html.twig', [
            'rows' => $rows, 'errors' => $errors, 'general' => $general, 'max' => SaveSupplements::MAX_SUPPLEMENTS,
        ], new Response(status: $status));
    }
}
