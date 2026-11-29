<?php

namespace App\Menu\UI;

use App\Access\Domain\EmailAddress;
use App\Menu\Application\CategoryInput;
use App\Menu\Application\ChangePizzaPhoto;
use App\Menu\Application\DeletePizza;
use App\Menu\Application\PizzaInput;
use App\Menu\Application\ReorderPizzas;
use App\Menu\Application\SaveCategories;
use App\Menu\Application\SavePizza;
use App\Menu\Application\TogglePizza;
use App\Menu\Domain\Allergen;
use App\Menu\Domain\CategoryDetails;
use App\Menu\Domain\CategoryRejected;
use App\Menu\Domain\CategoryStoreInterface;
use App\Menu\Domain\PizzaNotFound;
use App\Menu\Domain\PizzaRejected;
use App\Menu\Domain\PizzaStoreInterface;
use App\Menu\Domain\Tag;
use App\Shared\Domain\Photo\PhotoRejected;
use App\Shared\UI\PriceInput;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pizzas de la carte (CNT-01). Rendu serveur, utilisable sans JavaScript :
 * le tiroir d'édition et la confirmation de suppression ont leur adresse,
 * l'interrupteur « en ligne » est un petit formulaire, la recherche et le
 * filtre un formulaire GET. admin.js ajoute le filtrage en direct,
 * l'interrupteur sans rechargement (avec « Annuler »), le tri par glisser
 * ou au clavier, et la photo réduite et recadrée dans le navigateur.
 */
#[Route('/admin/pizzas')]
final class PizzasController extends AbstractController
{
    public function __construct(
        private readonly PizzasView $view,
        private readonly PizzaStoreInterface $store,
    ) {}

    #[Route('', name: 'admin_pizzas', methods: ['GET'])]
    public function index(Request $request): Response
    {
        return $this->page($request);
    }

    #[Route('/nouvelle', name: 'admin_pizza_new', methods: ['GET'])]
    public function new(Request $request): Response
    {
        return $this->page($request, ['form' => $this->view->blank()]);
    }

    #[Route('/{id<\d+>}/modifier', name: 'admin_pizza_edit', methods: ['GET'])]
    public function edit(Request $request, int $id): Response
    {
        $pizza = $this->store->find($id);
        if ($pizza === null) {
            $this->addFlash('toast', 'Cette pizza n’existe plus.');

            return $this->redirectToRoute('admin_pizzas');
        }

        return $this->page($request, ['form' => $this->view->form($pizza)]);
    }

    #[Route('/enregistrer', name: 'admin_pizza_save', methods: ['POST'])]
    public function save(Request $request, SavePizza $save, TogglePizza $toggle, ChangePizzaPhoto $changePhoto): Response
    {
        // Envoi plus lourd que post_max_size : PHP vide le formulaire entier.
        if ($request->request->count() === 0 && (int) $request->server->get('CONTENT_LENGTH') > 0) {
            $this->addFlash('toast', 'Photo trop lourde : rien n’a été enregistré. Réessayez avec une photo plus petite.');

            return $this->redirectToRoute('admin_pizzas');
        }
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $this->redirectToRoute('admin_pizzas');
        }

        $r = $request->request;
        $id = ctype_digit($r->getString('id')) ? (int) $r->getString('id') : null;
        $existing = $id === null ? null : $this->store->find($id);
        $form = [
            'id' => $id,
            'section' => $r->getInt('section'),
            'name' => $r->getString('name'),
            'price' => trim($r->getString('price')),
            'diameter' => trim($r->getString('diameter')),
            'ingredients' => array_values(array_filter(array_map('strval', $r->all('ingredients')), static fn (string $i) => trim($i) !== '')),
            'tags' => array_values(array_intersect(array_map('strval', $r->all('tags')), array_map(static fn (Tag $t) => $t->value, Tag::cases()))),
            'allergens' => array_values(array_intersect(array_map('strval', $r->all('allergens')), array_map(static fn (Allergen $a) => $a->value, Allergen::cases()))),
            'active' => $r->getBoolean('active'),
            'signature' => $r->getBoolean('signature'),
            'photo' => $existing?->photo,
            'updated' => $existing === null ? null : $this->view->form($existing)['updated'],
        ];
        if ($id !== null && $existing === null) {
            $this->addFlash('toast', 'Cette pizza n’existe plus.');

            return $this->redirectToRoute('admin_pizzas');
        }

