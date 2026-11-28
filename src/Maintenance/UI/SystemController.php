<?php

namespace App\Maintenance\UI;

use App\Maintenance\Infrastructure\SqliteBackup;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/**
 * « Santé du site » (SYS-01) : l'état technique en mots simples, pour les
 * associés (l'hébergement n'a pas de console), et la dernière sauvegarde de la
 * base à télécharger. Réservé aux adresses autorisées (pare-feu /admin).
 */
final class SystemController extends AbstractController
{
    #[Route('/admin/systeme', name: 'admin_system', methods: ['GET'])]
    public function status(SiteHealthView $health): Response
    {
        return $this->render('access/system.html.twig', ['health' => $health->build()]);
    }

    /** Toujours la plus récente de var/sauvegardes : aucun chemin n'est accepté en paramètre. */
    #[Route('/admin/systeme/sauvegarde', name: 'admin_system_backup', methods: ['GET'])]
    public function downloadBackup(SqliteBackup $backup): Response
    {
        $latest = $backup->latest() ?? throw $this->createNotFoundException('Aucune sauvegarde.');

        $response = new BinaryFileResponse($latest);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, basename($latest));
        $response->headers->set('Content-Type', 'application/gzip');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
