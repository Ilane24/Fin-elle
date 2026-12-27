<?php

namespace App\Service;

use App\Entity\Departement;
use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;

class Responsables
{
    public function __construct(
        private EntityManagerInterface $em,
        private Circuit $circuit,
        private UtilisateurRepository $utilisateurs,
    ) {
    }

    public function designer(Departement $departement, ?Utilisateur $responsable, Utilisateur $administrateur): int
    {
        $ancien = $departement->getResponsable();
        if ($ancien && $ancien !== $responsable) {
            $ancien->setN1DuResponsable(null);
        }
        if ($responsable && $responsable->getRole() === 'ROLE_DEMANDEUR') {
            $responsable->setRole('ROLE_MANAGER');
        }
        $departement->setResponsable($responsable);
        $this->em->flush();

        return $this->circuit->reattribuerN1($this->utilisateurs->findBy(['departement' => $departement]), $ancien, $administrateur);
    }
}
