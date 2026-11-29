<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\PizzaNotFound;
use App\Menu\Domain\PizzaStoreInterface;
use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoStorageInterface;

/** Supprime une pizza et sa photo envoyée (une photo d'origine, livrée avec le site, reste). */
final readonly class DeletePizza
{
    public function __construct(
        private PizzaStoreInterface $pizzas,
        private PhotoStorageInterface $photos,
    ) {}

    /**
     * `$by` : signature commune aux actions du dashboard ; une suppression ne
     * laisse pas de ligne où le tracer.
     *
     * @throws PizzaNotFound
     */
    public function __invoke(int $id, EmailAddress $by): void
    {
        $pizza = $this->pizzas->find($id) ?? throw new PizzaNotFound();
        $this->pizzas->delete($id);
        if ($pizza->photo !== null && $this->photos->exists(PhotoKind::Pizza, $pizza->photo)) {
            $this->photos->delete(PhotoKind::Pizza, $pizza->photo);
        }
    }
}
