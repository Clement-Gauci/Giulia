<?php
namespace App\Access\UI;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/admin', name: 'admin_home', methods: ['GET'])]
    public function __invoke(HomeView $view): Response
    {
        return $this->render('access/home.html.twig', [
            'today' => $view->today(),
            'special' => $view->special(),
        ]);
    }
}
