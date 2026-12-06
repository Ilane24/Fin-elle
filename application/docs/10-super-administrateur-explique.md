# Changement expliqué : le super administrateur

**Ce que vous avez demandé** : un compte **super administrateur** qui a tous les droits, qui crée tous les types de comptes (standards comme administrateurs) avec un **mot de passe par défaut** ; l'utilisateur doit ensuite définir son propre mot de passe ; le super administrateur peut **réinitialiser** le mot de passe d'un utilisateur qui l'a oublié.

---

## 1. Qui peut faire quoi

| | Super administrateur | Administrateur |
|---|---|---|
| Voir toutes les demandes, les départements, le journal | Oui | Oui |
| Créer un compte collaborateur, chef de département, RAL/HF, CFO, DG, Comptabilité | Oui | Oui |
| Créer un compte **Administrateur** ou **Super administrateur** | **Oui** | Non (ces rôles ne sont pas proposés) |
| Modifier / réinitialiser le mot de passe d'un administrateur | **Oui** | Non (pas de bouton « Modifier », et la page renvoie « accès refusé ») |
| Valider une demande de compte administrateur (lien responsables) | **Oui** | Non (« À valider par le super administrateur ») |
| Modifier son propre profil | Oui (sauf son rôle) | Oui (sauf son rôle) |

**Compte par défaut** : `superadmin@cofina-demo.com` / `SuperAdmin2026` (voir `COMPTE-ADMIN-PAR-DEFAUT.txt`). En production : `php bin/console app:creer-admin --par-defaut`.

### Le mot de passe par défaut

1. Dans **Nouveau compte**, le champ **« Mot de passe par défaut »** est déjà rempli avec une proposition (par exemple `Fin-cVtQYr59`). Le super administrateur peut la garder ou écrire le mot de passe de son choix (8 caractères, 1 chiffre), par exemple `Bienvenue2026`.
2. Il transmet l'e-mail et ce mot de passe à la personne.
3. À la première connexion, la personne est **obligée** de le remplacer par le sien, puis d'enregistrer sa signature.
4. **Oubli** : Utilisateurs › Modifier › cadre « Mot de passe oublié » : même principe, un nouveau mot de passe par défaut, à remplacer à la connexion suivante.

---

## 2. Le rôle dans le code

### `Utilisateur`

```php
    public const ROLES = [
        'ROLE_DEMANDEUR' => 'Demandeur',
        'ROLE_MANAGER' => 'Manager (N+1)',
        'ROLE_RAF' => 'RAL/HF',
        'ROLE_CFO' => 'CFO',
        'ROLE_DG' => 'Direction Générale',
        'ROLE_COMPTA' => 'Comptabilité',
        'ROLE_ADMIN' => 'Administrateur',
        'ROLE_SUPER_ADMIN' => 'Super administrateur',
    ];

    public const ROLES_ADMINISTRATION = ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN'];
```


```php
    public function estSuperAdmin(): bool
    {
        return $this->role === 'ROLE_SUPER_ADMIN';
    }

    public function estAdministrateur(): bool
    {
        return in_array($this->role, self::ROLES_ADMINISTRATION, true);
    }

    public function rolesAttribuables(): array
    {
        if ($this->estSuperAdmin()) {
            return self::ROLES;
        }

        return array_diff_key(self::ROLES, array_flip(self::ROLES_ADMINISTRATION));
    }

    public function peutGerer(Utilisateur $cible): bool
    {
        return $this->estSuperAdmin() || $cible === $this || ($this->estAdministrateur() && !$cible->estAdministrateur());
    }

    public function estResponsableOuAdministration
```


- `estSuperAdmin()` / `estAdministrateur()` : vrai pour le super administrateur / pour l'un des deux rôles d'administration.
- `rolesAttribuables()` : la liste des rôles que **cette** personne a le droit de donner. Le super administrateur : tous. Un administrateur : tous sauf Administrateur et Super administrateur (`array_diff_key` retire ces clés de la liste).
- `peutGerer($cible)` : la règle du tableau ci-dessus, en une ligne. Le super administrateur gère tout le monde ; chacun peut gérer son propre compte ; un administrateur gère les comptes qui ne sont pas des administrateurs.

