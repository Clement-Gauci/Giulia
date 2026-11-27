<?php

namespace App\Tracking\UI;

use App\Shared\Domain\EstablishmentRepositoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Point d'entrée du QR code « antigaspi » imprimé en magasin : redirige vers
 * le groupe WhatsApp dont le lien est réglé dans le dashboard. Le QR code ne
 * change donc jamais, même si le groupe change. L'URL est imprimée : ne pas
 * la modifier. Lien désactivé : le QR code mène à l'accueil.
 */
final class WhatsappGroupController
{
    #[Route('/join-whatsapp-group', name: 'join_whatsapp_group', methods: ['GET'])]
    public function __invoke(EstablishmentRepositoryInterface $establishments, UrlGeneratorInterface $urls): RedirectResponse
    {
        return new RedirectResponse($establishments->get()->whatsappUrl() ?? $urls->generate('home'));
    }
}
