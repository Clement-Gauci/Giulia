<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\SpecialStoreInterface;
use App\Shared\Application\StorePhoto;
use App\Shared\Application\StoredPhoto;
use App\Shared\Domain\Clock;
use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoRejected;
use App\Shared\Domain\Photo\PhotoStorageInterface;

/**
 * Change (chemin d'une photo envoyée) ou retire (null) la photo de la pizza du
 * moment, en 4:3 (PhotoKind::Special). À appeler après SaveMonthlySpecial :
 * sans pizza du moment enregistrée, il n'y a rien à illustrer.
 */
final readonly class ChangeSpecialPhoto
{
    public function __construct(
        private SpecialStoreInterface $specials,
        private StorePhoto $storePhoto,
        private PhotoStorageInterface $photos,
        private Clock $clock,
    ) {}

    /**
     * @return StoredPhoto|null la nouvelle photo (avec son avertissement éventuel), null si retirée
     *
     * @throws PhotoRejected
     */
    public function __invoke(?string $uploadedPath, EmailAddress $by): ?StoredPhoto
    {
        $special = $this->specials->load();
        if ($special === null) {
            return null;
        }
        $previous = $this->specials->photo();

        $stored = $uploadedPath === null ? null : ($this->storePhoto)($uploadedPath, PhotoKind::Special, $special->name);
        $this->specials->setPhoto($stored?->key, $this->clock->now(), $by->value);
        // L'ancienne photo n'est supprimée qu'une fois la nouvelle enregistrée.
        if ($previous !== null && $previous !== $stored?->key && $this->photos->exists(PhotoKind::Special, $previous)) {
            $this->photos->delete(PhotoKind::Special, $previous);
        }

        return $stored;
    }
}
