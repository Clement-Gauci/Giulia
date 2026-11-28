<?php
namespace App\Shared\Domain\Photo;

/**
 * Rangement des photos envoyées depuis le dashboard. Une photo est désignée
 * par une clé immuable (« margherita-3fa9c1d2 ») : la remplacer crée une
 * nouvelle clé, jamais un fichier modifié sur place (pas de cache périmé).
 */
interface PhotoStorageInterface
{
    /** Écrit les variantes (chaque fichier écrit à part puis renommé). */
    public function save(PhotoKind $kind, string $key, ProcessedPhoto $photo): void;

    /** Supprime toutes les variantes d'une clé ; sans effet si elle n'existe pas. */
    public function delete(PhotoKind $kind, string $key): void;

    public function exists(PhotoKind $kind, string $key): bool;

    /**
     * Clés présentes, avec la date de leur fichier principal (pour ne purger
     * que les orphelins anciens).
     *
     * @return array<string, \DateTimeImmutable>
     */
    public function keys(PhotoKind $kind): array;
}
