<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class UserController extends AbstractController
{
    #[Route('/login', name: 'user_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authentication): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute(route: 'user_account');
        }

        return $this->render(view: 'user/login.html.twig', parameters: [
            'email' => $authentication->getLastUsername(),
            'has_error' => $authentication->getLastAuthenticationError() !== null,
        ]);
    }

    #[Route('/account', name: 'user_account', methods: ['GET'])]
    public function account(): Response
    {
        return $this->render(view: 'user/account.html.twig');
    }

    #[Route('/logout', name: 'user_logout', methods: ['POST'])]
    public function logout(): RedirectResponse
    {
        return $this->redirectToRoute(route: 'user_login');
    }
}
