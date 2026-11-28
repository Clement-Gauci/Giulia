<?php
namespace App\Shared\Application;

use App\Shared\Domain\Photo\ImageProcessorInterface;
use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoRejected;
use App\Shared\Domain\Photo\PhotoStorageInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Traite et range une photo envoyée depuis le dashboard ; renvoie sa clé, à
 * enregistrer sur la pizza (ou la pizza du moment), et un avertissement non
 * bloquant si la photo est de faible résolution. L'ancienne photo, si on
 * la donne, est supprimée seulement une fois la nouvelle écrite : un échec ne
 * laisse jamais la pizza sans photo.
 *
 * L'appelant enregistre la clé ensuite : si cet enregistrement échoue, la
 * nouvelle photo devient orpheline et l'entretien la purge.
 */
final readonly class StorePhoto
{
    public function __construct(
        private ImageProcessorInterface $processor,
        private PhotoStorageInterface $storage,
    ) {}

    /** @throws PhotoRejected */
    public function __invoke(string $uploadedPath, PhotoKind $kind, string $name, ?string $previousKey = null): StoredPhoto
    {
        $photo = $this->processor->process($uploadedPath, $kind);

        $base = strtolower((string) (new AsciiSlugger('fr'))->slug($name)) ?: 'photo';
        $key = substr($base, 0, 60) . '-' . bin2hex(random_bytes(4));
        try {
            $this->storage->save($kind, $key, $photo);
        } catch (\RuntimeException $e) {
            $this->storage->delete($kind, $key);
            throw new PhotoRejected('La photo n’a pas pu être enregistrée (place disque ?) : réessayez plus tard.', previous: $e);
        }

        if ($previousKey !== null && $previousKey !== $key) {
            $this->storage->delete($kind, $previousKey);
        }

        return new StoredPhoto($key, $photo->lowResolution ? StoredPhoto::LOW_RESOLUTION : null);
    }
}
