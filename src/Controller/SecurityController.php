<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/logout', name: 'app_logout')]
    public function logout(): never
    {
        // Jamais exécutée : le firewall intercepte cette route (voir security.yaml).
        throw new \LogicException('Cette méthode est interceptée par la déconnexion du firewall.');
    }

    // La route de déconnexion est gérée par le firewall (voir security.yaml).
}