        // Champs lus ici (plusieurs erreurs d'un coup), puis les règles du métier.
        $errors = [];
        if (trim($form['name']) === '') {
            $errors['name'] = 'Saisissez le nom de la pizza.';
        }
        $cents = PriceInput::cents($form['price']);
        if ($cents === null) {
            $errors['price'] = 'Saisissez un prix, par exemple 14,50.';
        }
        $diameter = null;
        if ($form['diameter'] !== '') {
            $diameter = ctype_digit($form['diameter']) ? (int) $form['diameter'] : null;
            if ($diameter === null) {
                $errors['diameter'] = 'Saisissez un nombre de centimètres, par exemple 33, ou laissez vide.';
            }
        }
        if ($form['ingredients'] === []) {
            $errors['ingredients'] = 'Ajoutez au moins un ingrédient.';
        }
        if ($errors !== []) {
            return $this->page($request, ['form' => $form, 'errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $by = $this->by();
        try {
            $savedId = $save(new PizzaInput($id, $form['section'], $form['name'], $cents, $form['ingredients'], $form['tags'], $form['allergens'], $form['signature'], $diameter), $by);
        } catch (PizzaNotFound) {
            $this->addFlash('toast', 'Cette pizza n’existe plus.');

            return $this->redirectToRoute('admin_pizzas');
        } catch (PizzaRejected $e) {
            return $this->page($request, ['form' => $form, 'errors' => [self::field($e->getMessage()) => $e->getMessage()]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Une nouvelle pizza naît en ligne ; l'interrupteur du tiroir décide ensuite.
        if (($existing?->active ?? true) !== $form['active']) {
            $toggle($savedId, $form['active'], $by);
        }

        $name = trim($form['name']);
        $message = sprintf('%s enregistrée.', $name);
        try {
            $file = $request->files->get('photo');
            if ($file instanceof UploadedFile) {
                if (!$file->isValid()) {
                    throw new PhotoRejected('l’envoi de la photo a échoué, réessayez.');
                }
                $stored = $changePhoto($savedId, $file->getPathname(), $by);
                if ($stored?->warning !== null) {
                    $message .= ' ' . $stored->warning;
                }
            } elseif ($r->getBoolean('remove_photo')) {
                $changePhoto($savedId, null, $by);
            }
        } catch (PhotoRejected $e) {
            $message = sprintf('%s enregistrée, mais pas la photo : %s.', $name, lcfirst(rtrim($e->getMessage(), '.')));
        }
        $this->addFlash('toast', $message);

        return $this->redirectToRoute('admin_pizzas', ['_fragment' => 'pizza-' . $savedId]);
    }

    /** Interrupteur « en ligne » de la liste : JSON pour admin.js, redirection sinon. */
    #[Route('/{id<\d+>}/en-ligne', name: 'admin_pizza_toggle', methods: ['POST'])]
    public function toggle(Request $request, int $id, TogglePizza $toggle): Response
    {
        $json = str_contains((string) $request->headers->get('Accept'), 'application/json');
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $json ? new JsonResponse(['error' => 'Session expirée : rechargez la page.'], Response::HTTP_FORBIDDEN) : $this->redirectToRoute('admin_pizzas');
        }
        $pizza = $this->store->find($id);
        $active = $request->request->getBoolean('active');
        try {
            $toggle($id, $active, $this->by());
        } catch (PizzaNotFound $e) {
            return $json ? new JsonResponse(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND) : $this->redirectToRoute('admin_pizzas');
        }
        $message = sprintf($active ? '%s de nouveau en ligne.' : '%s masquée sur le site.', $pizza->details->name);
        if ($json) {
            return new JsonResponse(['active' => $active, 'message' => $message]);
        }
        $this->addFlash('toast', $message);
        $this->addFlash('undo', ['id' => $id, 'active' => !$active]);

        return $this->redirectToRoute('admin_pizzas', ['_fragment' => 'pizza-' . $id]);
    }

    /** Nouvel ordre d'une section (glisser-déposer ou clavier). */
    #[Route('/ordre', name: 'admin_pizza_reorder', methods: ['POST'])]
    public function reorder(Request $request, ReorderPizzas $reorder): JsonResponse
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return new JsonResponse(['error' => 'Session expirée : rechargez la page.'], Response::HTTP_FORBIDDEN);
        }
        try {
            $reorder($request->request->getInt('section'), array_map('intval', $request->request->all('ids')), $this->by());
        } catch (PizzaRejected $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_CONFLICT);
        }

        return new JsonResponse(['message' => 'Ordre enregistré.']);
    }

    /**
     * Monter ou descendre une pizza dans sa catégorie (mode « Réordonner »,
     * pensé pour le téléphone) : JSON pour admin.js, sinon retour au mode.
     */
    #[Route('/{id<\d+>}/deplacer', name: 'admin_pizza_move', methods: ['POST'])]
    public function move(Request $request, int $id, ReorderPizzas $reorder): Response
    {
        $json = str_contains((string) $request->headers->get('Accept'), 'application/json');
        $back = fn () => $this->redirectToRoute('admin_pizzas', ['mode' => 'reordonner', '_fragment' => 'pizza-' . $id]);
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $json ? new JsonResponse(['error' => 'Session expirée : rechargez la page.'], Response::HTTP_FORBIDDEN) : $back();
        }
        $pizza = $this->store->find($id);
        if ($pizza === null) {
            return $json ? new JsonResponse(['error' => 'Cette pizza n’existe plus.'], Response::HTTP_NOT_FOUND) : $back();
        }
        $section = $pizza->details->sectionId;
        $ids = array_values(array_map(static fn ($p) => $p->id, array_filter($this->store->pizzas(), static fn ($p) => $p->details->sectionId === $section)));
        $at = array_search($id, $ids, true);
        $to = $at + ($request->request->getString('direction') === 'haut' ? -1 : 1);
        if ($to >= 0 && $to < count($ids)) {
            [$ids[$at], $ids[$to]] = [$ids[$to], $ids[$at]];
            try {
                $reorder($section, $ids, $this->by());
            } catch (PizzaRejected $e) {
                return $json ? new JsonResponse(['error' => $e->getMessage()], Response::HTTP_CONFLICT) : $back();
            }
            $at = $to;
        }
        $message = sprintf('%s déplacée en position %d sur %d.', $pizza->details->name, $at + 1, count($ids));
        if ($json) {
            return new JsonResponse(['message' => $message, 'position' => $at + 1, 'total' => count($ids)]);
        }
        $this->addFlash('toast', $message);

        return $back();
    }

