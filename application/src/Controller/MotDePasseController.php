<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Service\Journal;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class MotDePasseController extends AbstractController
{
    #[Route('/mon-mot-de-passe', name: 'mot_de_passe')]
    public function changer(Request $request, UserPasswordHasherInterface $hasher, EntityManagerInterface $em, Journal $journal): Response
    {
        $utilisateur = $this->getUser();
        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }
        $erreurs = [];

        if ($request->isMethod('POST')) {
            $actuel = (string) $request->request->get('actuel');
            $nouveau = (string) $request->request->get('nouveau');

            if (!$this->isCsrfTokenValid('mot_de_passe', (string) $request->request->get('_token'))) {
                $erreurs['formulaire'] = 'Le formulaire a expiré. Recommencez.';
            }
            if (!$hasher->isPasswordValid($utilisateur, $actuel)) {
                $erreurs['actuel'] = 'Mot de passe actuel incorrect.';
            }
            if (!preg_match('/^(?=.*\d).{8,}$/', $nouveau)) {
                $erreurs['nouveau'] = '8 caractères minimum, dont au moins 1 chiffre.';
            } elseif ($nouveau === $actuel) {
                $erreurs['nouveau'] = "Choisissez un mot de passe différent de l'actuel.";
            } elseif ($nouveau !== (string) $request->request->get('confirmation')) {
                $erreurs['confirmation'] = 'Les deux mots de passe ne correspondent pas.';
            }

            if (!$erreurs) {
                $utilisateur->setMotDePasse($hasher->hashPassword($utilisateur, $nouveau))->setMotDePasseProvisoire(false);
                $em->flush();
                $journal->noter('Changement du mot de passe');
                $this->addFlash('success', $utilisateur->getSignature() === null ? 'Mot de passe enregistré. Dernière étape : enregistrez votre signature.' : 'Mot de passe enregistré.');

                return $this->redirectToRoute($utilisateur->getSignature() === null ? 'signature' : 'accueil');
            }
        }

        return $this->render('securite/mot_de_passe.html.twig', [
            'provisoire' => $utilisateur->isMotDePasseProvisoire(),
            'erreurs' => $erreurs,
        ]);
    }
}
