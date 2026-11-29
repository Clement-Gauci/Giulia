<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\CategoryDetails;
use App\Menu\Domain\CategoryRejected;
use App\Menu\Domain\CategoryStoreInterface;
use App\Shared\Domain\Clock;

/** Crée ou renomme une catégorie (8 au plus, titres uniques). */
final readonly class SaveCategory
{
    public function __construct(
        private CategoryStoreInterface $categories,
        private Clock $clock,
    ) {}

    /** @throws CategoryRejected */
    public function __invoke(CategoryInput $input, EmailAddress $by): int
    {
        $details = new CategoryDetails($input->label, $input->kicker);
        $all = $this->categories->all();
        if ($input->id !== null && $this->categories->find($input->id) === null) {
            throw new CategoryRejected('Cette catégorie n’existe plus : rechargez la page.');
        }
        foreach ($all as $other) {
            if ($other->id !== $input->id && CategoryRules::key($other->label) === CategoryRules::key($details->label)) {
                throw new CategoryRejected('Une autre catégorie porte déjà ce titre.');
            }
        }
        if ($input->id === null) {
            if (count($all) >= CategoryDetails::MAX_CATEGORIES) {
                throw new CategoryRejected(sprintf('%1$d catégories sur %1$d : supprimez une catégorie vide pour en ajouter une autre.', CategoryDetails::MAX_CATEGORIES));
            }

            return $this->categories->create($details, $this->clock->now(), $by->value);
        }
        $this->categories->update($input->id, $details, $this->clock->now(), $by->value);

        return $input->id;
    }
}
