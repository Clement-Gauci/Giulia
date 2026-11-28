<?php
namespace App\Opening\Application;

use App\Access\Domain\EmailAddress;
use App\Opening\Domain\ClosureNotFound;
use App\Opening\Domain\ClosureStoreInterface;

/** Supprime une fermeture exceptionnelle (la date de réouverture se recalcule seule). */
final readonly class DeleteClosure
{
    public function __construct(private ClosureStoreInterface $closures) {}

    /**
     * `$by` : signature commune aux actions du dashboard ; une suppression ne
     * laisse pas de ligne où le tracer.
     *
     * @throws ClosureNotFound
     */
    public function __invoke(int $id, EmailAddress $by): void
    {
        if (!$this->closures->delete($id)) {
            throw new ClosureNotFound();
        }
    }
}
