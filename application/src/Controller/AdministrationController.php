<?php

namespace App\Controller;

use App\Entity\Departement;
use App\Repository\DepartementRepository;
use App\Repository\JournalAuditRepository;
use App\Repository\UtilisateurRepository;
use App\Service\Circuit;
use App\Service\Journal;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class AdministrationController extends AbstractController
{
    #[Route('/departements', name: 'departements')]
    public function departements(
        Request $request,
        DepartementRepository $departements,
        UtilisateurRepository $utilisateurs,
        EntityManagerInterface $em,
        Journal $journal,
    ): Response {
        $erreur = null;

        if ($request->isMethod('POST')) {
            $nom = trim((string) $request->request->get('nom'));
            if (!$this->isCsrfTokenValid('departement', (string) $request->request->get('_token'))) {
                $erreur = 'Le formulaire a expiré. Recommencez.';
            } elseif (mb_strlen($nom) < 2) {
                $erreur = 'Saisissez le nom du département.';
            } elseif ($departements->findOneBy(['nom' => $nom])) {
                $erreur = 'Ce département existe déjà.';
            } else {
                $em->persist(new Departement($nom));
                $em->flush();
                $journal->noter('Création du département', $nom);
                $this->addFlash('success', sprintf('Département « %s » ajouté.', $nom));

                return $this->redirectToRoute('departements');
            }
        }

        $membres = [];
        foreach ($departements->findAll() as $departement) {
            $membres[$departement->getId()] = $utilisateurs->findBy(['departement' => $departement, 'actif' => true], ['nom' => 'ASC']);
        }

        return $this->render('admin/departements.html.twig', [
            'departements' => $departements->findBy([], ['nom' => 'ASC']),
            'membres' => $membres,
            'erreur' => $erreur,
        ]);
    }

    #[Route('/departements/{id}', name: 'departement_modifier', methods: ['POST'])]
    public function modifierDepartement(
        Request $request,
        Departement $departement,
        DepartementRepository $departements,
        UtilisateurRepository $utilisateurs,
        EntityManagerInterface $em,
        Journal $journal,
        Circuit $circuit,
    ): Response {
        $nom = trim((string) $request->request->get('nom'));
        $idResponsable = (string) $request->request->get('responsable');
        $responsable = $idResponsable !== '' ? $utilisateurs->find((int) $idResponsable) : null;
        $homonyme = $departements->findOneBy(['nom' => $nom]);

        if (!$this->isCsrfTokenValid('departement'.$departement->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Recommencez.');
        } elseif (mb_strlen($nom) < 2 || ($homonyme && $homonyme !== $departement)) {
            $this->addFlash('error', 'Nom de département vide ou déjà utilisé.');
        } elseif ($responsable && ($responsable->getDepartement() !== $departement || !$responsable->isActif())) {
            $this->addFlash('error', 'Le responsable doit être un membre actif de ce département.');
        } else {
            $ancien = $departement->getResponsable();
            if ($ancien && $ancien !== $responsable) {
                $ancien->setN1DuResponsable(null);
            }
            if ($responsable && $responsable->getRole() === 'ROLE_DEMANDEUR') {
                $responsable->setRole('ROLE_MANAGER');
            }
            $departement->setNom($nom)->setResponsable($responsable);
            $em->flush();
            $journal->noter('Modification du département', $nom);
            $reattribuees = $circuit->reattribuerN1($utilisateurs->findBy(['departement' => $departement]), $this->getUser());

            $message = sprintf('Département « %s » enregistré.', $nom);
            if ($reattribuees > 0) {
                $message .= sprintf(' %d FED en attente transmise(s) au nouveau N+1.', $reattribuees);
            }
            if ($responsable && $responsable->getN1() === null) {
                $message .= sprintf(' Indiquez maintenant le N+1 de %s (par exemple la Direction Générale) dans sa fiche utilisateur.', $responsable->getNomComplet());
            }
            $this->addFlash('success', $message);
        }

        return $this->redirectToRoute('departements');
    }

    #[Route('/journal', name: 'journal')]
    public function journal(JournalAuditRepository $journal): Response
    {
        return $this->render('admin/journal.html.twig', [
            'entrees' => $journal->findBy([], ['le' => 'DESC'], 500),
        ]);
    }
}