    /** Tiroir « Catégories de la carte » (lot 3, choix 4A). */
    #[Route('/categories', name: 'admin_pizza_categories', methods: ['GET'])]
    public function categories(Request $request, CategoryStoreInterface $categories): Response
    {
        $rows = array_map(static fn ($c) => ['id' => $c->id, 'label' => $c->label, 'kicker' => $c->kicker, 'remove' => false], $categories->all());

        return $this->page($request, ['catForm' => $this->categoryRows($rows, $categories)]);
    }

    /** Toute la liste d'un coup : renommer, ajouter, réordonner, supprimer les vides. */
    #[Route('/categories', name: 'admin_pizza_categories_save', methods: ['POST'])]
    public function saveCategories(Request $request, CategoryStoreInterface $categories, SaveCategories $save): Response
    {
        if (!$this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            return $this->redirectToRoute('admin_pizzas');
        }
        $rows = [];
        foreach ($request->request->all('cat') as $row) {
            $row = [
                'id' => ctype_digit((string) ($row['id'] ?? '')) ? (int) $row['id'] : null,
                'label' => trim((string) ($row['label'] ?? '')), 'kicker' => trim((string) ($row['kicker'] ?? '')),
                'remove' => (bool) ($row['remove'] ?? false),
            ];
            // Ligne ajoutée puis laissée vide, ou nouvelle ligne supprimée : ignorée.
            if ($row['id'] === null && ($row['remove'] || ($row['label'] === '' && $row['kicker'] === ''))) {
                continue;
            }
            $rows[] = $row;
        }
        $rows = $this->categoryRows($rows, $categories);

        // Contrôles ligne par ligne, avec les messages de l'écran (le métier revérifie).
        $errors = [];
        $seen = [];
        foreach ($rows as $i => $row) {
            if ($row['remove']) {
                if ($row['pizzas'] > 0) {
                    $errors[$i] = ['note' => sprintf('Elle contient %d %s : déplacez-les d’abord dans une autre catégorie (ouvrez chaque pizza, champ « Catégorie »), puis supprimez-la.', $row['pizzas'], $row['pizzas'] > 1 ? 'pizzas' : 'pizza')];
                }
                continue;
            }
            if ($row['label'] === '') {
                $errors[$i] = ['label' => 'Saisissez le titre de la catégorie.'];
            } elseif (isset($seen[mb_strtolower($row['label'])])) {
                $errors[$i] = ['label' => 'Une autre catégorie porte déjà ce titre.'];
            }
            $seen[mb_strtolower($row['label'])] = true;
        }
        $kept = array_values(array_filter($rows, static fn ($r) => !$r['remove']));
        $general = null;
        if ($errors === []) {
            try {
                $save(array_map(static fn ($r) => new CategoryInput($r['id'], $r['label'], $r['kicker']), $kept), $this->by());
            } catch (CategoryRejected $e) {
                $general = $e->getMessage();
            }
        }
        if ($errors !== [] || $general !== null) {
            return $this->page($request, ['catForm' => $rows, 'catErrors' => $errors, 'catGeneral' => $general], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->addFlash('toast', 'Catégories enregistrées.');

        return $this->redirectToRoute('admin_pizzas');
    }

    /**
     * Ajoute à chaque ligne son nombre de pizzas (0 pour une nouvelle).
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function categoryRows(array $rows, CategoryStoreInterface $categories): array
    {
        return array_map(static fn ($r) => $r + ['pizzas' => $r['id'] === null ? 0 : $categories->pizzaCount($r['id'])], $rows);
    }

    #[Route('/{id<\d+>}/supprimer', name: 'admin_pizza_delete_confirm', methods: ['GET'])]
    public function confirmDelete(Request $request, int $id): Response
    {
        $pizza = $this->store->find($id);
        if ($pizza === null) {
            return $this->redirectToRoute('admin_pizzas');
        }

        return $this->page($request, ['form' => $this->view->form($pizza), 'delete' => ['id' => $id, 'name' => $pizza->details->name]]);
    }

    #[Route('/{id<\d+>}/supprimer', name: 'admin_pizza_delete', methods: ['POST'])]
    public function delete(Request $request, int $id, DeletePizza $delete): Response
    {
        if ($this->isCsrfTokenValid('submit', $request->request->getString('_token'))) {
            $pizza = $this->store->find($id);
            try {
                $delete($id, $this->by());
                $this->addFlash('toast', sprintf('%s supprimée.', $pizza?->details->name ?? 'Pizza'));
            } catch (PizzaNotFound $e) {
                $this->addFlash('toast', $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_pizzas');
    }

    /** @param array<string, mixed> $context */
    private function page(Request $request, array $context = [], int $status = Response::HTTP_OK): Response
    {
        // Mode « Réordonner » : toute la carte, sans recherche ni filtre.
        $reordering = $request->query->getString('mode') === 'reordonner' && !isset($context['form']);
        $query = $reordering ? '' : trim($request->query->getString('q'));
        $filter = !$reordering && in_array($request->query->getString('filtre'), PizzasView::FILTERS, true) ? $request->query->getString('filtre') : 'toutes';
        $lists = $this->view->lists($query, $filter);
        if (isset($context['form'])) {
            $context['form']['sectionLabel'] = $this->view->sectionLabel((int) $context['form']['section']);
        }

        return $this->render('admin/pizzas.html.twig', $lists + $context + [
            'query' => $query,
            'filter' => $filter,
            'reordering' => $reordering,
            'errors' => [],
            'sections_choice' => $this->store->sections(),
            'tags' => Tag::cases(),
            'allergens' => PizzasView::ALLERGEN_LABELS,
            'maxCategories' => CategoryDetails::MAX_CATEGORIES,
        ], new Response(status: $status));
    }

    private function by(): EmailAddress
    {
        return EmailAddress::fromString($this->getUser()->getUserIdentifier());
    }

    private static function field(string $message): string
    {
        return match (true) {
            str_contains($message, 'nom') => 'name',
            str_contains($message, 'prix') => 'price',
            str_contains($message, 'diamètre') => 'diameter',
            str_contains($message, 'ingrédient') => 'ingredients',
            str_contains($message, 'section') => 'section',
            default => 'form',
        };
    }
}
