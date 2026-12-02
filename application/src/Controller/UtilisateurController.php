<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\DepartementRepository;
use App\Repository\UtilisateurRepository;
use App\Service\Circuit;
use App\Service\Journal;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class UtilisateurController extends AbstractController
{
    #[Route('/utilisateurs', name: 'utilisateurs')]
    public function index(UtilisateurRepository $utilisateurs): Response
    {
        return $this->render('utilisateur/index.html.twig', [
            'utilisateurs' => $utilisateurs->findBy([], ['nom' => 'ASC']),
        ]);
    }

    #[Route('/utilisateurs/{id}', name: 'utilisateur_modifier', requirements: ['id' => '\d+'])]
    public function modifier(
        Request $request,
        Utilisateur $utilisateur,
        UtilisateurRepository $utilisateurs,
        DepartementRepository $departements,
        EntityManagerInterface $em,
        Journal $journal,
        Circuit $circuit,
    ): Response {
        $erreurs = [];

        if ($request->isMethod('POST')) {
            $champ = fn (string $nom): string => trim((string) $request->request->get($nom, ''));
            $departement = $departements->find((int) $champ('departement'));
            $n1 = $champ('n1') !== '' ? $utilisateurs->find((int) $champ('n1')) : null;
            $resteResponsable = $utilisateur->estResponsable() && $departement === $utilisateur->getDepartement();

            if (!$this->isCsrfTokenValid('utilisateur'.$utilisateur->getId(), $champ('_token'))) {
                $erreurs['formulaire'] = 'Le formulaire a expiré. Recommencez.';
            }
            if ($champ('fonction') === '') {
                $erreurs['fonction'] = 'Saisissez la fonction.';
            }
            if (!isset(Utilisateur::ROLES[$champ('role')])) {
                $erreurs['role'] = 'Choisissez un rôle.';
            } elseif ($resteResponsable && $champ('role') === 'ROLE_DEMANDEUR') {
                $erreurs['role'] = 'Cette personne est responsable de son département : désignez d\'abord un autre responsable.';
            }
            if ($departement === null) {
                $erreurs['departement'] = 'Choisissez un département.';
            }
            if ($resteResponsable && $n1 === $utilisateur) {
                $erreurs['n1'] = 'Un responsable ne peut pas être son propre N+1.';
            }
            if ($utilisateur === $this->getUser() && ($champ('role') !== 'ROLE_ADMIN' || !$request->request->has('actif'))) {
                $erreurs['role'] = 'Vous ne pouvez pas retirer vos propres droits d\'administrateur ni désactiver votre compte.';
            }

            if (!$erreurs) {
                if ($utilisateur->estResponsable() && !$resteResponsable) {
                    $utilisateur->getDepartement()->setResponsable(null);
                }
                $utilisateur->setFonction($champ('fonction'))
                    ->setRole($champ('role'))
                    ->setDepartement($departement)
                    ->setN1DuResponsable($resteResponsable ? $n1 : null)
                    ->setActif($request->request->has('actif'))
                    ->setFacilities($request->request->has('facilities'));

                if ($request->request->has('compteMenuesDepenses') && !$utilisateur->hasCompteMenuesDepenses()) {
                    $utilisateur->ouvrirCompteMenuesDepenses($utilisateur->getNumeroCompteMd() ?? $utilisateurs->prochainNumeroCompteMd());
                } elseif (!$request->request->has('compteMenuesDepenses') && $utilisateur->hasCompteMenuesDepenses()) {
                    $utilisateur->fermerCompteMenuesDepenses();
                }

                $em->flush();
                $journal->noter('Modification du compte utilisateur', $utilisateur->getEmail());
                $circuit->reattribuerN1([$utilisateur], $this->getUser());
                $this->addFlash('success', sprintf('Le compte de %s a été mis à jour.', $utilisateur->getNomComplet()));

                return $this->redirectToRoute('utilisateurs');
            }
        }

        return $this->render('utilisateur/modifier.html.twig', [
            'u' => $utilisateur,
            'departements' => $departements->findBy([], ['nom' => 'ASC']),
            'responsables' => $utilisateurs->findResponsables(),
            'roles' => Utilisateur::ROLES,
            'erreurs' => $erreurs,
        ]);
    }
}
