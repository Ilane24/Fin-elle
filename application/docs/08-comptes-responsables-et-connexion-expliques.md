# Changement expliqué : comptes responsables, deux espaces de connexion, RAL/HF

**Ce que vous avez demandé**

1. Des formulaires différents : d'un côté les **administrateurs et chefs de département** (qui valident les FED), de l'autre les **utilisateurs standards**, avec leur propre connexion et création de compte.
2. Les comptes à pouvoir sont créés avec un **mot de passe provisoire**.
3. Les chefs de département sont des N+1 : ils peuvent aussi passer par la connexion standard.
4. « RAF/HF » devient **« RAL/HF »**.
5. Un fichier `.txt` avec le **compte administrateur par défaut**.

---

## 1. Ce qui change, en clair

| | Espace collaborateurs | Espace responsables et administration |
|---|---|---|
| Adresse | `/connexion` | `/espace-responsables` |
| Qui peut s'y connecter | Tout le monde | Tous les comptes **sauf** « Demandeur » |
| Création de compte | « Créer un compte » : libre, le compte est toujours **Demandeur** | **Pas de page publique** : l'administrateur crée le compte (Administration › Utilisateurs › **Nouveau compte**) |
| Mot de passe de départ | Choisi par la personne | **Provisoire**, généré par l'application, à changer à la 1re connexion |
| Page d'arrivée | Tableau de bord | « À traiter » |

**L'adresse `/espace-responsables` n'est affichée nulle part** : ni sur la page de connexion des collaborateurs, ni ailleurs dans les pages publiques. Les responsables la reçoivent de l'administrateur (elle figure sur la page des identifiants). Et même si quelqu'un la devine, un compte « Demandeur » y est refusé (« Accès refusé : cet espace est réservé aux responsables. »). La page de connexion des responsables est volontairement réduite au strict minimum : titre, e-mail, mot de passe, bouton.

**Pourquoi pas une page publique « Créer un compte chef de département » ?** N'importe qui pourrait se déclarer chef et valider ses propres achats. Seul l'administrateur donne ces droits.

### Le parcours d'un nouveau chef de département

```
Administrateur : Utilisateurs › Nouveau compte
   ├─ remplit : identité, fonction, rôle, département, « Chef de département », N+1 du chef
   └─ l'application affiche UNE fois : adresse, e-mail, mot de passe provisoire (Fin-xxxxxx00)
            │  (transmis à la personne)
            ▼
Le chef se connecte (espace responsables OU collaborateurs)
   ├─ 1. obligé de choisir son propre mot de passe
   ├─ 2. obligé d'enregistrer sa signature (3 essais)
   └─ 3. arrive sur « À traiter »
```

### Le compte administrateur par défaut

Voir le fichier **`COMPTE-ADMIN-PAR-DEFAUT.txt`** à la racine de l'application.

- Sur le Mac, après `composer base` : `admin@cofina-demo.com` / `Admin2026`.
- En production : `php bin/console app:creer-admin --par-defaut` crée `admin@<votre domaine>` / `Admin2026`.

Dans les deux cas le mot de passe est **provisoire** : à la première connexion, le site oblige à le remplacer. C'est ce qui rend acceptable un mot de passe connu de tous : il ne sert qu'une fois.

---

## 2. RAF/HF → RAL/HF

