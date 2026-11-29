<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\CategoryDetails;
use App\Menu\Domain\CategoryRejected;
use App\Menu\Domain\CategoryStoreInterface;
use App\Shared\Domain\Clock;

/**
 * Le tiroir « Catégories » enregistre tout d'un coup : la liste donnée, dans
 * son ordre, devient la carte. Les catégories absentes sont supprimées (si
 * elles sont vides), les nouvelles créées, les autres renommées. Tout est
 * vérifié avant d'écrire, puis écrit d'un bloc.
 */
final readonly class SaveCategories
{
    public function __construct(
        private CategoryStoreInterface $categories,
        private Clock $clock,
    ) {}

    /**
     * @param list<CategoryInput> $inputs dans l'ordre d'affichage
     *
     * @return list<int> les ids, dans l'ordre
     *
     * @throws CategoryRejected
     */
    public function __invoke(array $inputs, EmailAddress $by): array
    {
        if ($inputs === []) {
            throw new CategoryRejected('Gardez au moins une catégorie : c’est là que se rangent les pizzas.');
        }
        if (count($inputs) > CategoryDetails::MAX_CATEGORIES) {
            throw new CategoryRejected(sprintf('%1$d catégories sur %1$d : supprimez une catégorie vide pour en ajouter une autre.', CategoryDetails::MAX_CATEGORIES));
        }
        $existing = [];
        foreach ($this->categories->all() as $c) {
            $existing[$c->id] = $c;
        }
        $details = [];
        $seen = [];
        foreach ($inputs as $i => $input) {
            if ($input->id !== null && !isset($existing[$input->id])) {
                throw new CategoryRejected('Une catégorie n’existe plus : rechargez la page.');
            }
            $details[$i] = new CategoryDetails($input->label, $input->kicker);
            $key = CategoryRules::key($details[$i]->label);
            if (isset($seen[$key])) {
                throw new CategoryRejected('Une autre catégorie porte déjà ce titre.');
            }
            $seen[$key] = true;
        }
        $kept = array_filter(array_map(static fn (CategoryInput $c) => $c->id, $inputs));
        $removed = array_diff(array_keys($existing), $kept);
        foreach ($removed as $id) {
            CategoryRules::assertEmpty($this->categories, $id, $existing[$id]->label);
        }

        return $this->categories->transactional(function () use ($inputs, $details, $removed, $by): array {
            $now = $this->clock->now();
            foreach ($removed as $id) {
                $this->categories->delete($id);
            }
            $ids = [];
            foreach ($inputs as $i => $input) {
                if ($input->id === null) {
                    $ids[] = $this->categories->create($details[$i], $now, $by->value);
                } else {
                    $this->categories->update($input->id, $details[$i], $now, $by->value);
                    $ids[] = $input->id;
                }
            }
            $this->categories->reorder($ids, $now, $by->value);

            return $ids;
        });
    }
}
