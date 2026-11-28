<?php

namespace App\Menu\UI;

use App\Shared\Domain\EstablishmentRepositoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Point d'entrée de tous les boutons « Commander » du site, et des supports
 * imprimés : redirige vers la plateforme de commande réglée dans le
 * dashboard. Si elle change ou ferme, seul ce réglage bouge, jamais les
 * liens. Commande désactivée : la page contact, qui affiche le téléphone.
 */
final class OrderController
{
    #[Route('/commander', name: 'order', methods: ['GET'])]
    public function __invoke(EstablishmentRepositoryInterface $establishments, UrlGeneratorInterface $urls): RedirectResponse
    {
        return new RedirectResponse($establishments->get()->orderUrl() ?? $urls->generate('contact'));
    }
}
