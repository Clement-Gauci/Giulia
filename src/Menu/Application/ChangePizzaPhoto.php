<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\PizzaNotFound;
use App\Menu\Domain\PizzaStoreInterface;
use App\Shared\Application\StorePhoto;
use App\Shared\Application\StoredPhoto;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoRejected;
use App\Shared\Domain\Photo\PhotoStorageInterface;

/**
 * Change (chemin d'une photo envoyée) ou retire (null) la photo d'une pizza.
 * Sans photo, la fiche affiche « Photo à venir ».
 */
final readonly class ChangePizzaPhoto
{
    public function __construct(
        private PizzaStoreInterface $pizzas,
        private StorePhoto $storePhoto,
        private PhotoStorageInterface $photos,
        private Clock $clock,
    ) {}

    /**
     * @return StoredPhoto|null la nouvelle photo (avec son avertissement éventuel), null si retirée
     *
     * @throws PizzaNotFound
     * @throws PhotoRejected
     */
    public function __invoke(int $id, ?string $uploadedPath, EmailAddress $by): ?StoredPhoto
    {
        $pizza = $this->pizzas->find($id) ?? throw new PizzaNotFound();

        if ($uploadedPath === null) {
            $this->pizzas->setPhoto($id, null, $this->clock->now(), $by->value);
            if ($pizza->photo !== null && $this->photos->exists(PhotoKind::Pizza, $pizza->photo)) {
                $this->photos->delete(PhotoKind::Pizza, $pizza->photo);
            }

            return null;
        }

        // L'ancienne photo n'est supprimée qu'une fois la nouvelle enregistrée sur la pizza.
        $stored = ($this->storePhoto)($uploadedPath, PhotoKind::Pizza, $pizza->details->name);
        $this->pizzas->setPhoto($id, $stored->key, $this->clock->now(), $by->value);
        if ($pizza->photo !== null && $this->photos->exists(PhotoKind::Pizza, $pizza->photo)) {
            $this->photos->delete(PhotoKind::Pizza, $pizza->photo);
        }

        return $stored;
    }
}
