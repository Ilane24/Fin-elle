<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/connexion', name: 'connexion')]
    public function connexion(Request $request, AuthenticationUtils $authentification): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('accueil');
        }

        return $this->pageDeConnexion($request, $authentification);
    }

    #[Route('/espace-responsables', name: 'ancienne_connexion_responsables')]
    #[Route('/inscription', name: 'ancienne_inscription')]
    #[Route('/inscription-responsables/{cle}', name: 'ancienne_inscription_responsables')]
    public function anciennesAdresses(): Response
    {
        return $this->redirectToRoute('connexion');
    }

    #[Route('/deconnexion', name: 'deconnexion')]
    public function deconnexion(): never
    {
        throw new \LogicException('Cette méthode est interceptée par le pare-feu (logout dans security.yaml).');
    }

    private function pageDeConnexion(Request $request, AuthenticationUtils $authentification): Response
    {
        $erreur = $authentification->getLastAuthenticationError();
        $message = match (true) {
            $erreur === null => $request->query->has('expiree') ? 'Votre session a expiré après une période d\'inactivité. Reconnectez-vous.' : null,
            $erreur instanceof TooManyLoginAttemptsAuthenticationException => 'Trop de tentatives de connexion. Pour votre sécurité, réessayez dans 15 minutes.',
            $erreur instanceof CustomUserMessageAccountStatusException => $erreur->getMessageKey(),
            $erreur instanceof InvalidCsrfTokenException => 'Le formulaire a expiré. Recommencez.',
            default => 'E-mail ou mot de passe incorrect.',
        };

        return $this->render('securite/connexion.html.twig', [
            'dernierEmail' => $authentification->getLastUsername(),
            'erreur' => $message,
        ]);
    }
}
