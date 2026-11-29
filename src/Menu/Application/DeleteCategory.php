<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\CategoryRejected;
use App\Menu\Domain\CategoryStoreInterface;

/** Supprime une catégorie VIDE ; la carte garde toujours au moins une catégorie. */
final readonly class DeleteCategory
{
    public function __construct(private CategoryStoreInterface $categories) {}

    /** @throws CategoryRejected */
    public function __invoke(int $id, EmailAddress $by): void
    {
        $category = $this->categories->find($id) ?? throw new CategoryRejected('Cette catégorie n’existe plus : rechargez la page.');
        CategoryRules::assertEmpty($this->categories, $id, $category->label);
        if (count($this->categories->all()) <= 1) {
            throw new CategoryRejected('Gardez au moins une catégorie : c’est là que se rangent les pizzas.');
        }
        $this->categories->delete($id);
    }
}
