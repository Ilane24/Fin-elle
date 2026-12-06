<?php

namespace App\Service;

use App\Entity\Demande;
use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;

class Notificateur
{
    public function __construct(
        private EntityManagerInterface $em,
        private UtilisateurRepository $utilisateurs,
    ) {
    }

    public function notifier(Utilisateur $destinataire, Demande $demande, string $message): void
    {
        $this->em->persist(new Notification($destinataire, $demande, $message));
    }

    public function notifierRole(string $role, Demande $demande, string $message): void
    {
        foreach ($this->utilisateurs->findBy(['role' => $role, 'actif' => true]) as $utilisateur) {
            $this->notifier($utilisateur, $demande, $message);
        }
    }

    public function notifierAdministrateurs(string $message): void
    {
        foreach ($this->utilisateurs->findBy(['role' => Utilisateur::ROLES_ADMINISTRATION, 'actif' => true]) as $administrateur) {
            $this->em->persist(new Notification($administrateur, null, $message));
        }
    }

    public function notifierFacilities(Demande $demande, string $message): void
    {
        foreach ($this->utilisateurs->findBy(['facilities' => true, 'actif' => true]) as $utilisateur) {
            if ($utilisateur !== $demande->demandeur) {
                $this->notifier($utilisateur, $demande, $message);
            }
        }
    }
}