Seuls les **textes affichés** changent (libellés des rôles, des statuts, des signatures, de l'historique, du PDF, de la documentation).

Les **codes internes** restent : `ROLE_RAF`, les statuts `attente_raf` / `md_raf`, le niveau de visa `raf`. Ils sont enregistrés dans la base de données ; les renommer obligerait à réécrire toutes les données existantes, pour un résultat invisible à l'écran. Retenez simplement : **`raf` dans le code = RAL/HF à l'écran**.

Remarque : les lignes d'historique **déjà enregistrées** dans votre base gardent l'ancien texte (c'est un historique) ; `composer base` les régénère avec « RAL/HF ».

---

## 3. La base de données

```php
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202011552 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Mot de passe provisoire à changer à la première connexion';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD mot_de_passe_provisoire TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP mot_de_passe_provisoire');
    }
}
```


Une seule colonne : `mot_de_passe_provisoire` (0 ou 1), à 0 par défaut pour les comptes existants.

```php
    public function isMotDePasseProvisoire(): bool
    {
        return $this->motDePasseProvisoire;
    }

    public function setMotDePasseProvisoire(bool $provisoire): static
    {
        $this->motDePasseProvisoire = $provisoire;

        return $this;
    }

    public function isEnAttenteValidation(): bool
    {
        return $this->enAttenteValidation;
    }

    public function setEnAttenteValidation(bool $enAttente): static
    {
        $this->enAttenteValidation = $enAttente;

        return $this;
    }

    public function isChefDemande(): bool
    {
        return $this->chefDemande;
    }

    public function setChefDemande(bool $chefDemande): static
    {
        $this->chefDemande = $chefDemande;

        return $this;
    }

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

    public function estResponsableOuAdministration(): bool
    {
        return $this->role !== 'ROLE_DEMANDEUR';
    }

    public function getCreeLe
```


- `isMotDePasseProvisoire()` / `setMotDePasseProvisoire()` : lire et changer la case.
- `estResponsableOuAdministration()` : vrai pour tout rôle autre que « Demandeur ». C'est la règle d'entrée de l'espace responsables.

---

## 4. Les deux pages de connexion

### Le contrôleur

```php
<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/connexion', name: 'connexion')]
    public function connexion(AuthenticationUtils $authentification): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('accueil');
        }

        return $this->pageDeConnexion($authentification, 'collaborateurs');
    }

    #[Route('/espace-responsables', name: 'connexion_responsables')]
    public function connexionResponsables(AuthenticationUtils $authentification): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('a_valider');
        }

        return $this->pageDeConnexion($authentification, 'responsables');
    }

    #[Route('/deconnexion', name: 'deconnexion')]
    public function deconnexion(): never
    {
        throw new \LogicException('Cette méthode est interceptée par le pare-feu (logout dans security.yaml).');
    }

    private function pageDeConnexion(AuthenticationUtils $authentification, string $espace): Response
    {
        $erreur = $authentification->getLastAuthenticationError();
        $message = match (true) {
            $erreur === null => null,
            $erreur instanceof CustomUserMessageAccountStatusException => $erreur->getMessageKey(),
            $erreur instanceof InvalidCsrfTokenException => 'Le formulaire a expiré. Recommencez.',
            default => 'E-mail ou mot de passe incorrect.',
        };

        return $this->render('securite/connexion.html.twig', [
            'espace' => $espace,
            'dernierEmail' => $authentification->getLastUsername(),
            'erreur' => $message,
        ]);
    }
}
```


Deux adresses, **un seul gabarit** (`securite/connexion.html.twig`) qui change son titre selon la variable `espace`. Le calcul du message d'erreur est rangé dans `pageDeConnexion()` pour ne pas être écrit deux fois.

### Le gabarit

```twig
{% extends 'base_simple.html.twig' %}

{% block title %}Connexion{% endblock %}

{% block body %}
    <h1>{{ espace == 'responsables' ? 'Connexion responsables' : 'Connexion' }}</h1>
    {% if espace != 'responsables' %}
        <p class="muted">Accès réservé aux collaborateurs.</p>
    {% endif %}

    {% if erreur %}
        <div class="alert alert-error">{{ erreur }}</div>
    {% endif %}

    <form method="post" action="{{ path('connexion') }}" class="formulaire">
        <div class="champ">
            <label for="email">E-mail professionnel</label>
            <input class="input" type="email" id="email" name="email" value="{{ dernierEmail }}" autocomplete="username" required autofocus>
        </div>
        <div class="champ">
            <label for="motDePasse">Mot de passe</label>
            <input class="input" type="password" id="motDePasse" name="motDePasse" autocomplete="current-password" required>
        </div>
        <input type="hidden" name="_csrf_token" value="{{ csrf_token('authenticate') }}">
        {% if espace == 'responsables' %}
            <input type="hidden" name="espace" value="responsables">
            <input type="hidden" name="_failure_path" value="{{ path('connexion_responsables') }}">
            <input type="hidden" name="_target_path" value="{{ path('a_valider') }}">
        {% endif %}
        <button class="btn btn-primary btn-large" type="submit">Se connecter</button>
    </form>

    {% if espace != 'responsables' %}
        <p class="bas-de-carte">Pas encore de compte ? <a href="{{ path('inscription') }}">Créer un compte</a></p>
    {% endif %}
{% endblock %}
```


Les deux formulaires envoient le mot de passe au **même** endroit (`path('connexion')`) : c'est Symfony qui vérifie l'e-mail et le mot de passe, une seule fois, de la même façon. Dans l'espace responsables, trois champs cachés s'ajoutent :

| Champ caché | Rôle |
|---|---|
| `espace=responsables` | Dit à `VerificationCompte` de quel espace vient la personne |
| `_failure_path` | En cas d'erreur, Symfony revient sur `/espace-responsables` (et pas sur `/connexion`) |
| `_target_path` | En cas de succès, la personne arrive sur « À traiter » |

`_failure_path` et `_target_path` sont des noms **reconnus par Symfony** : aucun code n'est nécessaire pour les faire fonctionner.

### Le contrôle : `VerificationCompte`

```php
<?php

namespace App\Security;

use App\Entity\Utilisateur;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class VerificationCompte implements UserCheckerInterface
{
    public function __construct(private RequestStack $requetes)
    {
    }

    public function checkPreAuth(UserInterface $utilisateur): void
    {
        if ($utilisateur instanceof Utilisateur && $utilisateur->isEnAttenteValidation()) {
            throw new CustomUserMessageAccountStatusException("Votre compte est en attente de validation par l'administrateur.");
        }
        if ($utilisateur instanceof Utilisateur && !$utilisateur->isActif()) {
            throw new CustomUserMessageAccountStatusException("Ce compte est désactivé. Contactez l'administrateur.");
        }
    }

    public function checkPostAuth(UserInterface $utilisateur): void
    {
        $espace = $this->requetes->getCurrentRequest()?->request->get('espace');
        if ($espace === 'responsables' && $utilisateur instanceof Utilisateur && !$utilisateur->estResponsableOuAdministration()) {
            throw new CustomUserMessageAccountStatusException("Accès refusé : cet espace est réservé aux responsables.");
        }
    }
}
```


- `checkPreAuth()` (avant la vérification du mot de passe) : refuse un compte désactivé, comme avant.
- `checkPostAuth()` (après) : si la personne vient de l'espace responsables et que son compte est « Demandeur », la connexion est refusée avec un message clair. Ce contrôle est fait **après** le mot de passe : quelqu'un qui ne connaît pas le mot de passe ne peut pas savoir si un compte est demandeur ou non.

Un chef de département passe les deux contrôles par les deux pages : il peut donc utiliser l'espace collaborateurs pour faire ses propres FED.

### Les droits d'accès

```yaml
    access_control:
        - { path: ^/(connexion|inscription|deconnexion|espace-responsables), roles: PUBLIC_ACCESS }
        - { path: ^/(utilisateurs|departements|journal), roles: ROLE_ADMIN }
        - { path: ^/, roles: ROLE_USER }
```


`/espace-responsables` est ajouté aux pages publiques (il faut pouvoir l'ouvrir sans être connecté).

---

## 5. La première connexion : mot de passe, puis signature

### `PremiereConnexionSubscriber` (anciennement `SignatureObligatoireSubscriber`)

```php
<?php

namespace App\EventSubscriber;

use App\Entity\Utilisateur;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class PremiereConnexionSubscriber implements EventSubscriberInterface
{
    private const ROUTES_TOUJOURS_AUTORISEES = ['connexion', 'connexion_responsables', 'deconnexion', 'inscription', 'inscription_responsables'];

    public function __construct(private Security $security, private UrlGeneratorInterface $urls)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => 'verifier'];
    }

    public function verifier(RequestEvent $event): void
    {
        $utilisateur = $this->security->getUser();
        if (!$event->isMainRequest() || !$utilisateur instanceof Utilisateur) {
            return;
        }

        $route = (string) $event->getRequest()->attributes->get('_route');
        if ($route === '' || str_starts_with($route, '_') || in_array($route, self::ROUTES_TOUJOURS_AUTORISEES, true)) {
            return;
        }

        if ($utilisateur->isMotDePasseProvisoire()) {
            if ($route !== 'mot_de_passe') {
                $event->setResponse(new RedirectResponse($this->urls->generate('mot_de_passe')));
            }

            return;
        }

        if ($utilisateur->getSignature() === null && !in_array($route, ['signature', 'signature_enregistrer'], true)) {
            $event->setResponse(new RedirectResponse($this->urls->generate('signature')));
        }
    }
}
```


À **chaque** page demandée par une personne connectée :

1. Les pages de connexion, de déconnexion et d'inscription sont toujours permises.
2. Mot de passe provisoire ? → toute autre page renvoie vers « Choisissez votre mot de passe ».
3. Pas de signature ? → toute autre page renvoie vers « Ma signature ».

L'ordre compte : on ne demande pas une signature à quelqu'un qui n'a pas encore son propre mot de passe. Le fichier a été renommé car il ne gère plus seulement la signature.

### La page « Mon mot de passe »

```php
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
                $this->addFlash('success', 'Mot de passe enregistré.');

                return $this->redirectToRoute($utilisateur->estResponsableOuAdministration() ? 'a_valider' : 'accueil');
            }
        }

        return $this->render('securite/mot_de_passe.html.twig', [
            'provisoire' => $utilisateur->isMotDePasseProvisoire(),
            'erreurs' => $erreurs,
        ]);
    }
}
```


- Elle demande le mot de passe actuel (ou provisoire) : quelqu'un qui trouverait une session ouverte ne peut pas changer le mot de passe sans le connaître. `isPasswordValid()` compare avec la version chiffrée stockée.
- Le nouveau mot de passe suit la même règle que la création de compte (8 caractères, 1 chiffre) et doit être différent de l'actuel.
- Après l'enregistrement, la case « provisoire » repasse à 0.
- La page sert aussi à tout le monde, à tout moment : lien **« Mon mot de passe »** dans le menu, rubrique « Mon compte ».

```twig
{% extends 'base_simple.html.twig' %}

{% block title %}Mon mot de passe{% endblock %}

{% block body %}
    <h1>{{ provisoire ? 'Choisissez votre mot de passe' : 'Changer mon mot de passe' }}</h1>
    {% if provisoire %}
        <p class="muted">Votre compte a été créé par l'administrateur avec un mot de passe provisoire. Remplacez-le par un mot de passe que vous seul connaissez.</p>
    {% endif %}

    {% for message in app.flashes('success') %}<div class="alert alert-success">{{ message }}</div>{% endfor %}
    {% if erreurs.formulaire is defined %}<div class="alert alert-error">{{ erreurs.formulaire }}</div>{% endif %}

    <form method="post" class="formulaire">
        <input type="hidden" name="_token" value="{{ csrf_token('mot_de_passe') }}">
        <div class="champ">
            <label for="actuel">{{ provisoire ? 'Mot de passe provisoire' : 'Mot de passe actuel' }}</label>
            <input class="input" type="password" id="actuel" name="actuel" autocomplete="current-password" required autofocus>
            {% if erreurs.actuel is defined %}<span class="erreur">{{ erreurs.actuel }}</span>{% endif %}
        </div>
        <div class="champ">
            <label for="nouveau">Nouveau mot de passe</label>
            <input class="input" type="password" id="nouveau" name="nouveau" placeholder="8 caractères dont 1 chiffre" autocomplete="new-password" required>
            {% if erreurs.nouveau is defined %}<span class="erreur">{{ erreurs.nouveau }}</span>{% endif %}
        </div>
        <div class="champ">
            <label for="confirmation">Confirmer le nouveau mot de passe</label>
            <input class="input" type="password" id="confirmation" name="confirmation" autocomplete="new-password" required>
            {% if erreurs.confirmation is defined %}<span class="erreur">{{ erreurs.confirmation }}</span>{% endif %}
        </div>
        <button class="btn btn-primary btn-large">Enregistrer</button>
    </form>

    <p class="bas-de-carte">
        {% if provisoire %}<a href="{{ path('deconnexion') }}">Se déconnecter</a>{% else %}<a href="{{ path('accueil') }}">← Retour au tableau de bord</a>{% endif %}
    </p>
{% endblock %}
```


---

## 6. La création de compte par l'administrateur

### Le contrôleur (extraits de `UtilisateurController`)

```php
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

    #[Route('/utilisateurs/{id}', name: 'utilisateur_modifier'
```


```php
    private function motDePasseProvisoire(): string
    {
        $lettres = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        $motDePasse = 'Fin-';
        for ($i = 0; $i < 6; ++$i) {
            $motDePasse .= $lettres[random_int(0, strlen($lettres) - 1)];
        }

        return $motDePasse.random_int(10, 99);
    }
```


**`nouveau()`**

- Mêmes contrôles qu'à l'inscription (champs obligatoires, adresse du domaine de l'entreprise, adresse pas déjà utilisée).
- Le rôle est **choisi par l'administrateur** (Manager, RAL/HF, CFO, DG, Comptabilité, Administrateur… ou Demandeur).
- Case **« Chef de département »** : la personne devient le responsable, donc le N+1, du département choisi, via le service `Responsables` (voir plus bas). Le champ « N+1 du chef de département » indique qui signe **ses** FED.
- Le mot de passe est **généré** par `motDePasseProvisoire()` : `Fin-` + 6 lettres tirées au hasard + 2 chiffres, par exemple `Fin-mwQxrg64`. `random_int()` est le tirage au sort sûr de PHP ; les lettres ambiguës (`i`, `l`, `o`, `I`, `O`) sont exclues pour éviter les erreurs de recopie.
- Le mot de passe est affiché **une seule fois**, sur la page suivante. Il n'est stocké que chiffré : personne ne peut le relire ensuite, même l'administrateur.

**`reinitialiser()`** : bouton « Réinitialiser le mot de passe » dans la fiche d'un utilisateur, pour un mot de passe oublié. Même principe : nouveau mot de passe provisoire affiché une fois, à changer à la connexion suivante.

### Le formulaire

```twig
{% extends 'base.html.twig' %}

{% block title %}Nouveau compte{% endblock %}

{% block body %}
    <div class="page-head">
        <div>
            <h1>Nouveau compte</h1>
            <p class="muted">Collaborateurs, chefs de département, validateurs{{ app.user.estSuperAdmin ? ' et administrateurs' }}. La personne se connecte avec le mot de passe par défaut, puis doit choisir le sien.</p>
        </div>
        <a href="{{ path('utilisateurs') }}" class="btn btn-ghost">Retour à la liste</a>
    </div>

    {% if erreurs.formulaire is defined %}<div class="alert alert-error">{{ erreurs.formulaire }}</div>{% endif %}

    <form method="post" class="card sans-survol formulaire" style="max-width: 760px">
        <input type="hidden" name="_token" value="{{ csrf_token('utilisateur_nouveau') }}">

        <div class="partie">Identité</div>
        <div class="grille-2">
            <div class="champ">
                <label for="prenom">Prénom *</label>
                <input class="input" id="prenom" name="prenom" value="{{ saisie.prenom ?? '' }}">
                {% if erreurs.prenom is defined %}<span class="erreur">{{ erreurs.prenom }}</span>{% endif %}
            </div>
            <div class="champ">
                <label for="nom">Nom *</label>
                <input class="input" id="nom" name="nom" value="{{ saisie.nom ?? '' }}">
                {% if erreurs.nom is defined %}<span class="erreur">{{ erreurs.nom }}</span>{% endif %}
            </div>
            <div class="champ">
                <label for="email">E-mail professionnel *</label>
                <input class="input" type="email" id="email" name="email" value="{{ saisie.email ?? '' }}" placeholder="prenom.nom@{{ domaine }}">
                {% if erreurs.email is defined %}<span class="erreur">{{ erreurs.email }}</span>{% endif %}
            </div>
            <div class="champ">
                <label for="telephone">Téléphone</label>
                <input class="input" id="telephone" name="telephone" value="{{ saisie.telephone ?? '' }}">
            </div>
        </div>

        <div class="partie">Poste et droits</div>
        <div class="grille-2">
            <div class="champ">
                <label for="fonction">Fonction *</label>
                <input class="input" id="fonction" name="fonction" value="{{ saisie.fonction ?? '' }}" placeholder="Ex. Responsable Crédit">
                {% if erreurs.fonction is defined %}<span class="erreur">{{ erreurs.fonction }}</span>{% endif %}
            </div>
            <div class="champ">
                <label for="role">Rôle *</label>
                <select class="input" id="role" name="role">
                    {% for code, libelle in roles %}
                        <option value="{{ code }}" {{ (saisie.role ?? 'ROLE_DEMANDEUR') == code ? 'selected' }}>{{ libelle }}</option>
                    {% endfor %}
                </select>
                {% if erreurs.role is defined %}<span class="erreur">{{ erreurs.role }}</span>{% endif %}
            </div>
            <div class="champ">
                <label for="departement">Département *</label>
                <select class="input" id="departement" name="departement">
                    <option value="">Choisir…</option>
                    {% for dep in departements %}
                        <option value="{{ dep.id }}" {{ (saisie.departement ?? '') == dep.id ? 'selected' }}>{{ dep.nom }}{{ dep.responsable ? ' (responsable : ' ~ dep.responsable.nomComplet ~ ')' : ' (sans responsable)' }}</option>
                    {% endfor %}
                </select>
                {% if erreurs.departement is defined %}<span class="erreur">{{ erreurs.departement }}</span>{% endif %}
            </div>
            <div class="champ">
                <label for="n1">N+1 du chef de département</label>
                <select class="input" id="n1" name="n1">
                    <option value="">Aucun</option>
                    {% for r in responsables %}
                        <option value="{{ r.id }}" {{ (saisie.n1 ?? '') == r.id ? 'selected' }}>{{ r.nomComplet }} – {{ r.fonction }}</option>
                    {% endfor %}
                </select>
                <span class="aide">Uniquement si la case « Chef de département » est cochée : qui signe ses propres FED (par exemple la DG).</span>
            </div>
        </div>

        <div class="partie">Mot de passe par défaut</div>
        <div class="champ" style="max-width: 360px">
            <label for="motDePasse">Mot de passe par défaut *</label>
            <input class="input" id="motDePasse" name="motDePasse" value="{{ motDePasseSuggere }}" autocomplete="off">
            <span class="aide">Proposé automatiquement, modifiable (8 caractères dont 1 chiffre). À usage unique : l'utilisateur devra le remplacer à sa première connexion.</span>
            {% if erreurs.motDePasse is defined %}<span class="erreur">{{ erreurs.motDePasse }}</span>{% endif %}
        </div>

        <div class="partie">Options</div>
        <label class="case"><input type="checkbox" name="responsable" {{ saisie.responsable is defined ? 'checked' }}> Chef de département : devient le N+1 de tous les membres du département choisi (remplace le responsable actuel)</label>
        <label class="case"><input type="checkbox" name="facilities" {{ saisie.facilities is defined ? 'checked' }}> Membre de Facilities (effectue les achats et tire la FED finale)</label>
        <label class="case"><input type="checkbox" name="compteMenuesDepenses" {{ saisie.compteMenuesDepenses is defined ? 'checked' }}> Ouvrir un compte menues dépenses</label>

        <div class="actions">
            <a href="{{ path('utilisateurs') }}" class="btn btn-ghost">Annuler</a>
            <button class="btn btn-primary">Créer le compte</button>
        </div>
    </form>
{% endblock %}
```


### La page des identifiants

```twig
{% extends 'base.html.twig' %}

{% block title %}Identifiants{% endblock %}

{% block body %}
    <div class="page-head">
        <div>
            <h1>{{ nouveau ? 'Compte créé' : 'Mot de passe réinitialisé' }}</h1>
            <p class="muted">{{ u.nomComplet }} · {{ u.roleLibelle }} · {{ u.departement }}{{ u.estResponsable ? ' · chef de département' }}</p>
        </div>
    </div>

    <div class="card sans-survol signature-carte">
        <div class="alert alert-warning">
            <b>Notez ces identifiants maintenant : le mot de passe ne sera plus jamais affiché.</b>
            <p>Transmettez-les à la personne. À sa première connexion, elle devra choisir son propre mot de passe, puis enregistrer sa signature.</p>
        </div>
        <div class="kv">
            <div><span>Adresse de connexion</span><b>{{ url(u.estResponsableOuAdministration ? 'connexion_responsables' : 'connexion') }}</b></div>
            <div><span>E-mail</span><b>{{ u.email }}</b></div>
            <div><span>Mot de passe provisoire</span><b class="ref" style="font-size:16px">{{ motDePasse }}</b></div>
        </div>
        <div class="groupe-boutons">
            <a href="{{ path('utilisateurs') }}" class="btn btn-primary">Retour à la liste</a>
            <a href="{{ path('utilisateur_modifier', {id: u.id}) }}" class="btn btn-ghost">Voir le compte</a>
        </div>
    </div>
{% endblock %}
```


La fonction Twig `url()` (et non `path()`) donne l'adresse **complète** (`http://…/espace-responsables`), prête à être copiée dans un message. L'adresse proposée dépend du rôle : espace responsables pour un compte à pouvoir, espace collaborateurs pour un demandeur.

Dans la liste des utilisateurs, un badge « Mot de passe provisoire » montre qui ne s'est pas encore connecté.

### Le service `Responsables`

```php
<?php

namespace App\Service;

use App\Entity\Departement;
use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;

class Responsables
{
    public function __construct(
        private EntityManagerInterface $em,
        private Circuit $circuit,
        private UtilisateurRepository $utilisateurs,
    ) {
    }

    public function designer(Departement $departement, ?Utilisateur $responsable, Utilisateur $administrateur): int
    {
        $ancien = $departement->getResponsable();
        if ($ancien && $ancien !== $responsable) {
            $ancien->setN1DuResponsable(null);
        }
        if ($responsable && $responsable->getRole() === 'ROLE_DEMANDEUR') {
            $responsable->setRole('ROLE_MANAGER');
        }
        $departement->setResponsable($responsable);
        $this->em->flush();

        return $this->circuit->reattribuerN1($this->utilisateurs->findBy(['departement' => $departement]), $administrateur);
    }
}
```


Désigner le chef d'un département se fait maintenant à **deux** endroits : la page Départements et la création de compte. Plutôt que de copier ces lignes, elles sont rangées dans un service appelé par les deux. Elles font la même chose qu'à l'étape précédente : l'ancien responsable perd son N+1 manuel, un « Demandeur » devient « Manager », et les FED en attente suivent le nouveau N+1.

---

## 7. La commande `app:creer-admin --par-defaut`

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


- Sans option : la commande pose les questions, comme avant.
- Avec `--par-defaut` : elle crée directement `admin@<domaine>` avec `Admin2026`, et coche « mot de passe provisoire ». Le domaine vient de `APP_DOMAINE_EMAIL` dans `.env.local`.
- `MOT_DE_PASSE_PAR_DEFAUT` est une constante réutilisée par les données de démonstration : le mot de passe par défaut n'est écrit qu'à un seul endroit du code.

---

## 8. Ce qui a été testé

- L'administrateur par défaut se connecte par l'espace responsables : il est obligé de changer `Admin2026` (refus d'un mauvais mot de passe actuel et d'un mot de passe identique), puis d'enregistrer sa signature ; pendant ce temps, toute autre page le renvoie vers le changement de mot de passe.
- Il crée un chef de département pour REMEDIAL : le formulaire vide est refusé avec les bons messages ; une fois créé, le mot de passe provisoire s'affiche, Ange Konan devient responsable de REMEDIAL avec la DG comme N+1.
- Un demandeur (Awa) est refusé dans l'espace responsables, avec le message, et entre normalement par l'espace collaborateurs.
- Le nouveau chef entre par l'espace collaborateurs (autorisé), doit changer son mot de passe puis enregistrer sa signature.
- Réinitialisation du mot de passe de Fatou : l'ancien ne marche plus, le provisoire oblige à en choisir un nouveau.
- Les pages affichent « RAL/HF » et plus jamais « RAF/HF ».
- Tous les parcours des étapes précédentes fonctionnent toujours.
