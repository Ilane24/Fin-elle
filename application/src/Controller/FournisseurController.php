<?php

namespace App\Controller;

use App\Entity\Fournisseur;
use App\Entity\Utilisateur;
use App\Repository\FournisseurRepository;
use App\Service\Journal;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class FournisseurController extends AbstractController
{
    public function __construct(private EntityManagerInterface $em, private Journal $journal)
    {
    }

    #[Route('/fournisseurs', name: 'fournisseurs')]
    public function index(FournisseurRepository $fournisseurs): Response
    {
        $this->verifierAcces();

        return $this->render('fournisseur/index.html.twig', [
            'fournisseurs' => $fournisseurs->findBy([], ['actif' => 'DESC', 'nom' => 'ASC']),
        ]);
    }

    #[Route('/fournisseurs/nouveau', name: 'fournisseur_nouveau')]
    public function nouveau(Request $request, FournisseurRepository $fournisseurs): Response
    {
        $this->verifierAcces();

        return $this->formulaire($request, new Fournisseur(), $fournisseurs);
    }

    #[Route('/fournisseurs/{id}', name: 'fournisseur_modifier', requirements: ['id' => '\d+'])]
    public function modifier(Request $request, Fournisseur $fournisseur, FournisseurRepository $fournisseurs): Response
    {
        $this->verifierAcces();

        return $this->formulaire($request, $fournisseur, $fournisseurs);
    }

    private function formulaire(Request $request, Fournisseur $fournisseur, FournisseurRepository $fournisseurs): Response
    {
        $erreurs = [];

        if ($request->isMethod('POST')) {
            $champ = fn (string $nom): string => trim((string) $request->request->get($nom, ''));
            $fournisseur->nom = $champ('nom');
            $fournisseur->type = isset(Fournisseur::TYPES[$champ('type')]) ? $champ('type') : 'fournisseur';
            $fournisseur->domaine = $champ('domaine') ?: null;
            $fournisseur->contact = $champ('contact') ?: null;
            $fournisseur->telephone = $champ('telephone') ?: null;
            $fournisseur->email = $champ('email') ?: null;
            $fournisseur->adresse = $champ('adresse') ?: null;
            $fournisseur->actif = $request->request->has('actif') || $fournisseur->id === null;
            $homonyme = $fournisseurs->findOneBy(['nom' => $fournisseur->nom]);

            if (!$this->isCsrfTokenValid('fournisseur', $champ('_token'))) {
                $erreurs['formulaire'] = 'Le formulaire a expiré. Recommencez.';
            }
            if (mb_strlen($fournisseur->nom) < 2) {
                $erreurs['nom'] = 'Saisissez le nom.';
            } elseif ($homonyme && $homonyme !== $fournisseur) {
                $erreurs['nom'] = 'Ce nom est déjà dans le répertoire.';
            }
            if ($fournisseur->email !== null && !filter_var($fournisseur->email, FILTER_VALIDATE_EMAIL)) {
                $erreurs['email'] = 'Adresse e-mail invalide.';
            }

            if (!$erreurs) {
                $nouveau = $fournisseur->id === null;
                if ($nouveau) {
                    $fournisseur->ajoutePar = $this->getUser() instanceof Utilisateur ? $this->getUser() : null;
                    $this->em->persist($fournisseur);
                }
                $this->em->flush();
                $this->journal->noter($nouveau ? 'Ajout au répertoire des fournisseurs' : 'Modification du répertoire des fournisseurs', $fournisseur->nom);
                $this->addFlash('success', sprintf('« %s » enregistré dans le répertoire.', $fournisseur->nom));

                return $this->redirectToRoute('fournisseurs');
            }
        }

        return $this->render('fournisseur/formulaire.html.twig', ['f' => $fournisseur, 'erreurs' => $erreurs, 'types' => Fournisseur::TYPES]);
    }

    private function verifierAcces(): void
    {
        $moi = $this->getUser();
        if (!$moi instanceof Utilisateur || !$moi->peutGererRepertoire()) {
            throw $this->createAccessDeniedException('Le répertoire des fournisseurs est réservé à Facilities et à la Communication.');
        }
    }
}
