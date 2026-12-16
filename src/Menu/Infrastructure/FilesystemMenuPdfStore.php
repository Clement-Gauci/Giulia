<?php

namespace App\Menu\Infrastructure;

use App\Menu\Domain\MenuPdfInfo;
use App\Menu\Domain\MenuPdfRejected;
use App\Menu\Domain\MenuPdfStoreInterface;
use App\Shared\Infrastructure\Doctrine\SiteSettingsEntity;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** La carte PDF est public/menu.pdf ; qui l'a remplacée et quand est noté dans site_settings. */
final class FilesystemMenuPdfStore implements MenuPdfStoreInterface
{
    /** Titre affiché par Google et par l'onglet du navigateur, quel que soit le fichier envoyé. */
    public const TITLE = 'La carte Giulia';
    private const AUTHOR = 'Giulia';

    public function __construct(
        #[Autowire('%kernel.project_dir%/public/menu.pdf')]
        private string $file,
        private EntityManagerInterface $em,
    ) {}

    public function info(): MenuPdfInfo
    {
        $s = $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID);
        $exists = is_file($this->file);

        return new MenuPdfInfo($exists, $exists ? (int) filesize($this->file) : 0, $s?->menuPdfUpdatedAt ?? ($exists ? (new \DateTimeImmutable())->setTimestamp((int) filemtime($this->file)) : null), $s?->menuPdfUpdatedBy, $s?->menuPdfName ?? 'menu.pdf');
    }

    public function replace(string $uploadedPath, \DateTimeImmutable $at, string $by, ?string $originalName = null): void
    {
        // Copie à part puis renommage : jamais de carte à moitié écrite, même quota plein.
        $part = $this->file . '.part';
        $pdf = PdfTitle::apply((string) file_get_contents($uploadedPath), self::TITLE, self::AUTHOR);
        if (@file_put_contents($part, $pdf) !== strlen($pdf)) {
            @unlink($part);
            throw new MenuPdfRejected('La carte n’a pas pu être enregistrée (place disque ?) : réessayez plus tard.');
        }
        if (!@rename($part, $this->file)) {
            @unlink($part);
            throw new MenuPdfRejected('La carte n’a pas pu être enregistrée : réessayez plus tard.');
        }

        $s = $this->em->find(SiteSettingsEntity::class, SiteSettingsEntity::ID);
        if ($s !== null) {
            $s->menuPdfUpdatedAt = $at;
            $s->menuPdfUpdatedBy = $by;
            $s->menuPdfName = $originalName;
            $this->em->flush();
        }
    }
}
