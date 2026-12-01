<?php

namespace App\Controller;

use App\Exception\BusinessRuleException;
use App\Service\RegistrationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Création d'un compte client, avec connexion immédiate. */
class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request, RegistrationService $registration, Security $security): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        $values = ['fullName' => '', 'email' => ''];
        $error = null;

        if ($request->isMethod('POST')) {
            $values = [
                'fullName' => (string) $request->request->get('fullName'),
                'email' => (string) $request->request->get('email'),
            ];
            $password = (string) $request->request->get('password');

            if (!$this->isCsrfTokenValid('register', (string) $request->request->get('_token'))) {
                $error = 'Session expirée, veuillez réessayer.';
            } elseif ($password !== (string) $request->request->get('password_confirm')) {
                $error = 'Les deux mots de passe ne correspondent pas.';
            } else {
                try {
                    $user = $registration->register($values['fullName'], $values['email'], $password);
                    $this->addFlash('success', 'Votre compte a été créé. Bienvenue !');

                    // Connexion immédiate : la session (et donc les places retenues) est conservée.
                    return $security->login($user, 'form_login', 'main') ?? $this->redirectToRoute('app_home');
                } catch (BusinessRuleException $e) {
                    $error = $e->getMessage();
                }
            }
        }

        return $this->render('front/register.html.twig', ['values' => $values, 'error' => $error]);
    }
}
