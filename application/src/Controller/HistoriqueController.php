<?php

namespace App\Controller;

use App\Entity\Demande;
use App\Entity\Utilisateur;
use App\Repository\DemandeRepository;
use App\Repository\DepartementRepository;
use App\Service\Journal;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

class HistoriqueController extends AbstractController
{
    #[Route('/historique', name: 'historique')]
    public function index(Request $request, DemandeRepository $demandes, DepartementRepository $departements): Response
    {
        $filtres = $this->filtres($request);
        $requete = $demandes->requeteVisibles($this->moi(), $filtres);
        $page = max(1, $request->query->getInt('page', 1));
        $resultats = $demandes->pageVisibles($this->moi(), $filtres, $page);

        $parStatut = [];
        foreach ((clone $requete)->select('d.statut AS statut, COUNT(d.id) AS nombre')->resetDQLPart('orderBy')->groupBy('d.statut')->getQuery()->getArrayResult() as $ligne) {
            $parStatut[$ligne['statut']] = (int) $ligne['nombre'];
        }

        return $this->render('historique/index.html.twig', [
            'filtres' => $filtres,
            'demandes' => $resultats,
            'total' => count($resultats),
            'montantValide' => $demandes->sommeMontantValide($requete),
            'parStatut' => $parStatut,
            'page' => $page,
            'pages' => max(1, (int) ceil(count($resultats) / DemandeRepository::PAR_PAGE)),
            'departements' => $departements->findBy([], ['nom' => 'ASC']),
            'statuts' => Demande::STATUTS,
        ]);
    }

    #[Route('/historique/export', name: 'historique_export')]
    public function export(Request $request, DemandeRepository $demandes, Journal $journal): StreamedResponse
    {
        $filtres = $this->filtres($request);
        $lignes = $demandes->requeteVisibles($this->moi(), $filtres)->getQuery()->toIterable();
        $journal->noter('Export de l\'historique (Excel / CSV)', $filtres['mois'] ?: 'toutes périodes');

        $reponse = new StreamedResponse(function () use ($lignes) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\u{FEFF}");
            fputcsv($sortie, ['Référence', 'Date', 'Demandeur', 'Département', 'Type', 'Objet', 'Montant estimé (FCFA)', 'Montant validé (FCFA)', 'Statut', 'Validateur N+1', 'En remplacement de', 'N° bon de commande', 'Date de l\'achat', 'Fournisseur de l\'achat', 'Montant payé (FCFA)'], ';', '"', '');
            foreach ($lignes as $d) {
                fputcsv($sortie, [
                    $d->reference,
                    $d->creeLe->format('d/m/Y'),
                    $d->demandeur->getNomComplet(),
                    (string) $d->demandeur->getDepartement(),
                    $d->getTypeLibelle(),
                    $d->objet,
                    $d->montantEstime,
                    $d->montantValide,
                    $d->getStatutLibelle(),
                    $d->n1->getNomComplet(),
                    $d->n1Absent?->getNomComplet(),
                    $d->bcNumero,
                    $d->dateAchat?->format('d/m/Y H:i'),
                    $d->achatFournisseur,
                    $d->achatMontant,
                ], ';', '"', '');
            }
            fclose($sortie);
        });
        $nom = 'historique-finelle-'.($filtres['mois'] ?: 'tout').'.csv';
        $reponse->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $reponse->headers->set('Content-Disposition', 'attachment; filename="'.$nom.'"');

        return $reponse;
    }

    private function filtres(Request $request): array
    {
        $mois = (string) $request->query->get('mois', date('Y-m'));

        return [
            'mois' => preg_match('/^\d{4}-\d{2}$/', $mois) ? $mois : '',
            'statut' => isset(Demande::STATUTS[$request->query->get('statut')]) ? (string) $request->query->get('statut') : '',
            'type' => in_array($request->query->get('type'), [Demande::MENUE, Demande::BON_COMMANDE], true) ? (string) $request->query->get('type') : '',
            'departement' => ctype_digit((string) $request->query->get('departement')) ? (string) $request->query->get('departement') : '',
            'q' => trim((string) $request->query->get('q', '')),
        ];
    }

    private function moi(): Utilisateur
    {
        $moi = $this->getUser();
        if (!$moi instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }

        return $moi;
    }
}
