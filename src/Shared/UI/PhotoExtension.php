<?php
namespace App\Shared\UI;

use App\Shared\Domain\Photo\PhotoKind;
use App\Shared\Domain\Photo\PhotoStorageInterface;
use Symfony\Component\Asset\Packages;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `photo_url(profil, clé, variante)` : une photo envoyée depuis le dashboard
 * est servie depuis public/media/ ; sinon, c'est une photo d'origine, livrée
 * avec le site sous assets/images/ (adresse avec empreinte).
 * `photo_uploaded(profil, clé)` : vrai pour une photo envoyée (vraie photo, à
 * afficher en plein cadre), faux pour un détouré d'origine.
 */
final class PhotoExtension extends AbstractExtension
{
    private const SUFFIXES = ['main' => '.webp', 'sm' => '-sm.webp', 'blur' => '-blur.jpg'];

    public function __construct(
        private PhotoStorageInterface $storage,
        private Packages $packages,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('photo_url', $this->url(...)),
            new TwigFunction('photo_uploaded', fn (string $kind, string $key): bool => $this->storage->exists(PhotoKind::from($kind), $key)),
        ];
    }

    public function url(string $kind, string $key, string $variant = 'main'): string
    {
        $profile = PhotoKind::from($kind);
        $file = $key . (self::SUFFIXES[$variant] ?? throw new \InvalidArgumentException(sprintf('Variante de photo inconnue : %s', $variant)));

        return $this->storage->exists($profile, $key)
            ? $this->packages->getUrl(sprintf('media/%s/%s', $profile->value, $file))
            : $this->packages->getUrl(sprintf('images/%s/%s', $profile->value, $file));
    }
}
