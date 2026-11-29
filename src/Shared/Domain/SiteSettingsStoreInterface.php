<?php
namespace App\Shared\Domain;

/** Port d'écriture des coordonnées et liens (la lecture publique passe par EstablishmentRepositoryInterface). */
interface SiteSettingsStoreInterface
{
    /** Pour pré-remplir l'écran (liens désactivés compris). */
    public function load(): SiteSettings;

    public function save(SiteSettings $settings, \DateTimeImmutable $at, string $by): void;
}
