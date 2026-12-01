<?php

namespace App\Controller;

use App\Entity\Demande;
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
        $moi = $this->getUser();
        $visibles = array_values(array_filter($demandes->findPlusRecentes(), fn (Demande $d) => $circuit->peutVoir($d, $moi)));
        $miennes = array_filter($visibles, fn (Demande $d) => $d->demandeur === $moi);

        return $this->render('accueil/index.html.twig', [
            'nbEnCours' => count(array_filter($miennes, fn (Demande $d) => !in_array($d->statut, ['cloturee', 'rejetee'], true))),
            'nbATraiter' => count(array_filter($visibles, fn (Demande $d) => $circuit->estActeurAttendu($d, $moi))),
            'nbAchats' => count(array_filter($visibles, fn (Demande $d) => in_array($d->statut, ['md_achat', 'bc_achat'], true))),
            'montantEngage' => array_sum(array_map(fn (Demande $d) => $d->montantValide ?? 0, array_filter($visibles, fn (Demande $d) => $d->statut !== 'rejetee'))),
            'recentes' => array_slice($visibles, 0, 8),
        ]);
    }
}
