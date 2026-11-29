<?php

namespace App\Menu\UI;

use App\Menu\Domain\MenuRepositoryInterface;
use App\Menu\Domain\PizzaStoreInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class MenuController extends AbstractController
{
    #[Route('/nos-pizzas', name: 'menu_index', methods: ['GET'])]
    public function index(MenuRepositoryInterface $menu): Response
    {
        return $this->render('menu/index.html.twig', ['categories' => $menu->categories()]);
    }

    #[Route('/nos-pizzas/{slug}', name: 'menu_show', methods: ['GET'])]
    public function show(string $slug, MenuRepositoryInterface $menu, PizzaStoreInterface $store): Response
    {
        $pizza = $menu->findBySlug($slug);
        // Masquée ou supprimée : l'ancienne adresse (référencée, partagée) mène à la carte.
        if ($pizza === null && $store->isRetiredSlug($slug)) {
            return $this->redirectToRoute('menu_index', status: Response::HTTP_MOVED_PERMANENTLY);
        }
        if ($pizza === null) {
            throw $this->createNotFoundException('Pizza introuvable.');
        }

        return $this->render('menu/show.html.twig', ['pizza' => $pizza]);
    }
}