Ces deux méthodes sont utilisées **à la fois** par les pages (pour cacher les boutons et filtrer les listes) et par le contrôleur (pour refuser une action même si quelqu'un trafique la page).

### La hiérarchie des rôles (`security.yaml`)

```yaml
    role_hierarchy:
        ROLE_SUPER_ADMIN: ROLE_ADMIN
```


Une ligne de Symfony : « un super administrateur a aussi tous les droits d'un administrateur ». Toutes les vérifications existantes `ROLE_ADMIN` (accès à `/utilisateurs`, `/departements`, `/journal`, menu Administration) l'acceptent donc sans autre modification.

---

## 3. Le contrôleur des comptes

```php
<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\DepartementRepository;
use App\Repository\UtilisateurRepository;
use App\Service\Circuit;
use App\Service\Journal;
use App\Service\Responsables;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class UtilisateurController extends AbstractController
{
    #[Route('/utilisateurs', name: 'utilisateurs')]
    public function index(UtilisateurRepository $utilisateurs, #[Autowire('%env(APP_CLE_RESPONSABLES)%')] string $cle): Response
    {
        return $this->render('utilisateur/index.html.twig', [
            'utilisateurs' => $utilisateurs->findBy(['enAttenteValidation' => false], ['nom' => 'ASC']),
            'enAttente' => $utilisateurs->findBy(['enAttenteValidation' => true], ['creeLe' => 'ASC']),
            'cle' => $cle,
        ]);
    }

    #[Route('/utilisateurs/{id}/valider', name: 'utilisateur_valider', methods: ['POST'])]
    public function valider(Request $request, Utilisateur $utilisateur, EntityManagerInterface $em, Responsables $responsables, Journal $journal): Response
    {
        $this->verifierDroits($utilisateur);
        if ($this->isCsrfTokenValid('demande'.$utilisateur->getId(), (string) $request->request->get('_token')) && $utilisateur->isEnAttenteValidation()) {
            $utilisateur->setEnAttenteValidation(false)->setActif(true);
            $em->flush();
            $message = sprintf('Compte de %s validé : la personne peut se connecter.', $utilisateur->getNomComplet());
            if ($utilisateur->isChefDemande()) {
                $responsables->designer($utilisateur->getDepartement(), $utilisateur, $this->getUser());
                $utilisateur->setChefDemande(false);
                $em->flush();
                $message .= sprintf(' Elle est maintenant chef (N+1) du département %s.', $utilisateur->getDepartement());
            }
            $journal->noter('Validation d\'une demande de compte responsable', $utilisateur->getEmail());
            $this->addFlash('success', $message);
        }

        return $this->redirectToRoute('utilisateurs');
    }

    #[Route('/utilisateurs/{id}/refuser', name: 'utilisateur_refuser', methods: ['POST'])]
    public function refuser(Request $request, Utilisateur $utilisateur, EntityManagerInterface $em, Journal $journal): Response
    {
        $this->verifierDroits($utilisateur);
        if ($this->isCsrfTokenValid('demande'.$utilisateur->getId(), (string) $request->request->get('_token')) && $utilisateur->isEnAttenteValidation()) {
            $email = $utilisateur->getEmail();
            $em->remove($utilisateur);
            $em->flush();
            $journal->noter('Refus d\'une demande de compte responsable', $email);
            $this->addFlash('success', sprintf('Demande de %s refusée et supprimée.', $email));
        }

        return $this->redirectToRoute('utilisateurs');
    }

    #[Route('/utilisateurs/nouveau', name: 'utilisateur_nouveau')]
    public function nouveau(
        Request $request,
        UtilisateurRepository $utilisateurs,
        DepartementRepository $departements,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $em,
        Responsables $responsables,
        Journal $journal,
        #[Autowire('%env(APP_DOMAINE_EMAIL)%')] string $domaine,
    ): Response {
        $saisie = $request->request->all();
        $erreurs = [];

        if ($request->isMethod('POST')) {
            $champ = fn (string $nom): string => trim((string) ($saisie[$nom] ?? ''));
            $email = mb_strtolower($champ('email'));
            $departement = $departements->find((int) $champ('departement'));
            $estResponsable = isset($saisie['responsable']);
            $n1 = $champ('n1') !== '' ? $utilisateurs->find((int) $champ('n1')) : null;

            if (!$this->isCsrfTokenValid('utilisateur_nouveau', $champ('_token'))) {
                $erreurs['formulaire'] = 'Le formulaire a expiré. Recommencez.';
            }
            foreach (['prenom' => 'Saisissez le prénom.', 'nom' => 'Saisissez le nom.', 'fonction' => 'Saisissez la fonction.'] as $nom => $message) {
                if ($champ($nom) === '') {
                    $erreurs[$nom] = $message;
                }
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, '@'.$domaine)) {
                $erreurs['email'] = 'Saisissez une adresse @'.$domaine.'.';
            } elseif ($utilisateurs->findOneBy(['email' => $email])) {
                $erreurs['email'] = 'Un compte existe déjà avec cette adresse.';
            }
            if (!isset($this->moi()->rolesAttribuables()[$champ('role')])) {
                $erreurs['role'] = 'Choisissez un rôle.';
            }
            if ($departement === null) {
                $erreurs['departement'] = 'Choisissez un département.';
            }
            $motDePasse = $champ('motDePasse');
            if (!preg_match('/^(?=.*\d).{8,}$/', $motDePasse)) {
                $erreurs['motDePasse'] = '8 caractères minimum, dont au moins 1 chiffre.';
            }

            if (!$erreurs) {
                $utilisateur = (new Utilisateur())
                    ->setPrenom($champ('prenom'))
                    ->setNom($champ('nom'))
                    ->setEmail($email)
                    ->setTelephone($champ('telephone') ?: null)
                    ->setFonction($champ('fonction'))
                    ->setRole($champ('role'))
                    ->setDepartement($departement)
                    ->setFacilities(isset($saisie['facilities']))
                    ->setMotDePasseProvisoire(true);
                $utilisateur->setMotDePasse($hasher->hashPassword($utilisateur, $motDePasse));
                if (isset($saisie['compteMenuesDepenses'])) {
                    $utilisateur->ouvrirCompteMenuesDepenses($utilisateurs->prochainNumeroCompteMd());
                }
                $em->persist($utilisateur);
                $em->flush();

                if ($estResponsable) {
                    $responsables->designer($departement, $utilisateur, $this->getUser());
                    $utilisateur->setN1DuResponsable($n1);
                    $em->flush();
                }
                $journal->noter(sprintf('Création d\'un compte %s', $utilisateur->getRoleLibelle()), $email);

                return $this->render('utilisateur/identifiants.html.twig', ['u' => $utilisateur, 'motDePasse' => $motDePasse, 'nouveau' => true]);
            }
        }

        return $this->render('utilisateur/nouveau.html.twig', [
            'saisie' => $saisie,
            'erreurs' => $erreurs,
            'roles' => $this->moi()->rolesAttribuables(),
            'departements' => $departements->findBy([], ['nom' => 'ASC']),
            'responsables' => $utilisateurs->findResponsables(),
            'domaine' => $domaine,
            'motDePasseSuggere' => $saisie['motDePasse'] ?? $this->motDePasseProvisoire(),
        ]);
    }

    #[Route('/utilisateurs/{id}/reinitialiser', name: 'utilisateur_reinitialiser', methods: ['POST'])]
    public function reinitialiser(Request $request, Utilisateur $utilisateur, UserPasswordHasherInterface $hasher, EntityManagerInterface $em, Journal $journal): Response
    {
        $this->verifierDroits($utilisateur);
        $motDePasse = trim((string) $request->request->get('motDePasse'));
        if (!$this->isCsrfTokenValid('reinitialiser'.$utilisateur->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Recommencez.');

            return $this->redirectToRoute('utilisateur_modifier', ['id' => $utilisateur->getId()]);
        }
        if (!preg_match('/^(?=.*\d).{8,}$/', $motDePasse)) {
            $this->addFlash('error', 'Le mot de passe par défaut doit faire 8 caractères minimum, dont au moins 1 chiffre.');

            return $this->redirectToRoute('utilisateur_modifier', ['id' => $utilisateur->getId()]);
        }

        $utilisateur->setMotDePasse($hasher->hashPassword($utilisateur, $motDePasse))->setMotDePasseProvisoire(true);
        $em->flush();
        $journal->noter('Réinitialisation du mot de passe', $utilisateur->getEmail());

        return $this->render('utilisateur/identifiants.html.twig', ['u' => $utilisateur, 'motDePasse' => $motDePasse, 'nouveau' => false]);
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
        $this->verifierDroits($utilisateur);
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
            if (!isset($this->moi()->rolesAttribuables()[$champ('role')])) {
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
            if ($utilisateur === $this->getUser() && ($champ('role') !== $utilisateur->getRole() || !$request->request->has('actif'))) {
                $erreurs['role'] = 'Vous ne pouvez pas changer votre propre rôle ni désactiver votre propre compte.';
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
            'roles' => $this->moi()->rolesAttribuables(),
            'motDePasseSuggere' => $this->motDePasseProvisoire(),
            'erreurs' => $erreurs,
        ]);
    }

    private function moi(): Utilisateur
    {
        $moi = $this->getUser();
        if (!$moi instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }

        return $moi;
    }

    private function verifierDroits(Utilisateur $cible): void
    {
        if (!$this->moi()->peutGerer($cible)) {
            throw $this->createAccessDeniedException('Seul le super administrateur peut gérer les comptes administrateurs.');
        }
    }

    private function motDePasseProvisoire(): string
    {
        $lettres = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        $motDePasse = 'Fin-';
        for ($i = 0; $i < 6; ++$i) {
            $motDePasse .= $lettres[random_int(0, strlen($lettres) - 1)];
        }

        return $motDePasse.random_int(10, 99);
    }
}
```


Ce qui change par rapport à avant :

- `verifierDroits($cible)` est appelé au début de `modifier()`, `reinitialiser()`, `valider()` et `refuser()` : si `peutGerer()` répond non, la page renvoie **403 – accès refusé**.
- `nouveau()` et `modifier()` n'acceptent que les rôles de `rolesAttribuables()`.
- Le mot de passe par défaut est **lu dans le formulaire** (`motDePasse`) et vérifié (8 caractères, 1 chiffre). `motDePasseProvisoire()` ne sert plus qu'à préremplir le champ avec une proposition.
- `reinitialiser()` lit aussi le mot de passe saisi.
- On ne peut pas changer **son propre** rôle ni désactiver **son propre** compte : il reste donc toujours au moins un super administrateur.

---

## 4. Les pages

### Nouveau compte (extrait)

```twig
        <div class="partie">Mot de passe par défaut</div>
        <div class="champ" style="max-width: 360px">
            <label for="motDePasse">Mot de passe par défaut *</label>
            <input class="input" id="motDePasse" name="motDePasse" value="{{ motDePasseSuggere }}" autocomplete="off">
            <span class="aide">Proposé automatiquement, modifiable (8 caractères dont 1 chiffre). À usage unique : l'utilisateur devra le remplacer à sa première connexion.</span>
            {% if erreurs.motDePasse is defined %}<span class="erreur">{{ erreurs.motDePasse }}</span>{% endif %}
        </div>
```


### Fiche d'un utilisateur : « Mot de passe oublié »

```twig
    <form method="post" action="{{ path('utilisateur_reinitialiser', {id: u.id}) }}" class="card sans-survol formulaire" style="max-width: 760px">
        <input type="hidden" name="_token" value="{{ csrf_token('reinitialiser' ~ u.id) }}">
        <div class="partie">Mot de passe oublié</div>
        <p class="aide">Attribuez un nouveau mot de passe par défaut : {{ u.prenom }} devra le remplacer par le sien à sa prochaine connexion.</p>
        <div class="groupe-boutons">
            <input class="input" name="motDePasse" value="{{ motDePasseSuggere }}" autocomplete="off" style="max-width: 260px" aria-label="Nouveau mot de passe par défaut">
            <button class="btn btn-ghost" onclick="return confirm('Remplacer le mot de passe de {{ u.nomComplet|e('js') }} ?')">Réinitialiser le mot de passe</button>
        </div>
    </form>
```


`onclick="return confirm(...)"` : une petite ligne de JavaScript qui affiche « Remplacer le mot de passe de … ? » ; si on clique sur « Annuler », le formulaire n'est pas envoyé.

### Liste des utilisateurs

Le bouton « Modifier » n'apparaît que si `app.user.peutGerer(u)` ; le rôle « Super administrateur » est affiché dans un badge rouge ; une demande de compte administrateur affiche « À valider par le super administrateur » pour un administrateur simple.

---

## 5. Le compte par défaut et le lien responsables

```php
<?php

namespace App\Command;

use App\Entity\Departement;
use App\Entity\Utilisateur;
use App\Repository\DepartementRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:creer-admin', description: 'Crée le compte super administrateur (mise en production)')]
class CreerAdminCommand extends Command
{
    public const MOT_DE_PASSE_PAR_DEFAUT = 'SuperAdmin2026';

    public function __construct(
        private EntityManagerInterface $em,
        private UtilisateurRepository $utilisateurs,
        private DepartementRepository $departements,
        private UserPasswordHasherInterface $hasher,
        #[Autowire('%env(APP_DOMAINE_EMAIL)%')] private string $domaine,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('par-defaut', null, InputOption::VALUE_NONE, 'Crée superadmin@<domaine> avec le mot de passe par défaut SuperAdmin2026, à changer à la première connexion');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title("Création du compte super administrateur");
        $parDefaut = (bool) $input->getOption('par-defaut');

        if ($parDefaut) {
            [$email, $prenom, $nom, $fonction, $nomDepartement, $motDePasse] = ['superadmin@'.$this->domaine, 'Super', 'Administrateur', "Super administrateur de l'application", 'IT (Informatique Technology)', self::MOT_DE_PASSE_PAR_DEFAUT];
        } else {
            $email = mb_strtolower(trim((string) $io->ask('Adresse e-mail professionnelle')));
            $prenom = trim((string) $io->ask('Prénom'));
            $nom = trim((string) $io->ask('Nom'));
            $fonction = trim((string) $io->ask('Fonction', 'Super administrateur'));
            $nomDepartement = trim((string) $io->ask('Département', 'IT (Informatique Technology)'));
            $motDePasse = (string) $io->askHidden('Mot de passe (8 caractères minimum, au moins un chiffre)');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $this->utilisateurs->findOneBy(['email' => $email])) {
            $io->error(sprintf('Adresse e-mail invalide ou déjà utilisée (%s).', $email));

            return Command::FAILURE;
        }
        if (!preg_match('/^(?=.*\d).{8,}$/', $motDePasse) || $prenom === '' || $nom === '') {
            $io->error('Informations incomplètes ou mot de passe trop faible.');

            return Command::FAILURE;
        }

        $departement = $this->departements->findOneBy(['nom' => $nomDepartement]);
        if ($departement === null) {
            $departement = new Departement($nomDepartement);
            $this->em->persist($departement);
        }

        $admin = (new Utilisateur())
            ->setNom($nom)
            ->setPrenom($prenom)
            ->setEmail($email)
            ->setFonction($fonction)
            ->setRole('ROLE_SUPER_ADMIN')
            ->setDepartement($departement)
            ->setMotDePasseProvisoire($parDefaut);
        $admin->setMotDePasse($this->hasher->hashPassword($admin, $motDePasse));
        $this->em->persist($admin);
        $this->em->flush();

        $io->success($parDefaut
            ? sprintf('Super administrateur créé : %s / %s. Ce mot de passe par défaut devra être changé à la première connexion.', $email, $motDePasse)
            : sprintf('Super administrateur %s créé. Connectez-vous avec %s : la signature sera demandée à la première connexion.', $admin->getNomComplet(), $email));

        return Command::SUCCESS;
    }
}
```


- La commande crée maintenant un **super administrateur**. Avec `--par-defaut` : `superadmin@<domaine>` / `SuperAdmin2026`, mot de passe à changer à la première connexion.
- Les données de démonstration créent `superadmin@cofina-demo.com` avec la même constante `MOT_DE_PASSE_PAR_DEFAUT`.
- Le lien d'inscription des responsables ne propose jamais « Super administrateur ». Seule exception : s'il n'existe **aucun** super administrateur (base neuve), le premier compte créé par le lien le devient.

---

## 6. Ce qui a été testé

- Le super administrateur par défaut doit changer `SuperAdmin2026`, puis enregistrer sa signature.
- Il voit tous les rôles, crée un administrateur avec le mot de passe `Bienvenue2026` et un collaborateur ; un mot de passe trop court est refusé.
- Le nouvel administrateur se connecte avec `Bienvenue2026` et doit le remplacer.
- Une administratrice simple (Mireille) ne voit pas les rôles d'administration, n'a pas de bouton « Modifier » sur les administrateurs, et reçoit « accès refusé » si elle tape l'adresse de leur fiche.
- Le super administrateur réinitialise le mot de passe de Fatou avec `Oubli2026x` : Fatou se connecte avec, et doit le changer.
- Une demande de compte administrateur par le lien : Mireille voit « À valider par le super administrateur », le super administrateur la valide.
- Les parcours de demandes (FED, menue dépense, bon de commande…) fonctionnent toujours.
