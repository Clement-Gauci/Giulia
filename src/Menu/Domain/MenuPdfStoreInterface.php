<?php
namespace App\Menu\Domain;

interface MenuPdfStoreInterface
{
    public function info(): MenuPdfInfo;

    /** Remplace la carte (même adresse), écriture atomique. */
    public function replace(string $uploadedPath, \DateTimeImmutable $at, string $by, ?string $originalName = null): void;
}
