<?php
namespace App\Menu\Application;

use App\Access\Domain\EmailAddress;
use App\Menu\Domain\MenuPdfRejected;
use App\Menu\Domain\MenuPdfStoreInterface;
use App\Shared\Domain\Clock;

/**
 * Remplace la carte PDF téléchargeable. Son adresse (/menu.pdf) ne change
 * jamais : elle est donnée à la fiche Google et imprimée ; le site la sert
 * avec ?v=<date> pour que les navigateurs prennent la nouvelle.
 */
final readonly class ReplaceMenuPdf
{
    /** Une seule carte, 10 Mo au plus : sa place est réservée dans le budget disque (README). */
    public const MAX_BYTES = 10 * 1024 * 1024;
    /** Repris tel quel par admin.js, qui refuse avant l'envoi (le serveur reste le garde-fou). */
    public const TOO_BIG = 'Le PDF dépasse 10 Mo. %s fait %s Mo. Réduisez-le (export « taille réduite ») puis renvoyez-le.';

    public function __construct(
        private MenuPdfStoreInterface $pdfs,
        private Clock $clock,
    ) {}

    /** @throws MenuPdfRejected */
    /** @param string|null $originalName nom du fichier choisi, affiché à l'écran et dans les messages */
    public function __invoke(string $uploadedPath, EmailAddress $by, ?string $originalName = null): void
    {
        if (!is_file($uploadedPath) || !is_readable($uploadedPath)) {
            throw new MenuPdfRejected('Le fichier n’a pas pu être lu : renvoyez-le.');
        }
        $size = (int) filesize($uploadedPath);
        if ($size === 0) {
            throw new MenuPdfRejected('Le fichier est vide : renvoyez-le.');
        }
        if ($size > self::MAX_BYTES) {
            throw new MenuPdfRejected(sprintf(self::TOO_BIG,
                self::named($originalName, 'Il'), number_format($size / 1048576, 1, ',', '')));
        }
        // Octets magiques : un vrai PDF commence par « %PDF- », quel que soit son nom.
        $head = (string) file_get_contents($uploadedPath, false, null, 0, 5);
        if ($head !== '%PDF-') {
            throw new MenuPdfRejected(sprintf('Ce fichier n’est pas un PDF. %s n’a pas été envoyé. Exportez la carte en PDF, puis renvoyez-la.', self::named($originalName, 'Il')));
        }

        $this->pdfs->replace($uploadedPath, $this->clock->now(), $by->value, $originalName === null ? null : mb_substr(basename($originalName), 0, 200));
    }

    private static function named(?string $name, string $fallback): string
    {
        return $name !== null && trim($name) !== '' ? basename(trim($name)) : $fallback;
    }
}
