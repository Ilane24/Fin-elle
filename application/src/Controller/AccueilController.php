<?php

namespace App\Controller;

use App\Entity\Demande;
use App\Entity\Utilisateur;
use App\Repository\DemandeRepository;
use App\Service\Circuit;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class AccueilController extends AbstractController
{
    #[Route('/', name: 'accueil')]
    public function index(DemandeRepository $demandes, Circuit $circuit): Response
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $enCours = $demandes->createQueryBuilder('d')
            ->where('d.demandeur = :moi')->andWhere("d.statut NOT IN ('cloturee', 'rejetee')")
            ->setParameter('moi', $moi);
        $achats = $demandes->requeteVisibles($moi)->andWhere("d.statut IN ('md_achat', 'bc_achat')");
        $engagees = $demandes->requeteVisibles($moi)->andWhere("d.statut != 'rejetee'");
        $aTraiter = array_filter($demandes->findCandidatesATraiter($moi), fn (Demande $d) => $circuit->estActeurAttendu($d, $moi));

        return $this->render('accueil/index.html.twig', [
            'nbEnCours' => $demandes->compter($enCours),
            'nbATraiter' => count($aTraiter),
            'nbAchats' => $demandes->compter($achats),
            'montantEngage' => $demandes->sommeMontantValide($engagees),
            'recentes' => $demandes->requeteVisibles($moi)->setMaxResults(8)->getQuery()->getResult(),
        ]);
    }
}
