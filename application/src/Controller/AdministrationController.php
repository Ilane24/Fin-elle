<?php

namespace App\Controller;

use App\Entity\Departement;
use App\Repository\DepartementRepository;
use App\Repository\JournalAuditRepository;
use App\Repository\UtilisateurRepository;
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

        $effectifs = [];
        foreach ($departements->findAll() as $departement) {
            $effectifs[$departement->getId()] = $utilisateurs->count(['departement' => $departement]);
        }

        return $this->render('admin/departements.html.twig', [
            'departements' => $departements->findBy([], ['nom' => 'ASC']),
            'effectifs' => $effectifs,
            'erreur' => $erreur,
        ]);
    }

    #[Route('/journal', name: 'journal')]
    public function journal(JournalAuditRepository $journal): Response
    {
        return $this->render('admin/journal.html.twig', [
            'entrees' => $journal->findBy([], ['le' => 'DESC'], 500),
        ]);
    }
}
