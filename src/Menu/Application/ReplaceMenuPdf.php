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

    public function __construct(
        private MenuPdfStoreInterface $pdfs,
        private Clock $clock,
    ) {}

    /** @throws MenuPdfRejected */
    public function __invoke(string $uploadedPath, EmailAddress $by): void
    {
        if (!is_file($uploadedPath) || !is_readable($uploadedPath)) {
            throw new MenuPdfRejected('Le fichier n’a pas pu être lu : renvoyez-le.');
        }
        $size = (int) filesize($uploadedPath);
        if ($size === 0) {
            throw new MenuPdfRejected('Le fichier est vide : renvoyez-le.');
        }
        if ($size > self::MAX_BYTES) {
            throw new MenuPdfRejected(sprintf('Carte trop lourde (%.1f Mo) : 10 Mo au maximum. Réexportez-la en « taille réduite » ou « qualité web ».', $size / 1048576));
        }
        // Octets magiques : un vrai PDF commence par « %PDF- », quel que soit son nom.
        $head = (string) file_get_contents($uploadedPath, false, null, 0, 5);
        if ($head !== '%PDF-') {
            throw new MenuPdfRejected('Ce fichier n’est pas un PDF : exportez la carte au format PDF.');
        }

        $this->pdfs->replace($uploadedPath, $this->clock->now(), $by->value);
    }
}
