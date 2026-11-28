<?php
namespace App\Opening\Domain;

final class TooManyClosures extends ClosureRejected
{
    public function __construct()
    {
        parent::__construct(sprintf('%d fermetures à venir au maximum : supprimez-en une avant d’en ajouter une autre.', Closure::MAX_UPCOMING));
    }
}
