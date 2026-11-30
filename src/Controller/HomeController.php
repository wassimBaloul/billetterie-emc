<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    /** Provisoire : le catalogue public arrive au niveau 3. */
    #[Route('/', name: 'app_home')]
    public function index(): Response
    {
        return $this->redirectToRoute('admin');
    }
}
