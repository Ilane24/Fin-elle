<?php

namespace App\Security;

use App\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class VerificationCompte implements UserCheckerInterface
{
    public function __construct(private RequestStack $requetes)
    {
    }

    public function checkPreAuth(UserInterface $utilisateur): void
    {
        if ($utilisateur instanceof Utilisateur && $utilisateur->isEnAttenteValidation()) {
            throw new CustomUserMessageAccountStatusException("Votre compte est en attente de validation par l'administrateur.");
        }
        if ($utilisateur instanceof Utilisateur && !$utilisateur->isActif()) {
            throw new CustomUserMessageAccountStatusException("Ce compte est désactivé. Contactez l'administrateur.");
        }
    }

    public function checkPostAuth(UserInterface $utilisateur): void
    {
        $espace = $this->requetes->getCurrentRequest()?->request->get('espace');
        if ($espace === 'responsables' && $utilisateur instanceof Utilisateur && !$utilisateur->estResponsableOuAdministration()) {
            throw new CustomUserMessageAccountStatusException("Cet espace est réservé aux chefs de département, aux validateurs et à l'administration. Connectez-vous par l'espace collaborateurs.");
        }
    }
}
