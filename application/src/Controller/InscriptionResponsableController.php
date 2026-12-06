<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\DepartementRepository;
use App\Repository\UtilisateurRepository;
use App\Service\Journal;
use App\Service\Notificateur;
use App\Service\Responsables;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class InscriptionResponsableController extends AbstractController
{
    #[Route('/inscription-responsables/{cle}', name: 'inscription_responsables')]
    public function inscription(
        string $cle,
        Request $request,
        DepartementRepository $departements,
        UtilisateurRepository $utilisateurs,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $em,
        Security $security,
        Notificateur $notificateur,
        Responsables $responsables,
        Journal $journal,
        #[Autowire('%env(APP_CLE_RESPONSABLES)%')] string $cleAttendue,
        #[Autowire('%env(APP_DOMAINE_EMAIL)%')] string $domaine,
    ): Response {
        if (!hash_equals($cleAttendue, $cle)) {
            throw $this->createNotFoundException();
        }

        $roles = array_diff_key(Utilisateur::ROLES, ['ROLE_DEMANDEUR' => true, 'ROLE_SUPER_ADMIN' => true]);
        $saisie = $request->request->all();
        $erreurs = [];

        if ($request->isMethod('POST')) {
            $champ = fn (string $nom): string => trim((string) ($saisie[$nom] ?? ''));
            $email = mb_strtolower($champ('email'));
            $departement = $departements->find((int) $champ('departement'));
            $n1 = $champ('n1') !== '' ? $utilisateurs->find((int) $champ('n1')) : null;

            if (!$this->isCsrfTokenValid('inscription_responsables', $champ('_token'))) {
                $erreurs['formulaire'] = 'Le formulaire a expiré. Rechargez la page et recommencez.';
            }
            foreach (['nom' => 'Saisissez votre nom.', 'prenom' => 'Saisissez votre prénom.', 'fonction' => 'Saisissez votre fonction.'] as $nom => $message) {
                if ($champ($nom) === '') {
                    $erreurs[$nom] = $message;
                }
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, '@'.$domaine)) {
                $erreurs['email'] = 'Utilisez votre adresse @'.$domaine.'.';
            } elseif ($utilisateurs->findOneBy(['email' => $email])) {
                $erreurs['email'] = 'Un compte existe déjà avec cette adresse.';
            }
            if (!isset($roles[$champ('role')])) {
                $erreurs['role'] = 'Choisissez votre rôle.';
            }
            if (!$departement) {
                $erreurs['departement'] = 'Choisissez votre département.';
            }
            if (!preg_match('/^(?=.*\d).{8,}$/', $champ('motDePasse'))) {
                $erreurs['motDePasse'] = '8 caractères minimum, dont au moins 1 chiffre.';
            } elseif ($champ('motDePasse') !== $champ('confirmation')) {
                $erreurs['confirmation'] = 'Les deux mots de passe ne correspondent pas.';
            }

            if (!$erreurs) {
                $premierAdministrateur = $utilisateurs->count(['role' => 'ROLE_SUPER_ADMIN', 'actif' => true]) === 0;
                $utilisateur = (new Utilisateur())
                    ->setNom($champ('nom'))
                    ->setPrenom($champ('prenom'))
                    ->setTelephone($champ('telephone') ?: null)
                    ->setEmail($email)
                    ->setFonction($champ('fonction'))
                    ->setRole($premierAdministrateur ? 'ROLE_SUPER_ADMIN' : $champ('role'))
                    ->setDepartement($departement)
                    ->setChefDemande(isset($saisie['chef']))
                    ->setN1DuResponsable(isset($saisie['chef']) ? $n1 : null)
                    ->setActif($premierAdministrateur)
                    ->setEnAttenteValidation(!$premierAdministrateur);
                $utilisateur->setMotDePasse($hasher->hashPassword($utilisateur, $champ('motDePasse')));
                $em->persist($utilisateur);
                $em->flush();

                if ($premierAdministrateur) {
                    if ($utilisateur->isChefDemande()) {
                        $responsables->designer($departement, $utilisateur, $utilisateur);
                        $utilisateur->setChefDemande(false);
                        $em->flush();
                    }
                    $security->login($utilisateur, 'form_login', 'main');
                    $journal->noter('Création du super administrateur par le lien responsables', $email);
                    $this->addFlash('success', 'Vous êtes le super administrateur de Fin\'Elle. Enregistrez maintenant votre signature.');

                    return $this->redirectToRoute('signature');
                }

                $notificateur->notifierAdministrateurs(sprintf('Nouvelle demande de compte responsable : %s (%s, %s) attend votre validation.', $utilisateur->getNomComplet(), $utilisateur->getRoleLibelle(), $departement));
                $em->flush();
                $journal->noter('Demande de compte responsable', $email, $email);

                return $this->render('inscription/en_attente.html.twig', ['u' => $utilisateur]);
            }
        }

        return $this->render('inscription/responsables.html.twig', [
            'roles' => $roles,
            'departements' => $departements->findBy([], ['nom' => 'ASC']),
            'responsables' => $utilisateurs->findResponsables(),
            'saisie' => $saisie,
            'erreurs' => $erreurs,
            'domaine' => $domaine,
            'aucunAdministrateur' => $utilisateurs->count(['role' => 'ROLE_SUPER_ADMIN', 'actif' => true]) === 0,
        ]);
    }
}
