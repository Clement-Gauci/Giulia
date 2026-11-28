<?php

namespace App\Maintenance\UI;

use App\Maintenance\Infrastructure\DiskBudget;
use App\Maintenance\Infrastructure\HealthCheck;
use App\Maintenance\Infrastructure\SqliteBackup;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/**
 * État de santé du site, pour les associés (l'hébergement n'a pas de
 * console) : mêmes contrôles que app:verifier, et la dernière sauvegarde de la
 * base à télécharger. Réservé aux adresses autorisées (pare-feu /admin).
 */
final class SystemController extends AbstractController
{
    #[Route('/admin/systeme', name: 'admin_system', methods: ['GET'])]
    public function status(HealthCheck $health, SqliteBackup $backup, DiskBudget $disk): Response
    {
        $rows = $health->run();
        $sections = [];
        foreach ($rows as $row) {
            $sections[$row['section']][] = $row;
        }
        $latest = $backup->latest();
        $measure = $disk->quota() > 0 ? ($disk->lastMeasure() ?? ($disk->measure() ? $disk->lastMeasure() : null)) : null;

        return $this->render('access/system.html.twig', [
            'sections' => $sections,
            'errors' => count(array_filter($rows, static fn (array $r) => $r['level'] === 'error')),
            'warnings' => count(array_filter($rows, static fn (array $r) => $r['level'] === 'warning')),
            'disk' => $measure === null ? null : [
                'used' => $measure['octets'], 'parts' => $measure['repartition'],
                'quota' => $disk->quota(), 'limit' => $disk->limit(), 'warning' => $disk->warningLevel(),
            ],
            'backup' => $latest === null ? null : ['name' => basename($latest), 'size' => filesize($latest), 'date' => (new \DateTimeImmutable('@' . filemtime($latest)))->setTimezone(new \DateTimeZone('Europe/Paris'))],
        ]);
    }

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
