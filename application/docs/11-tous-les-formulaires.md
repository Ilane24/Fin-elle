# Tous les formulaires du site : où ils sont et comment les modifier

Ce document rassemble **le code complet de chaque formulaire** de l'application : la page (Twig, dans `templates/`), le code qui la traite (contrôleur PHP, dans `src/Controller/`) et, s'il y en a, le JavaScript (dans `public/js/`). Le style (couleurs, tailles) est commun à tout le site, dans `public/css/app.css`.

## Sommaire

| N° | Formulaire | Adresse | Pour qui |
|---|---|---|---|
| 1 | Connexion (collaborateurs et responsables) | `/connexion` et `/espace-responsables` | Tout le monde |
| 2 | Créer un compte (collaborateurs) | `/inscription` | Tout le monde (compte Demandeur) |
| 3 | Créer un compte responsable (lien secret) | `/inscription-responsables/<clé>` | Personnes ayant le lien ; compte à valider |
| 4 | Mon mot de passe (et mot de passe par défaut à remplacer) | `/mon-mot-de-passe` | Toute personne connectée |
| 5 | Ma signature (3 essais) | `/ma-signature` | Toute personne connectée, obligatoire à la première connexion |
| 6 | Nouvelle demande (FED) et correction après rejet | `/demandes/nouvelle` et `/demandes/<n°>/corriger` | Toute personne dont le département a un N+1 |
| 7 | Les formulaires de validation d'une demande | `/demandes/<n°>` | La personne attendue à l'étape en cours |
| 8 | Administration : nouveau compte | `/utilisateurs/nouveau` | Administrateurs |
| 9 | Administration : modifier un compte et réinitialiser le mot de passe | `/utilisateurs/<n°>` | Administrateurs |
| 10 | Administration : liste des utilisateurs, liens d'inscription, demandes en attente | `/utilisateurs` | Administrateurs |
| 11 | Administration : départements | `/departements` | Administrateurs |
| 12 | Notifications : « Tout marquer comme lu » | `/notifications` | Toute personne connectée |

---

## Avant de modifier : comment un formulaire fonctionne

Chaque formulaire a **deux moitiés** qui doivent toujours correspondre :

```
templates/…/page.html.twig                  src/Controller/…Controller.php
<input name="fonction" …>      ──POST──▶     $champ('fonction')   (lecture)
                                             if ($champ('fonction') === '') { $erreurs['fonction'] = '…'; }   (vérification)
                                             $utilisateur->setFonction($champ('fonction'));                    (enregistrement)
{% if erreurs.fonction is defined %}  ◀──── message d'erreur renvoyé à la page
```

Le lien entre les deux, c'est **l'attribut `name`** du champ dans la page : il doit être écrit exactement pareil dans le contrôleur.

### Changer un texte (titre, libellé, phrase d'aide, bouton)

Uniquement dans le fichier **`.html.twig`**. Exemple, dans `templates/inscription/index.html.twig` :

```twig
<label for="fonction">Fonction *</label>          ← le texte affiché, modifiable librement
<input class="input" id="fonction" name="fonction" …>   ← ne pas toucher à name sans changer le contrôleur
```

Rechargez la page : la modification apparaît tout de suite (en mode développement).

### Rendre un champ obligatoire ou facultatif

Dans le **contrôleur**, ajoutez ou supprimez la vérification, puis mettez à jour l'étoile `*` du libellé dans la page :

```php
if ($champ('telephone') === '') {
    $erreurs['telephone'] = 'Saisissez votre téléphone.';
}
```

et, dans la page, sous le champ :

```twig
{% if erreurs.telephone is defined %}<span class="erreur">{{ erreurs.telephone }}</span>{% endif %}
```

### Retirer un champ

1. Supprimez le bloc `<div class="champ">…</div>` dans la page.
2. Supprimez les lignes qui le lisent et le vérifient dans le contrôleur (cherchez son `name`).
3. Si la colonne correspondante de la base ne sert plus nulle part, on peut la laisser : elle ne gêne pas. (La supprimer demande une migration, voir ci-dessous.)

### Ajouter un nouveau champ qui doit être enregistré (exemple complet)

Exemple : ajouter un « Poste téléphonique interne » à la création de compte collaborateur.

**1. La base de données** : ajoutez la propriété dans `src/Entity/Utilisateur.php`, avec ses deux méthodes :

```php
#[ORM\Column(length: 10, nullable: true)]
private ?string $posteInterne = null;

public function getPosteInterne(): ?string
{
    return $this->posteInterne;
}

public function setPosteInterne(?string $posteInterne): static
{
    $this->posteInterne = $posteInterne;

    return $this;
}
```

puis, dans le Terminal :

```bash
php bin/console make:migration                 # écrit le script SQL (ALTER TABLE utilisateur ADD poste_interne …)
php bin/console doctrine:migrations:migrate    # l'exécute sur la base
```

**2. La page** (`templates/inscription/index.html.twig`), dans une grille `grille-2` :

```twig
<div class="champ">
    <label for="posteInterne">Poste interne</label>
    <input class="input" id="posteInterne" name="posteInterne" value="{{ saisie.posteInterne ?? '' }}" placeholder="Ex. 2145">
</div>
```

`value="{{ saisie.posteInterne ?? '' }}"` garde ce qui a été tapé si le formulaire est réaffiché à cause d'une erreur.

**3. Le contrôleur** (`src/Controller/InscriptionController.php`), là où l'utilisateur est rempli :

```php
->setPosteInterne($champ('posteInterne') ?: null)
```

(`?: null` : une case vide est enregistrée comme « rien » plutôt que comme un texte vide.)

**4. L'afficher ailleurs** (facultatif), par exemple dans la liste des utilisateurs : `{{ u.posteInterne }}`.

### Vérifier après une modification

```bash
php bin/console lint:twig templates     # vérifie l'écriture des pages Twig
php -l src/Controller/InscriptionController.php   # vérifie l'écriture d'un fichier PHP
```

puis testez le formulaire dans le navigateur, **avec et sans erreur**.

### Deux règles de sécurité à ne pas casser

- Chaque formulaire contient un champ caché `_token` (`csrf_token('…')`) vérifié par `isCsrfTokenValid('…')` dans le contrôleur : le nom entre guillemets doit être **le même** des deux côtés. Ne le supprimez pas : il empêche un autre site d'envoyer le formulaire à votre place.
- Les vérifications importantes (montants, droits, rôles) sont **toujours faites dans le contrôleur**, même si la page les fait déjà en JavaScript : un utilisateur malin peut modifier la page dans son navigateur, pas le serveur.

---

## 1. Connexion (collaborateurs et responsables)

- **Adresse** : `/connexion` et `/espace-responsables`
- **Pour qui** : Tout le monde

Une seule page Twig pour les deux espaces ; c'est Symfony qui vérifie l'e-mail et le mot de passe (réglages `form_login` de `config/packages/security.yaml`). Les noms des champs `email` et `motDePasse` sont déclarés dans `security.yaml` (`username_parameter`, `password_parameter`) : si vous les renommez dans la page, renommez-les aussi là.

Fichier : `templates/securite/connexion.html.twig`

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

Fichier : `src/Controller/SecurityController.php`

```php
<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    #[Route('/connexion', name: 'connexion')]
    public function connexion(Request $request, AuthenticationUtils $authentification): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('accueil');
        }

        return $this->pageDeConnexion($request, $authentification, 'collaborateurs');
    }

    #[Route('/espace-responsables', name: 'connexion_responsables')]
    public function connexionResponsables(Request $request, AuthenticationUtils $authentification): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('a_valider');
        }

        return $this->pageDeConnexion($request, $authentification, 'responsables');
    }

    #[Route('/deconnexion', name: 'deconnexion')]
    public function deconnexion(): never
    {
        throw new \LogicException('Cette méthode est interceptée par le pare-feu (logout dans security.yaml).');
    }

    private function pageDeConnexion(Request $request, AuthenticationUtils $authentification, string $espace): Response
    {
        $erreur = $authentification->getLastAuthenticationError();
        $message = match (true) {
            $erreur === null => $request->query->has('expiree') ? 'Votre session a expiré après une période d\'inactivité. Reconnectez-vous.' : null,
            $erreur instanceof TooManyLoginAttemptsAuthenticationException => 'Trop de tentatives de connexion. Pour votre sécurité, réessayez dans 15 minutes.',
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

Fichier : `src/Security/VerificationCompte.php`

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

---

## 2. Créer un compte (collaborateurs)

- **Adresse** : `/inscription`
- **Pour qui** : Tout le monde (compte Demandeur)

Le N+1 n'est pas saisi : il s'affiche à partir du département (script `inscription.js`).

Fichier : `templates/inscription/index.html.twig`

```twig
{% extends 'base_simple.html.twig' %}

{% block title %}Créer un compte{% endblock %}
{% block largeur %}carte-large{% endblock %}

{% block javascripts %}
    <script src="{{ asset('js/inscription.js') }}" defer></script>
{% endblock %}

{% macro erreur(erreurs, nom) %}
    {% if erreurs[nom] is defined %}<span class="erreur">{{ erreurs[nom] }}</span>{% endif %}
{% endmacro %}

{% block body %}
    {% import _self as f %}
    <h1>Créer un compte</h1>
    <p class="muted">Les champs marqués * sont obligatoires.</p>

    {% if erreurs.formulaire is defined %}
        <div class="alert alert-error">{{ erreurs.formulaire }}</div>
    {% endif %}

    <form method="post" class="formulaire" novalidate>
        <h2 class="partie">Identification</h2>
        <div class="grille-2">
            <div class="champ">
                <label for="nom">Nom *</label>
                <input class="input" id="nom" name="nom" value="{{ saisie.nom ?? '' }}">
                {{ f.erreur(erreurs, 'nom') }}
            </div>
            <div class="champ">
                <label for="prenom">Prénom *</label>
                <input class="input" id="prenom" name="prenom" value="{{ saisie.prenom ?? '' }}">
                {{ f.erreur(erreurs, 'prenom') }}
            </div>
            <div class="champ">
                <label for="email">E-mail professionnel *</label>
                <input class="input" type="email" id="email" name="email" value="{{ saisie.email ?? '' }}" placeholder="prenom.nom@{{ domaine }}">
                {{ f.erreur(erreurs, 'email') }}
            </div>
            <div class="champ">
                <label for="telephone">Téléphone</label>
                <input class="input" id="telephone" name="telephone" value="{{ saisie.telephone ?? '' }}" placeholder="+225 00 00 00 00 00">
            </div>
        </div>

        <h2 class="partie">Compte</h2>
        <div class="grille-2">
            <div class="champ">
                <label for="fonction">Fonction *</label>
                <input class="input" id="fonction" name="fonction" value="{{ saisie.fonction ?? '' }}" placeholder="Ex. Assistante administrative">
                {{ f.erreur(erreurs, 'fonction') }}
            </div>
            <div class="champ">
                <label for="departement">Département *</label>
                <select class="input" id="departement" name="departement" data-departement>
                    <option value="">Choisir…</option>
                    {% for d in departements %}
                        <option value="{{ d.id }}" data-responsable="{{ d.responsable ? d.responsable.nomComplet ~ ' – ' ~ d.responsable.fonction }}" {{ (saisie.departement ?? '') == d.id ? 'selected' }}>{{ d.nom }}</option>
                    {% endfor %}
                </select>
                {{ f.erreur(erreurs, 'departement') }}
            </div>
            <div class="champ pleine-largeur">
                <span class="partie-libelle">Supérieur hiérarchique (N+1)</span>
                <b id="n1">Choisissez d'abord le département</b>
                <span class="aide">Votre N+1 est le responsable du département choisi : c'est lui qui signera vos FED.</span>
            </div>
            <div class="champ">
                <label for="motDePasse">Mot de passe *</label>
                <input class="input" type="password" id="motDePasse" name="motDePasse" placeholder="8 caractères dont 1 chiffre" autocomplete="new-password">
                {{ f.erreur(erreurs, 'motDePasse') }}
            </div>
            <div class="champ">
                <label for="confirmation">Confirmation *</label>
                <input class="input" type="password" id="confirmation" name="confirmation" autocomplete="new-password">
                {{ f.erreur(erreurs, 'confirmation') }}
            </div>
        </div>

        <h2 class="partie">Option</h2>
        <label class="option">
            <input type="checkbox" name="compteMenuesDepenses" {{ saisie.compteMenuesDepenses is defined ? 'checked' }}>
            <span><b>Compte menues dépenses</b><br><span class="muted">Obligatoire pour effectuer une menue dépense.</span></span>
        </label>

        <input type="hidden" name="_token" value="{{ csrf_token('inscription') }}">
        <button class="btn btn-primary btn-large" type="submit">Créer mon compte</button>
    </form>

    <p class="bas-de-carte">Déjà inscrit(e) ? <a href="{{ path('connexion') }}">Se connecter</a></p>
{% endblock %}
```

Fichier : `src/Controller/InscriptionController.php`

```php
<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\DepartementRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class InscriptionController extends AbstractController
{
    #[Route('/inscription', name: 'inscription')]
    public function inscription(
        Request $request,
        DepartementRepository $departements,
        UtilisateurRepository $utilisateurs,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $em,
        Security $security,
        #[Autowire('%env(APP_DOMAINE_EMAIL)%')] string $domaine,
    ): Response {
        $saisie = $request->request->all();
        $erreurs = [];

        if ($request->isMethod('POST')) {
            $champ = fn (string $nom): string => trim((string) ($saisie[$nom] ?? ''));
            $departement = $departements->find((int) $champ('departement'));
            $email = mb_strtolower($champ('email'));

            if (!$this->isCsrfTokenValid('inscription', $champ('_token'))) {
                $erreurs['formulaire'] = 'Le formulaire a expiré. Rechargez la page et recommencez.';
            }
            if ($champ('nom') === '') {
                $erreurs['nom'] = 'Saisissez votre nom.';
            }
            if ($champ('prenom') === '') {
                $erreurs['prenom'] = 'Saisissez votre prénom.';
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erreurs['email'] = 'Saisissez une adresse e-mail valide.';
            } elseif (!str_ends_with($email, '@'.$domaine)) {
                $erreurs['email'] = 'Utilisez votre adresse @'.$domaine.'.';
            } elseif ($utilisateurs->findOneBy(['email' => $email])) {
                $erreurs['email'] = 'Un compte existe déjà avec cette adresse.';
            }
            if ($champ('fonction') === '') {
                $erreurs['fonction'] = 'Saisissez votre fonction.';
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
                $utilisateur = new Utilisateur();
                $utilisateur
                    ->setNom($champ('nom'))
                    ->setPrenom($champ('prenom'))
                    ->setTelephone($champ('telephone') ?: null)
                    ->setEmail($email)
                    ->setFonction($champ('fonction'))
                    ->setDepartement($departement)
                    ->setMotDePasse($hasher->hashPassword($utilisateur, $champ('motDePasse')));
                if (isset($saisie['compteMenuesDepenses'])) {
                    $utilisateur->ouvrirCompteMenuesDepenses($utilisateurs->prochainNumeroCompteMd());
                }

                $em->persist($utilisateur);
                $em->flush();

                $security->login($utilisateur, 'form_login', 'main');
                $this->addFlash('success', $departement->getResponsable()
                    ? 'Compte créé. Enregistrez maintenant votre signature.'
                    : "Compte créé. Votre département n'a pas encore de responsable (N+1) : pour chaque FED, vous choisirez la personne qui la valide.");

                return $this->redirectToRoute('signature');
            }
        }

        return $this->render('inscription/index.html.twig', [
            'departements' => $departements->findBy([], ['nom' => 'ASC']),
            'saisie' => $saisie,
            'erreurs' => $erreurs,
            'domaine' => $domaine,
        ]);
    }
}
```

Fichier : `public/js/inscription.js`

```javascript
document.addEventListener('DOMContentLoaded', () => {
    const departement = document.querySelector('[data-departement]');
    const n1 = document.getElementById('n1');

    const afficherN1 = () => {
        const choix = departement.selectedOptions[0];
        if (departement.value === '') {
            n1.textContent = "Choisissez d'abord le département";
        } else if (choix.dataset.responsable) {
            n1.textContent = choix.dataset.responsable;
        } else {
            n1.textContent = "Pas encore de responsable : l'administrateur en désignera un.";
        }
    };

    departement.addEventListener('change', afficherN1);
    afficherN1();
});
```

---

## 3. Créer un compte responsable (lien secret)

- **Adresse** : `/inscription-responsables/<clé>`
- **Pour qui** : Personnes ayant le lien ; compte à valider

Fichier : `templates/inscription/responsables.html.twig`

```twig
{% extends 'base_simple.html.twig' %}

{% block title %}Compte responsable{% endblock %}
{% block largeur %}carte-large{% endblock %}

{% macro erreur(erreurs, nom) %}
    {% if erreurs[nom] is defined %}<span class="erreur">{{ erreurs[nom] }}</span>{% endif %}
{% endmacro %}

{% block body %}
    {% import _self as f %}
    <h1>Créer un compte responsable</h1>
    <p class="muted">Les champs marqués * sont obligatoires.</p>

    {% if aucunAdministrateur %}
        <div class="alert alert-warning"><b>Aucun administrateur n'existe encore.</b><p>Le compte créé maintenant deviendra le premier administrateur de Fin'Elle et sera actif immédiatement.</p></div>
    {% else %}
        <p class="muted">Votre compte sera actif après validation par l'administrateur.</p>
    {% endif %}
    {% if erreurs.formulaire is defined %}<div class="alert alert-error">{{ erreurs.formulaire }}</div>{% endif %}

    <form method="post" class="formulaire" novalidate>
        <h2 class="partie">Identification</h2>
        <div class="grille-2">
            <div class="champ">
                <label for="nom">Nom *</label>
                <input class="input" id="nom" name="nom" value="{{ saisie.nom ?? '' }}">
                {{ f.erreur(erreurs, 'nom') }}
            </div>
            <div class="champ">
                <label for="prenom">Prénom *</label>
                <input class="input" id="prenom" name="prenom" value="{{ saisie.prenom ?? '' }}">
                {{ f.erreur(erreurs, 'prenom') }}
            </div>
            <div class="champ">
                <label for="email">E-mail professionnel *</label>
                <input class="input" type="email" id="email" name="email" value="{{ saisie.email ?? '' }}" placeholder="prenom.nom@{{ domaine }}">
                {{ f.erreur(erreurs, 'email') }}
            </div>
            <div class="champ">
                <label for="telephone">Téléphone</label>
                <input class="input" id="telephone" name="telephone" value="{{ saisie.telephone ?? '' }}" placeholder="+225 00 00 00 00 00">
            </div>
        </div>

        <h2 class="partie">Poste</h2>
        <div class="grille-2">
            <div class="champ">
                <label for="fonction">Fonction *</label>
                <input class="input" id="fonction" name="fonction" value="{{ saisie.fonction ?? '' }}" placeholder="Ex. Responsable Crédit">
                {{ f.erreur(erreurs, 'fonction') }}
            </div>
            <div class="champ">
                <label for="role">Rôle *</label>
                <select class="input" id="role" name="role" {{ aucunAdministrateur ? 'disabled' }}>
                    {% for code, libelle in roles %}
                        <option value="{{ code }}" {{ (saisie.role ?? (aucunAdministrateur ? 'ROLE_ADMIN' : 'ROLE_MANAGER')) == code ? 'selected' }}>{{ libelle }}</option>
                    {% endfor %}
                </select>
                {% if aucunAdministrateur %}<input type="hidden" name="role" value="ROLE_ADMIN">{% endif %}
                {{ f.erreur(erreurs, 'role') }}
            </div>
            <div class="champ">
                <label for="departement">Département *</label>
                <select class="input" id="departement" name="departement">
                    <option value="">Choisir…</option>
                    {% for d in departements %}
                        <option value="{{ d.id }}" {{ (saisie.departement ?? '') == d.id ? 'selected' }}>{{ d.nom }}</option>
                    {% endfor %}
                </select>
                {{ f.erreur(erreurs, 'departement') }}
            </div>
            <div class="champ">
                <label for="n1">Mon propre N+1 (si je suis chef de département)</label>
                <select class="input" id="n1" name="n1">
                    <option value="">Aucun / je ne sais pas</option>
                    {% for r in responsables %}
                        <option value="{{ r.id }}" {{ (saisie.n1 ?? '') == r.id ? 'selected' }}>{{ r.nomComplet }} – {{ r.fonction }}</option>
                    {% endfor %}
                </select>
                <span class="aide">La personne qui signera vos propres FED (par exemple la Direction Générale).</span>
            </div>
        </div>
        <label class="option">
            <input type="checkbox" name="chef" {{ saisie.chef is defined ? 'checked' }}>
            <span><b>Je suis chef de ce département</b><br><span class="muted">Vous deviendrez le N+1 de tous ses membres et validerez leurs FED (après validation de votre compte).</span></span>
        </label>

        <h2 class="partie">Mot de passe</h2>
        <div class="grille-2">
            <div class="champ">
                <label for="motDePasse">Mot de passe *</label>
                <input class="input" type="password" id="motDePasse" name="motDePasse" placeholder="8 caractères dont 1 chiffre" autocomplete="new-password">
                {{ f.erreur(erreurs, 'motDePasse') }}
            </div>
            <div class="champ">
                <label for="confirmation">Confirmer le mot de passe *</label>
                <input class="input" type="password" id="confirmation" name="confirmation" autocomplete="new-password">
                {{ f.erreur(erreurs, 'confirmation') }}
            </div>
        </div>

        <input type="hidden" name="_token" value="{{ csrf_token('inscription_responsables') }}">
        <button class="btn btn-primary btn-large" type="submit">Créer mon compte responsable</button>
    </form>

    <p class="bas-de-carte">Déjà inscrit(e) ? <a href="{{ path('connexion_responsables') }}">Se connecter</a></p>
{% endblock %}
```

Fichier : `src/Controller/InscriptionResponsableController.php`

```php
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

        $roles = array_diff_key(Utilisateur::ROLES, ['ROLE_DEMANDEUR' => true]);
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
                $premierAdministrateur = $utilisateurs->count(['role' => 'ROLE_ADMIN', 'actif' => true]) === 0;
                $utilisateur = (new Utilisateur())
                    ->setNom($champ('nom'))
                    ->setPrenom($champ('prenom'))
                    ->setTelephone($champ('telephone') ?: null)
                    ->setEmail($email)
                    ->setFonction($champ('fonction'))
                    ->setRole($premierAdministrateur ? 'ROLE_ADMIN' : $champ('role'))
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
                    $journal->noter('Création du premier administrateur par le lien responsables', $email);
                    $this->addFlash('success', 'Vous êtes le premier administrateur de Fin\'Elle. Enregistrez maintenant votre signature.');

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
            'aucunAdministrateur' => $utilisateurs->count(['role' => 'ROLE_ADMIN', 'actif' => true]) === 0,
        ]);
    }
}
```

---

## 4. Mon mot de passe (et mot de passe par défaut à remplacer)

- **Adresse** : `/mon-mot-de-passe`
- **Pour qui** : Toute personne connectée

Fichier : `templates/securite/mot_de_passe.html.twig`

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

Fichier : `src/Controller/MotDePasseController.php`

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

---

## 5. Ma signature (3 essais)

- **Adresse** : `/ma-signature`
- **Pour qui** : Toute personne connectée, obligatoire à la première connexion

Le dessin se fait en JavaScript (`signature.js`) ; les 3 essais sont envoyés au serveur dans un champ caché `essais`.

Fichier : `templates/signature/enregistrer.html.twig`

```twig
{% extends 'base_simple.html.twig' %}

{% block title %}Enregistrez votre signature{% endblock %}
{% block largeur %}carte-large{% endblock %}

{% block javascripts %}
    <script src="{{ asset('js/signature.js') }}" defer></script>
{% endblock %}

{% block body %}
    <h1>Enregistrez votre signature</h1>
    <p class="muted">Étape obligatoire, {{ app.user.prenom }}. Votre signature sera ensuite apposée automatiquement à chaque validation.</p>

    <ol class="etapes" id="etapes">
        <li class="en-cours">Essai 1</li>
        <li>Essai 2</li>
        <li>Essai 3</li>
    </ol>

    <div class="consignes">
        <div class="carte-consigne"><b>Signez comme sur papier</b><span>À la souris ou au stylet.</span></div>
        <div class="carte-consigne"><b>Signez en grand</b><span>Utilisez bien l'espace de signature.</span></div>
        <div class="carte-consigne"><b>Signez trois fois</b><span>Nous gardons automatiquement la plus représentative.</span></div>
    </div>

    <div class="zone-essai">
        <div>
            <h2 id="titreEssai">Essai 1 sur 3</h2>
            <canvas class="pad" id="pad"></canvas>
            <div class="sous-pad">
                <span class="erreur" id="erreurEssai"></span>
                <button type="button" class="btn btn-ghost" id="effacer">Effacer</button>
            </div>
        </div>
        <div class="vignettes" id="vignettes">
            <h3 class="muted">Vos essais</h3>
        </div>
    </div>

    <form method="post" action="{{ path('signature_enregistrer') }}" id="formulaireSignature">
        <input type="hidden" name="essais" id="essais">
        <input type="hidden" name="_token" value="{{ csrf_token('signature') }}">
        <div class="actions">
            <a href="{{ path('deconnexion') }}">Terminer plus tard (se déconnecter)</a>
            <button type="button" class="btn btn-primary" id="valider" disabled>Valider l'essai 1</button>
        </div>
    </form>
{% endblock %}
```

Fichier : `src/Controller/SignatureController.php`

```php
<?php

namespace App\Controller;

use App\Entity\SignatureReference;
use App\Entity\Utilisateur;
use App\Service\ChiffrementSignature;
use App\Service\ComparaisonSignatures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SignatureController extends AbstractController
{
    private const TAILLE_MAX_IMAGE = 500000;

    #[Route('/ma-signature', name: 'signature', methods: ['GET'])]
    public function afficher(ChiffrementSignature $chiffrement): Response
    {
        /** @var Utilisateur $utilisateur */
        $utilisateur = $this->getUser();
        $signature = $utilisateur->getSignature();

        if ($signature === null) {
            return $this->render('signature/enregistrer.html.twig');
        }

        return $this->render('signature/afficher.html.twig', [
            'image' => $chiffrement->dechiffrer($signature->getImageChiffree(), $utilisateur),
            'signature' => $signature,
        ]);
    }

    #[Route('/ma-signature', name: 'signature_enregistrer', methods: ['POST'])]
    public function enregistrer(
        Request $request,
        ComparaisonSignatures $comparaison,
        ChiffrementSignature $chiffrement,
        EntityManagerInterface $em,
    ): Response {
        /** @var Utilisateur $utilisateur */
        $utilisateur = $this->getUser();

        if ($utilisateur->getSignature() !== null) {
            return $this->redirectToRoute('signature');
        }
        if (!$this->isCsrfTokenValid('signature', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Recommencez.');

            return $this->redirectToRoute('signature');
        }

        $essais = json_decode((string) $request->request->get('essais'), true);
        if (!$this->essaisValides($essais)) {
            $this->addFlash('error', 'Les trois essais sont obligatoires. Recommencez.');

            return $this->redirectToRoute('signature');
        }

        $retenu = $comparaison->choisirEssai(array_column($essais, 'traits'));
        $essai = $essais[$retenu];

        $signature = new SignatureReference(
            $utilisateur,
            $chiffrement->chiffrer($essai['image'], $utilisateur),
            $chiffrement->chiffrer(json_encode($essai['traits']), $utilisateur),
            $retenu + 1,
        );
        $em->persist($signature);
        $em->flush();

        $this->addFlash('success', sprintf('Signature enregistrée : nous avons gardé votre essai %d, le plus représentatif.', $retenu + 1));

        return $this->redirectToRoute('accueil');
    }

    private function essaisValides(mixed $essais): bool
    {
        if (!is_array($essais) || count($essais) !== 3) {
            return false;
        }
        foreach ($essais as $essai) {
            $image = $essai['image'] ?? '';
            $traits = $essai['traits'] ?? [];
            if (!is_string($image) || !str_starts_with($image, 'data:image/png;base64,') || strlen($image) > self::TAILLE_MAX_IMAGE) {
                return false;
            }
            if (!is_array($traits) || $traits === []) {
                return false;
            }
            foreach ($traits as $trait) {
                if (!is_array($trait) || $trait === []) {
                    return false;
                }
                foreach ($trait as $point) {
                    if (!is_array($point) || count($point) !== 2 || !is_numeric($point[0]) || !is_numeric($point[1])) {
                        return false;
                    }
                }
            }
        }

        return true;
    }
}
```

Fichier : `public/js/signature.js`

```javascript
document.addEventListener('DOMContentLoaded', () => {
    const pad = document.querySelector('#pad');
    const crayon = pad.getContext('2d');
    const boutonValider = document.querySelector('#valider');
    const formulaire = document.querySelector('#formulaireSignature');
    const essais = [null, null, null];
    let essaiEnCours = 0;
    let traits = [];
    let enTrainDeDessiner = false;

    const ratio = window.devicePixelRatio || 1;
    pad.width = pad.clientWidth * ratio;
    pad.height = pad.clientHeight * ratio;
    crayon.scale(ratio, ratio);
    crayon.lineWidth = 2.2;
    crayon.lineCap = 'round';
    crayon.lineJoin = 'round';
    crayon.strokeStyle = '#2F3437';

    const position = (evenement) => {
        const cadre = pad.getBoundingClientRect();
        return [Math.round(evenement.clientX - cadre.left), Math.round(evenement.clientY - cadre.top)];
    };

    const redessiner = () => {
        crayon.clearRect(0, 0, pad.width, pad.height);
        traits.forEach((trait) => {
            crayon.beginPath();
            trait.forEach(([x, y], i) => (i === 0 ? crayon.moveTo(x, y) : crayon.lineTo(x, y)));
            crayon.stroke();
        });
        boutonValider.disabled = traits.length === 0;
    };

    pad.addEventListener('pointerdown', (evenement) => {
        enTrainDeDessiner = true;
        traits.push([position(evenement)]);
        pad.setPointerCapture(evenement.pointerId);
    });
    pad.addEventListener('pointermove', (evenement) => {
        if (!enTrainDeDessiner) {
            return;
        }
        traits.at(-1).push(position(evenement));
        redessiner();
    });
    pad.addEventListener('pointerup', () => {
        enTrainDeDessiner = false;
        redessiner();
    });

    document.querySelector('#effacer').addEventListener('click', () => {
        traits = [];
        redessiner();
    });

    const afficherEssai = (numero) => {
        essaiEnCours = numero;
        traits = essais[numero] ? essais[numero].traits.map((trait) => trait.slice()) : [];
        redessiner();

        document.querySelector('#titreEssai').textContent = `Essai ${numero + 1} sur 3`;
        document.querySelectorAll('#etapes li').forEach((etape, i) => {
            etape.className = i === numero ? 'en-cours' : essais[i] ? 'fait' : '';
        });

        const dernierManquant = essais.filter((essai, i) => essai === null && i !== numero).length === 0;
        boutonValider.textContent = dernierManquant ? 'Enregistrer ma signature' : `Valider l'essai ${numero + 1}`;

        const vignettes = document.querySelector('#vignettes');
        vignettes.querySelectorAll('.vignette').forEach((vignette) => vignette.remove());
        essais.forEach((essai, i) => {
            const vignette = document.createElement('button');
            vignette.type = 'button';
            vignette.className = 'vignette' + (i === numero ? ' en-cours' : '');
            vignette.innerHTML = `<b>Essai ${i + 1}</b>` + (essai && i !== numero ? `<img src="${essai.image}" alt="">` : '');
            vignette.disabled = !essai || i === numero;
            vignette.addEventListener('click', () => afficherEssai(i));
            vignettes.append(vignette);
        });
    };

    boutonValider.addEventListener('click', () => {
        essais[essaiEnCours] = { traits: traits.map((trait) => trait.slice()), image: pad.toDataURL('image/png') };

        const prochain = essais.findIndex((essai) => essai === null);
        if (prochain !== -1) {
            afficherEssai(prochain);
            return;
        }

        document.querySelector('#essais').value = JSON.stringify(essais);
        boutonValider.disabled = true;
        boutonValider.textContent = 'Enregistrement…';
        formulaire.submit();
    });

    afficherEssai(0);
});
```

---

## 6. Nouvelle demande (FED) et correction après rejet

- **Adresse** : `/demandes/nouvelle` et `/demandes/<n°>/corriger`
- **Pour qui** : Toute personne dont le département a un N+1

Le montant estimé, les références des pro-formas et la tranche sont calculés par `fed.js` pour l'affichage, puis **recalculés par le serveur** (méthode `formulaire()`).

Fichier : `templates/demande/formulaire.html.twig`

```twig
{% extends 'base.html.twig' %}

{% block title %}{{ correction ? 'Corriger la demande' : 'Nouvelle demande' }}{% endblock %}

{% block javascripts %}
    <script src="{{ asset('js/fed.js') }}" defer></script>
{% endblock %}

{% block body %}
    {% set moi = app.user %}
    <div class="page-head">
        <div>
            <h1>{{ correction ? 'Corriger la demande' : 'Nouvelle demande' }}</h1>
            {% if moi.n1 or d.validateur %}
                <p class="muted">Une fois signée, la fiche sera transmise à <b data-nom-validateur>{{ (d.validateur ?? moi.n1).nomComplet }}</b> pour validation.</p>
            {% else %}
                <p class="muted">Vous n'avez pas de N+1 : choisissez dans la case « Signature Manager » la personne qui validera votre FED (<b data-nom-validateur>à choisir</b>).</p>
            {% endif %}
        </div>
    </div>

    {% if correction and d.motifRejet %}
        <div class="alert alert-error">
            <b>Motif du rejet{{ d.rejetePar ? ' par ' ~ d.rejetePar.nomComplet }}</b>
            <p>« {{ d.motifRejet }} »</p>
        </div>
    {% endif %}
    {% if erreurs.formulaire is defined %}<div class="alert alert-error">{{ erreurs.formulaire }}</div>{% endif %}

    <form method="post" enctype="multipart/form-data" class="pile" id="formulaireFed" novalidate>
        <input type="hidden" name="_token" value="{{ csrf_token('fed') }}">

        <div class="card type-card sans-survol">
            <b>Type de demande *</b>
            <div class="tranches">
                <label class="tranche">
                    <input type="radio" name="type" value="menue" {{ d.type == 'menue' ? 'checked' }} {{ moi.compteMenuesDepenses ? '' : 'disabled' }}> Menue dépense
                </label>
                <label class="tranche">
                    <input type="radio" name="type" value="bc" {{ d.type == 'bc' ? 'checked' }}> Bon de commande
                </label>
            </div>
            <p class="hint">Dans tous les cas, la FED ci-dessous est obligatoire. Plafond des menues dépenses : {{ constant('App\\Entity\\Demande::PLAFOND_MENUE')|fcfa }} ; au-delà, bon de commande.</p>
            {% if moi.compteMenuesDepenses %}
                <p class="hint">Compte menues dépenses n° <b>{{ moi.numeroCompteMd }}</b></p>
            {% else %}
                <p class="hint">Vous n'avez pas de compte menues dépenses : demandez son ouverture à l'administrateur pour effectuer une menue dépense.</p>
            {% endif %}
            <p class="hint hint-warn" id="alertePlafond" data-plafond="{{ constant('App\\Entity\\Demande::PLAFOND_MENUE') }}"></p>
            {% if erreurs.type is defined %}<p class="erreur">{{ erreurs.type }}</p>{% endif %}
        </div>

        <div class="fiche">
            <div class="fiche-head">
                <span class="fiche-code">05SUP02V03</span>
                <span class="fiche-title">Fiche d'engagement de dépenses</span>
                <span class="ref">{{ d.reference }}</span>
            </div>
            <div class="fiche-section">Demandeur</div>
            <div class="fiche-grid">
                <div class="fiche-cell"><span>Date</span><b>{{ 'now'|date('d/m/Y') }}</b></div>
                <div class="fiche-cell">
                    <label for="objet">Objet *</label>
                    <input class="input" id="objet" name="objet" value="{{ d.objet }}" maxlength="255" placeholder="Ex. Remplacement des néons du hall">
                    {% if erreurs.objet is defined %}<span class="erreur">{{ erreurs.objet }}</span>{% endif %}
                </div>
                <div class="fiche-cell"><span>Demandeur</span><b>{{ moi.nomComplet }}</b></div>
                <div class="fiche-cell"><span>Département</span><b>{{ moi.departement }}</b></div>
                <div class="fiche-cell"><span>Fonction</span><b>{{ moi.fonction }}</b></div>
                <div class="fiche-cell"><span>Référence N°</span><b>{{ d.reference }}</b></div>
                <div class="fiche-cell">
                    <span>Pro-forma *</span>
                    <div class="radio-row">
                        <label><input type="radio" name="proformaJointe" value="oui" {{ d.proformaJointe ? 'checked' }}> Oui</label>
                        <label><input type="radio" name="proformaJointe" value="non" {{ not d.proformaJointe ? 'checked' }}> Non</label>
                    </div>
                    <div id="zoneProforma" {{ d.proformaJointe ? '' : 'hidden' }}>
                        {% if d.fichierProforma %}
                            <p class="hint">Fichier déjà joint : {{ d.fichierProforma }} (choisissez un fichier pour le remplacer)</p>
                        {% endif %}
                        <input class="input" type="file" name="fichierProforma" accept=".pdf,.jpg,.jpeg,.png">
                        <span class="aide">PDF, JPG ou PNG · 5 Mo maximum</span>
                    </div>
                    {% if erreurs.fichierProforma is defined %}<span class="erreur">{{ erreurs.fichierProforma }}</span>{% endif %}
                </div>
                <div class="fiche-cell">
                    <label for="montantEstime">Montant estimé</label>
                    <input class="input" id="montantEstime" readonly tabindex="-1" value="{{ d.montantEstime ? d.montantEstime|fcfa : '' }}" placeholder="Calculé à partir des pro-formas">
                </div>
                <div class="fiche-cell full">
                    <label for="precisions">Précisions (facultatif)</label>
                    <textarea class="input" id="precisions" name="precisions" rows="2" placeholder="Urgence, lieu de livraison…">{{ d.precisions }}</textarea>
                </div>
            </div>
            <div class="fiche-signs">
                <div class="fiche-sign">
                    <h3>Signature Demandeur *</h3>
                    <div class="sign-box">Votre signature enregistrée sera apposée ici à l'envoi</div>
                </div>
                <div class="fiche-sign">
                    <h3>Signature Manager</h3>
                    <div class="sign-box">Réservée au validateur : <span data-nom-validateur>{{ d.validateur ? d.validateur.nomComplet : (moi.n1 ? moi.n1.nomComplet : 'à choisir') }}</span></div>
                    <label for="validateur" class="petit muted">Validateur de la FED</label>
                    <input type="search" class="input" id="rechercheValidateur" placeholder="Rechercher un remplaçant : nom, fonction, département…" autocomplete="off" aria-label="Rechercher un remplaçant">
                    <span class="aide" id="resultatRecherche" aria-live="polite"></span>
                    <select class="input" id="validateur" name="validateur">
                        {% if moi.n1 %}
                            <option value="" data-nom="{{ moi.n1.nomComplet }}">{{ moi.n1.nomComplet }} – mon N+1 (par défaut)</option>
                        {% else %}
                            <option value="" data-nom="à choisir">— Choisissez le validateur de votre FED —</option>
                        {% endif %}
                        <optgroup label="{{ moi.n1 ? 'En cas d\'absence de mon N+1 : remplaçant' : 'Validateur de ma FED' }}">
                            {% for r in remplacants %}
                                <option value="{{ r.id }}" data-nom="{{ r.nomComplet }}" {{ d.validateur == r and d.validateur != moi.n1 ? 'selected' }}>{{ r.nomComplet }} – {{ r.fonction }} ({{ r.departement }})</option>
                            {% endfor %}
                        </optgroup>
                        <optgroup label="Non sélectionnable">
                            {% for a in autresUtilisateurs %}
                                <option disabled>{{ a.nomComplet }} – {{ a.roleLibelle }} ({{ a.departement }}){{ a == moi ? ' (vous : on ne valide pas sa propre FED)' }}</option>
                            {% endfor %}
                        </optgroup>
                    </select>
                    <span class="aide">{{ moi.n1 ? 'Ne changez que si votre N+1 est absent : il sera prévenu que la FED est validée par son remplaçant.' : 'Obligatoire : vous n\'avez pas de N+1 (vous êtes en haut de la hiérarchie, ou votre département n\'a pas encore de chef).' }}</span>
                    {% if erreurs.validateur is defined %}<span class="erreur">{{ erreurs.validateur }}</span>{% endif %}
                </div>
            </div>

            <div class="fiche-section trait">Validation (1) de la demande par RAL/HF</div>
            <div class="fiche-grid">
                <div class="fiche-cell"><span>Fonction</span><b>{{ raf ? raf.fonction|upper : '—' }}</b></div>
                <div class="fiche-cell"><span>Nom-Prénom</span><b>{{ raf ? raf.nomComplet|upper : '—' }}</b></div>
                <div class="fiche-cell full">
                    <span>Montant achat</span>
                    <div class="tranches" id="tranches">
                        {% for i, libelle in constant('App\\Entity\\Demande::TRANCHES') %}
                            <span class="tranche {{ d.montantEstime and i == d.tranche ? 'on' }}" data-tranche="{{ i }}">{{ libelle }}</span>
                        {% endfor %}
                    </div>
                </div>
                {% for i in 0..2 %}
                    {% set pf = d.proformas[i] ?? {fournisseur: '', reference: '', montant: 0} %}
                    <div class="fiche-cell full">
                        <div class="pf-row" data-proforma="{{ i }}">
                            <div>
                                <label for="pf{{ i }}f">Proforma {{ i + 1 }}{{ i == 0 ? ' *' }}</label>
                                <input class="input" id="pf{{ i }}f" list="listeFournisseurs" name="proformas[{{ i }}][fournisseur]" value="{{ pf.fournisseur }}" placeholder="Fournisseur">
                            </div>
                            <div>
                                <label for="pf{{ i }}r">Réf N°</label>
                                <input class="input" id="pf{{ i }}r" readonly tabindex="-1" value="{{ pf.reference }}" data-reference="{{ d.reference }}-PF{{ i + 1 }}" placeholder="Attribuée automatiquement">
                            </div>
                            <div>
                                <label for="pf{{ i }}m">Montant (FCFA){{ i == 0 ? ' *' }}</label>
                                <input class="input" id="pf{{ i }}m" name="proformas[{{ i }}][montant]" inputmode="numeric" value="{{ pf.montant ? pf.montant|number_format(0, ',', ' ') : '' }}" placeholder="0" data-montant>
                            </div>
                        </div>
                        {% if i == 0 and erreurs.proformas is defined %}<span class="erreur">{{ erreurs.proformas }}</span>{% endif %}
                    </div>
                {% endfor %}
                <div class="fiche-cell full"><span>Réserve</span><b class="muted">Réservée au RAL/HF</b></div>
                <div class="fiche-cell full"><span>Date</span><b>—</b></div>
            </div>
            <div class="fiche-signs single">
                <div class="fiche-sign"><h3>Signature</h3><div class="sign-box">Réservée au RAL/HF</div></div>
            </div>

            <div class="fiche-section trait">Validation (2) de la demande par CFO</div>
            <div class="fiche-grid">
                <div class="fiche-cell"><span>Fonction</span><b>{{ cfo ? cfo.fonction|upper : '—' }}</b></div>
                <div class="fiche-cell"><span>Nom-Prénom</span><b>{{ cfo ? cfo.nomComplet|upper : '—' }}</b></div>
                <div class="fiche-cell full"><span>Proforma retenue · Montant en chiffre · Montant en lettre · Réserve · Date</span><b class="muted">Réservés au CFO</b></div>
            </div>
            <div class="fiche-signs single">
                <div class="fiche-sign"><h3>Signature</h3><div class="sign-box">Réservée au CFO</div></div>
            </div>
        </div>

        <datalist id="listeFournisseurs">
            {% for f in repertoire %}<option value="{{ f.nom }}">{{ f.domaine }}</option>{% endfor %}
        </datalist>

        <div class="form-actions actions">
            <a class="btn btn-ghost" href="{{ correction ? path('demande', {id: d.id}) : path('demandes') }}">Annuler</a>
            <button class="btn btn-primary">Signer et transmettre au N+1 →</button>
        </div>
    </form>
{% endblock %}
```

Fichier : `src/Controller/DemandeController.php` (extrait)

```php
    #[Route('/demandes/nouvelle', name: 'demande_nouvelle')]
    public function nouvelle(Request $request): Response
    {
        $utilisateur = $this->utilisateur();
        $demande = new Demande($this->demandes->prochaineReference(), $utilisateur);

        return $this->formulaire($request, $demande);
    }

    #[Route('/demandes/{id}/corriger', name: 'demande_corriger')]
    public function corriger(Request $request, Demande $demande): Response
    {
        if ($demande->demandeur !== $this->utilisateur() || $demande->statut !== 'rejetee') {
            throw $this->createAccessDeniedException();
        }

        return $this->formulaire($request, $demande);
    }

    private function formulaire(Request $request, Demande $demande): Response
    {
        $utilisateur = $this->utilisateur();
        $remplacants = $this->utilisateurs->findRemplacantsPossibles($utilisateur);
        $erreurs = [];

        if ($request->isMethod('POST')) {
            $champ = fn (string $nom): string => trim((string) $request->request->get($nom, ''));
            $lignes = $request->request->all('proformas');
            $proformas = [];
            foreach ([0, 1, 2] as $i) {
                $fournisseur = trim((string) ($lignes[$i]['fournisseur'] ?? ''));
                $montant = (int) preg_replace('/\D/', '', (string) ($lignes[$i]['montant'] ?? ''));
                $proformas[] = [
                    'fournisseur' => $fournisseur,
                    'reference' => $fournisseur !== '' ? sprintf('%s-PF%d', $demande->reference, $i + 1) : '',
                    'montant' => $fournisseur !== '' ? $montant : 0,
                ];
                if (($fournisseur === '') !== ($montant === 0)) {
                    $erreurs['proformas'] = sprintf('Complétez la pro-forma %d (fournisseur et montant) ou videz-la.', $i + 1);
                }
            }
            if ($proformas[0]['fournisseur'] === '') {
                $erreurs['proformas'] = 'Renseignez au moins la pro-forma 1 (fournisseur et montant).';
            }

            $demande->objet = $champ('objet');
            $demande->precisions = $champ('precisions') ?: null;
            $demande->type = $champ('type') === Demande::MENUE ? Demande::MENUE : Demande::BON_COMMANDE;
            $demande->proformaJointe = $champ('proformaJointe') === 'oui';
            $demande->proformas = $proformas;
            $demande->montantEstime = $proformas[$demande->indexMoinsDisante()]['montant'];
            $demande->numeroCompteMd = $demande->estMenue() ? $utilisateur->getNumeroCompteMd() : null;
            $fichier = $request->files->get('fichierProforma');

            if (!$this->isCsrfTokenValid('fed', $champ('_token'))) {
                $erreurs['formulaire'] = 'Le formulaire a expiré. Recommencez.';
            }
            if (mb_strlen($demande->objet) < 5) {
                $erreurs['objet'] = "Décrivez l'objet de la dépense (5 caractères minimum).";
            }
            if ($demande->estMenue() && !$utilisateur->hasCompteMenuesDepenses()) {
                $erreurs['type'] = 'Une menue dépense nécessite un compte menues dépenses.';
            } elseif ($demande->estMenue() && $demande->montantEstime > Demande::PLAFOND_MENUE) {
                $erreurs['type'] = 'Au-delà de 250 000 FCFA, la demande doit passer en bon de commande.';
            }
            if ($demande->proformaJointe && $demande->fichierProforma === null) {
                $erreurFichier = $this->fichiers->verifier($fichier, true);
                if ($erreurFichier) {
                    $erreurs['fichierProforma'] = $erreurFichier;
                }
            }
            $demande->n1Absent = null;
            if ($utilisateur->getN1() !== null) {
                $demande->n1 = $utilisateur->getN1();
            }
            if ($champ('validateur') !== '') {
                $choisi = array_filter($remplacants, fn (Utilisateur $r) => (string) $r->getId() === $champ('validateur'));
                if (!$choisi) {
                    $erreurs['validateur'] = 'Choisissez un validateur dans la liste.';
                } else {
                    $demande->n1 = reset($choisi);
                    $demande->n1Absent = $utilisateur->getN1();
                }
            } elseif ($utilisateur->getN1() === null) {
                $erreurs['validateur'] = "Vous n'avez pas de N+1 : choisissez la personne qui validera votre FED.";
            }

            if (!$erreurs) {
                if ($demande->proformaJointe && $fichier) {
                    $demande->fichierProforma = $this->fichiers->enregistrer($fichier, $demande->reference.'_proforma');
                }
                if (!$demande->proformaJointe) {
                    $demande->fichierProforma = null;
                }
                $correction = $demande->id !== null;
                $this->circuit->soumettre($demande, $utilisateur);
                $this->journal->noter($correction ? 'FED corrigée et renvoyée au N+1' : 'FED créée et transmise au N+1', $demande->reference);
                $this->addFlash('success', sprintf('FED %s transmise à %s pour validation%s.', $demande->reference, $demande->n1->getNomComplet(),
                    $demande->estValideeParRemplacant() ? sprintf(' (en remplacement de %s)', $demande->n1Absent->getNomComplet()) : ''));

                return $this->redirectToRoute('demande', ['id' => $demande->id]);
            }
        }

        return $this->render('demande/formulaire.html.twig', [
            'd' => $demande,
            'erreurs' => $erreurs,
            'correction' => $demande->id !== null,
            'raf' => $this->responsables()['raf'],
            'cfo' => $this->responsables()['cfo'],
            'remplacants' => $remplacants,
            'repertoire' => $this->fournisseurs->findActifs(),
            'autresUtilisateurs' => $this->utilisateurs->findSansDroitDeRemplacement($utilisateur),
        ]);
    }
```

Fichier : `public/js/fed.js`

```javascript
document.addEventListener('DOMContentLoaded', () => {
    const formulaire = document.getElementById('formulaireFed');
    const zoneProforma = document.getElementById('zoneProforma');
    const montantEstime = document.getElementById('montantEstime');
    const alertePlafond = document.getElementById('alertePlafond');
    const plafond = Number(alertePlafond.dataset.plafond);

    const enNombre = (texte) => Number(texte.replace(/\D/g, '')) || 0;
    const avecEspaces = (nombre) => String(nombre).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    const trancheDe = (montant) => (montant < 50000 ? 0 : montant <= 100000 ? 1 : montant <= 1500000 ? 2 : 3);

    function mettreAJour() {
        const montants = [];
        formulaire.querySelectorAll('[data-proforma]').forEach((ligne) => {
            const fournisseur = ligne.querySelector('input[name$="[fournisseur]"]').value.trim();
            const reference = ligne.querySelector('[data-reference]');
            const montant = enNombre(ligne.querySelector('[data-montant]').value);
            reference.value = fournisseur ? reference.dataset.reference : '';
            if (fournisseur && montant > 0) {
                montants.push(montant);
            }
        });

        const moinsDisant = montants.length ? Math.min(...montants) : 0;
        montantEstime.value = moinsDisant ? avecEspaces(moinsDisant) + ' FCFA' : '';
        document.querySelectorAll('#tranches [data-tranche]').forEach((tranche) => {
            tranche.classList.toggle('on', moinsDisant > 0 && Number(tranche.dataset.tranche) === trancheDe(moinsDisant));
        });

        const menue = formulaire.querySelector('input[name="type"][value="menue"]:checked');
        alertePlafond.textContent = menue && moinsDisant > plafond
            ? 'Montant supérieur à ' + avecEspaces(plafond) + ' FCFA : choisissez « Bon de commande ».'
            : '';
    }

    formulaire.querySelectorAll('[data-montant]').forEach((champ) => {
        champ.addEventListener('input', () => {
            const nombre = enNombre(champ.value);
            champ.value = nombre ? avecEspaces(nombre) : '';
        });
    });

    formulaire.querySelectorAll('input[name="proformaJointe"]').forEach((bouton) => {
        bouton.addEventListener('change', () => {
            zoneProforma.hidden = bouton.value !== 'oui';
        });
    });

    const validateur = document.getElementById('validateur');
    const recherche = document.getElementById('rechercheValidateur');
    const resultat = document.getElementById('resultatRecherche');
    const groupes = [...validateur.querySelectorAll('optgroup')].map((groupe) => ({ groupe, options: [...groupe.children] }));
    const sansAccents = (texte) => texte.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    recherche.addEventListener('input', () => {
        const mots = sansAccents(recherche.value.trim()).split(/\s+/).filter(Boolean);
        let trouves = 0;
        groupes.forEach(({ groupe, options }) => {
            options.forEach((option) => option.remove());
            options
                .filter((option) => option.selected || mots.every((mot) => sansAccents(option.textContent).includes(mot)))
                .forEach((option) => {
                    groupe.append(option);
                    if (!option.disabled) {
                        trouves++;
                    }
                });
        });
        resultat.textContent = mots.length ? trouves + ' remplaçant(s) trouvé(s) : ouvrez la liste ci-dessous pour choisir.' : '';
    });

    validateur.addEventListener('change', () => {
        const nom = validateur.selectedOptions[0].dataset.nom;
        document.querySelectorAll('[data-nom-validateur]').forEach((zone) => {
            zone.textContent = nom;
        });
    });

    formulaire.addEventListener('input', mettreAJour);
    formulaire.addEventListener('change', mettreAJour);
    mettreAJour();
});
```

---

## 7. Les formulaires de validation d'une demande

- **Adresse** : `/demandes/<n°>`
- **Pour qui** : La personne attendue à l'étape en cours

Tous ces formulaires (Valider N+1, Rejeter, Valider RAL/HF, Retourner au N+1, Valider CFO, Retourner au RAL/HF, Signer la fiche de menues dépenses, Délivrer le bon de commande, Confirmer l'achat, Viser et clôturer) envoient vers **une seule** adresse, `/demandes/<n°>/action/<action>`, traitée par la méthode `action()`. Le formulaire du motif (rejet, retour) est la macro `motif` de `_macros.html.twig`.

Fichier : `templates/demande/_macros.html.twig`

```twig
{% macro signature(visa, attente, integre) %}
    {% if visa %}
        {% set image = image_signature(visa.signataire) %}
        <div class="sign-box">
            {% if image %}<img src="{{ image }}" alt="Signature de {{ visa.signataire.nomComplet }}">{% else %}Signature illisible{% endif %}
        </div>
        <div class="sign-meta">{{ visa.signataire.nomComplet }} · {{ visa.signeLe|date('d/m/Y à H:i') }}{% if visa.reprise %} · signature reprise{% endif %}</div>
        {% if integre %}
            <div class="verrou" title="Empreinte SHA-256 : {{ visa.empreinte }}">Signé et verrouillé</div>
        {% else %}
            <div class="verrou casse" title="Empreinte SHA-256 : {{ visa.empreinte }}">Modifié après signature !</div>
        {% endif %}
    {% else %}
        <div class="sign-box">{{ attente }}</div>
        <div class="sign-meta">&nbsp;</div>
    {% endif %}
{% endmacro %}

{% macro motif(d, action, bouton, titre, exemple) %}
    <details class="refus-form">
        <summary>{{ titre }}</summary>
        <form method="post" action="{{ path('demande_action', {id: d.id, action: action}) }}" class="refus-form">
            <input type="hidden" name="_token" value="{{ csrf_token('action' ~ d.id) }}">
            <label for="motif-{{ action }}" class="petit muted">Motif (obligatoire, transmis par notification) *</label>
            <textarea class="input" id="motif-{{ action }}" name="motif" rows="3" minlength="10" required placeholder="{{ exemple }}"></textarea>
            <div><button class="btn btn-danger btn-petit">{{ bouton }}</button></div>
        </form>
    </details>
{% endmacro %}

{% macro tableau(demandes, vide) %}
    <div class="table-wrap">
        <table id="tableDemandes">
            <thead>
            <tr>
                <th>Référence</th>
                <th>Objet</th>
                <th>Demandeur</th>
                <th>Type</th>
                <th class="num">Montant</th>
                <th>Statut</th>
                <th>Date</th>
            </tr>
            </thead>
            <tbody>
            {% for d in demandes %}
                <tr>
                    <td><a href="{{ path('demande', {id: d.id}) }}" class="ref">{{ d.reference }}</a></td>
                    <td><a href="{{ path('demande', {id: d.id}) }}">{{ d.objet }}</a></td>
                    <td>{{ d.demandeur.nomComplet }}</td>
                    <td>{{ d.typeLibelle }}</td>
                    <td class="num">{{ d.montant|fcfa }}</td>
                    <td>
                        <span class="badge {{ d.statutClasse }}">{{ d.statutLibelle }}</span>
                        {% if d.estFinale and d.statut in ['md_achat', 'bc_achat'] and d.estEnRetard %}<span class="badge b-danger">En retard</span>{% endif %}
                    </td>
                    <td>{{ d.creeLe|date('d/m/Y') }}</td>
                </tr>
            {% else %}
                <tr><td colspan="7" class="vide">{{ vide }}</td></tr>
            {% endfor %}
            </tbody>
        </table>
    </div>
{% endmacro %}
```

Fichier : `templates/demande/_fed.html.twig`

```twig
{% import 'demande/_macros.html.twig' as m %}
<div class="fiche">
    <div class="fiche-head">
        <span class="fiche-code">05SUP02V03</span>
        <span class="fiche-title">Fiche d'engagement de dépenses</span>
        <span class="ref">{{ d.reference }}</span>
    </div>

    <div class="fiche-section">Demandeur</div>
    <div class="fiche-grid">
        <div class="fiche-cell"><span>Date</span><b>{{ d.creeLe|date('d/m/Y') }}</b></div>
        <div class="fiche-cell"><span>Objet</span><b>{{ d.objet }}</b></div>
        <div class="fiche-cell"><span>Demandeur</span><b>{{ d.demandeur.nomComplet }}</b></div>
        <div class="fiche-cell"><span>Département</span><b>{{ d.demandeur.departement }}</b></div>
        <div class="fiche-cell"><span>Fonction</span><b>{{ d.demandeur.fonction }}</b></div>
        <div class="fiche-cell"><span>Référence N°</span><b>{{ d.reference }}</b></div>
        <div class="fiche-cell">
            <span>Pro-forma</span>
            <b>
                {{ d.proformaJointe ? 'Oui' : 'Non' }}
                {% if d.fichierProforma %} · <a href="{{ path('demande_fichier', {id: d.id, nom: d.fichierProforma}) }}" target="_blank">voir la pièce</a>{% endif %}
            </b>
        </div>
        <div class="fiche-cell"><span>Montant estimé</span><b>{{ d.montantEstime|fcfa }}</b></div>
        {% if d.precisions %}<div class="fiche-cell full"><span>Précisions</span><b>{{ d.precisions }}</b></div>{% endif %}
    </div>
    <div class="fiche-signs">
        <div class="fiche-sign">
            <h3>Signature Demandeur</h3>
            {{ m.signature(visas.demandeur ?? null, 'Non signée', integrite.demandeur ?? false) }}
        </div>
        <div class="fiche-sign">
            {% if acteur and d.statut == 'attente_n1' %}
                <h3>Votre validation ({{ d.estValideeParRemplacant ? 'en remplacement de ' ~ d.n1Absent.nomComplet : 'N+1' }}) *</h3>
                <div class="level-form">
                    <div class="sign-box">Votre signature enregistrée sera apposée ici</div>
                    <form method="post" action="{{ path('demande_action', {id: d.id, action: 'valider-n1'}) }}">
                        <input type="hidden" name="_token" value="{{ jeton }}">
                        <button class="btn btn-success">Valider</button>
                    </form>
                    {{ m.motif(d, 'rejeter', 'Rejeter et notifier le demandeur', 'Rejeter', 'Ex. Le montant estimé ne correspond pas à la pro-forma jointe.') }}
                </div>
            {% else %}
                <h3>Signature Manager</h3>
                {% if d.statut == 'rejetee' and visas.n1 is not defined %}
                    <div class="sign-box refus">Rejetée par {{ d.rejetePar ? d.rejetePar.nomComplet : d.n1.nomComplet }}</div>
                {% else %}
                    {{ m.signature(visas.n1 ?? null, 'En attente de ' ~ d.n1.nomComplet, integrite.n1 ?? false) }}
                {% endif %}
                {% if d.estValideeParRemplacant %}
                    <div class="sign-meta">En remplacement de {{ d.n1Absent.nomComplet }} (N+1 absent)</div>
                {% endif %}
            {% endif %}
        </div>
    </div>

    <div class="fiche-section trait">Validation (1) de la demande par RAL/HF</div>
    <div class="fiche-grid">
        <div class="fiche-cell"><span>Fonction</span><b>{{ responsables.raf ? responsables.raf.fonction|upper : '—' }}</b></div>
        <div class="fiche-cell"><span>Nom-Prénom</span><b>{{ responsables.raf ? responsables.raf.nomComplet|upper : '—' }}</b></div>
        <div class="fiche-cell full">
            <span>Montant achat</span>
            <div class="tranches">
                {% for i, libelle in constant('App\\Entity\\Demande::TRANCHES') %}
                    <span class="tranche {{ i == d.tranche ? 'on' }}">{{ i == d.tranche ? '✓ ' }}{{ libelle }}</span>
                {% endfor %}
            </div>
        </div>
        {% for i, pf in d.proformas %}
            <div class="fiche-cell full">
                <div class="pf-row">
                    <div><span>Proforma {{ i + 1 }}</span><b>{{ pf.fournisseur ?: '—' }}</b></div>
                    <div><span>Réf N°</span><b>{{ pf.reference ?: '—' }}</b></div>
                    <div><span>Montant</span><b>{{ pf.montant ? pf.montant|fcfa : '— FCFA' }}</b></div>
                </div>
            </div>
        {% endfor %}
        {% if acteur and d.statut == 'attente_raf' %}
            <div class="fiche-cell full">
                <label for="reserveRaf">Réserve</label>
                <textarea class="input" id="reserveRaf" name="reserve" form="formulaireRaf" rows="2" placeholder="Observations éventuelles (facultatif)"></textarea>
            </div>
            <div class="fiche-cell full"><span>Date</span><b>{{ 'now'|date('d/m/Y') }}</b></div>
        {% else %}
            <div class="fiche-cell full"><span>Réserve</span><b>{{ d.reserveRaf ?: '—' }}</b></div>
            <div class="fiche-cell full"><span>Date</span><b>{{ d.dateRaf ? d.dateRaf|date('d/m/Y') : '—' }}</b></div>
        {% endif %}
    </div>
    <div class="fiche-signs single">
        <div class="fiche-sign">
            <h3>Signature</h3>
            {% if acteur and d.statut == 'attente_raf' %}
                <div class="level-form">
                    <div class="sign-box">Votre signature enregistrée sera apposée ici</div>
                    <form method="post" id="formulaireRaf" action="{{ path('demande_action', {id: d.id, action: 'valider-raf'}) }}">
                        <input type="hidden" name="_token" value="{{ jeton }}">
                        <button class="btn btn-success">Valider et signer</button>
                    </form>
                    {{ m.motif(d, 'retourner-n1', 'Retourner au N+1', 'Retourner au N+1', 'Ex. La pro-forma 2 est illisible, merci de vérifier avec le demandeur.') }}
                </div>
            {% else %}
                {{ m.signature(visas.raf ?? null, d.statut == 'attente_raf' ? 'En attente du RAL/HF' : '—', integrite.raf ?? false) }}
            {% endif %}
        </div>
    </div>

    <div class="fiche-section trait">Validation (2) de la demande par CFO</div>
    <div class="fiche-grid">
        <div class="fiche-cell"><span>Fonction</span><b>{{ responsables.cfo ? responsables.cfo.fonction|upper : '—' }}</b></div>
        <div class="fiche-cell"><span>Nom-Prénom</span><b>{{ responsables.cfo ? responsables.cfo.nomComplet|upper : '—' }}</b></div>
        {% if acteur and d.statut == 'attente_cfo' %}
            <div class="fiche-cell full">
                <label for="proforma">Proforma retenue *</label>
                <select class="input" id="proforma" name="proforma" form="formulaireCfo" data-remplit="#montantCfo">
                    {% for i, pf in d.proformas %}
                        {% if pf.fournisseur %}
                            <option value="{{ i }}" data-montant="{{ pf.montant }}" {{ i == d.indexMoinsDisante ? 'selected' }}>Proforma {{ i + 1 }} – {{ pf.fournisseur }} (Réf. {{ pf.reference }}) – {{ pf.montant|fcfa }}</option>
                        {% endif %}
                    {% endfor %}
                </select>
            </div>
            <div class="fiche-cell full">
                <label for="montantCfo">Montant en chiffre (FCFA) *</label>
                <input class="input" id="montantCfo" name="montant" form="formulaireCfo" inputmode="numeric" data-montant value="{{ d.proformas[d.indexMoinsDisante].montant|number_format(0, ',', ' ') }}">
            </div>
            <div class="fiche-cell full">
                <span>Montant en lettre</span>
                <b id="lettresCfo" class="muted">Rempli automatiquement à la validation, à partir du montant en chiffre</b>
            </div>
            <div class="fiche-cell full">
                <label for="reserveCfo">Réserve</label>
                <textarea class="input" id="reserveCfo" name="reserve" form="formulaireCfo" rows="2" placeholder="Observations éventuelles (facultatif)"></textarea>
            </div>
            <div class="fiche-cell full"><span>Date</span><b>{{ 'now'|date('d/m/Y') }}</b></div>
        {% else %}
            {% set retenue = d.proformaRetenue is not null ? d.proformas[d.proformaRetenue] : null %}
            <div class="fiche-cell full"><span>Proforma retenue</span><b>{{ retenue ? 'Proforma ' ~ (d.proformaRetenue + 1) ~ ' – ' ~ retenue.fournisseur ~ ' (Réf. ' ~ retenue.reference ~ ')' : '—' }}</b></div>
            <div class="fiche-cell full"><span>Montant en chiffre</span><b>{{ d.montantValide ? d.montantValide|fcfa : '—' }}</b></div>
            <div class="fiche-cell full"><span>Montant en lettre</span><b>{{ d.montantLettres ?: '—' }}</b></div>
            <div class="fiche-cell full"><span>Réserve</span><b>{{ d.reserveCfo ?: '—' }}</b></div>
            <div class="fiche-cell full"><span>Date</span><b>{{ d.dateCfo ? d.dateCfo|date('d/m/Y') : '—' }}</b></div>
        {% endif %}
    </div>
    <div class="fiche-signs single">
        <div class="fiche-sign">
            <h3>Signature</h3>
            {% if acteur and d.statut == 'attente_cfo' %}
                <div class="level-form">
                    <div class="sign-box">Votre signature enregistrée sera apposée ici</div>
                    <form method="post" id="formulaireCfo" action="{{ path('demande_action', {id: d.id, action: 'valider-cfo'}) }}">
                        <input type="hidden" name="_token" value="{{ jeton }}">
                        <button class="btn btn-success">Valider et signer</button>
                    </form>
                    {{ m.motif(d, 'retourner-raf', 'Retourner au RAL/HF', 'Retourner au RAL/HF', 'Ex. Merci de joindre une troisième pro-forma.') }}
                </div>
            {% else %}
                {{ m.signature(visas.cfo ?? null, d.statut == 'attente_cfo' ? 'En attente du CFO' : '—', integrite.cfo ?? false) }}
            {% endif %}
        </div>
    </div>
</div>
```

Fichier : `templates/demande/_menue.html.twig`

```twig
{% import 'demande/_macros.html.twig' as m %}
{% set saisieCompta = acteur and d.statut == 'md_compta' %}
<div class="fiche">
    <div class="fiche-head">
        <span class="fiche-code">Version 01</span>
        <span class="fiche-title">Fiche de menues dépenses</span>
        <span class="ref">{{ d.reference }}</span>
    </div>
    <div class="fiche-cell full">
        <span>Référence de la demande N° <i>(renseignée par la Comptabilité, numéro d'ordre suivant la chronologie des dépenses)</i></span>
        <b>{{ d.comptaNumero ?: '—' }}</b>
    </div>

    <div class="fiche-section">1. Identification de la demande <i>(à renseigner par le demandeur)</i></div>
    <div class="fiche-grid">
        <div class="fiche-cell"><span>Département</span><b>{{ d.demandeur.departement }}</b></div>
        <div class="fiche-cell"><span>Date</span><b>{{ d.creeLe|date('d/m/Y') }}</b></div>
        <div class="fiche-cell"><span>Auteur</span><b>{{ d.demandeur.nomComplet }}</b></div>
        <div class="fiche-cell"><span>Numéro de compte de dépenses</span><b>{{ d.numeroCompteMd ?: '—' }}</b></div>
        <div class="fiche-cell"><span>Montant <i>(validé par le CFO sur la FED)</i></span><b>{{ d.montant|fcfa }}</b></div>
        <div class="fiche-cell"><span>Objet</span><b>{{ d.objet }}</b></div>
    </div>
    <div class="fiche-signs single">
        <div class="fiche-sign">
            <h3>Signature du demandeur</h3>
            {{ m.signature(visas.demandeur ?? null, 'Non signée', integrite.demandeur ?? false) }}
        </div>
    </div>

    <div class="fiche-section">2. Validation de la hiérarchie</div>
    <div class="table-wrap">
        <table>
            <thead><tr><th></th><th>Nom et Prénoms</th><th>Date</th><th>Signature</th></tr></thead>
            <tbody>
            {% for ligne in [['md_raf', 'Responsable Achats et Moyens Généraux', responsables.raf], ['md_dc', 'Direction Centrale', responsables.cfo], ['md_dg', 'Direction Générale', responsables.dg]] %}
                {% set visa = visas[ligne[0]] ?? null %}
                <tr>
                    <td><b>{{ ligne[1] }}</b></td>
                    <td>{{ visa ? visa.signataire.nomComplet|upper : (ligne[2] ? ligne[2].nomComplet|upper : '—') }}</td>
                    <td>{{ visa ? visa.signeLe|date('d/m/Y H:i') }}</td>
                    <td>
                        {% if visa %}
                            {% set image = image_signature(visa.signataire) %}
                            {% if image %}<img class="sig-mini" src="{{ image }}" alt="Signature de {{ visa.signataire.nomComplet }}">{% endif %}
                            <span class="verrou {{ integrite[ligne[0]] ? '' : 'casse' }}">{{ integrite[ligne[0]] ? 'Signé et verrouillé' : 'Modifié après signature !' }}</span>
                        {% elseif ligne[0] == 'md_dg' and not d.exigeSignatureDg %}
                            <span class="muted">Non requise (&lt; 150 001 FCFA)</span>
                        {% elseif d.statut == ligne[0] %}
                            <span class="badge b-warning">En attente</span>
                        {% else %}
                            <span class="muted">—</span>
                        {% endif %}
                    </td>
                </tr>
            {% endfor %}
            </tbody>
        </table>
    </div>
    {% if acteur and d.statut in ['md_raf', 'md_dc', 'md_dg'] %}
        <div class="level-form marge">
            <h3>Votre validation *</h3>
            <form method="post" action="{{ path('demande_action', {id: d.id, action: 'signer-menue'}) }}">
                <input type="hidden" name="_token" value="{{ jeton }}">
                <button class="btn btn-success">Signer et valider</button>
                <span class="aide">Votre signature enregistrée est apposée dans le tableau ci-dessus.</span>
            </form>
            {{ m.motif(d, 'rejeter', 'Rejeter et notifier le demandeur', 'Rejeter', 'Ex. Dépense non prévue au budget de ce mois.') }}
        </div>
    {% endif %}
    <p class="fiche-note">La copie de cette fiche doit être jointe au bordereau de retrait et archivée à la caisse.</p>

    <div class="fiche-section">3. Évolution budgétaire</div>
    <div class="fiche-grid">
        {% if saisieCompta %}
            <div class="fiche-cell">
                <label for="budgetPrevisionnel">Budget prévisionnel mensuel (FCFA) *</label>
                <input class="input" id="budgetPrevisionnel" name="budgetPrevisionnel" form="formulaireCompta" inputmode="numeric" data-montant required>
            </div>
            <div class="fiche-cell">
                <label for="realisationMensuelle">Réalisation mensuelle (FCFA) *</label>
                <input class="input" id="realisationMensuelle" name="realisationMensuelle" form="formulaireCompta" inputmode="numeric" data-montant required>
            </div>
        {% else %}
            <div class="fiche-cell"><span>Budget prévisionnel mensuel</span><b>{{ d.budgetPrevisionnel|fcfa }}</b></div>
            <div class="fiche-cell"><span>Réalisation mensuelle</span><b>{{ d.realisationMensuelle|fcfa }}</b></div>
        {% endif %}
    </div>

    <div class="fiche-section">4. Justificatif(s) de la dépense</div>
    <div class="fiche-grid">
        {% if saisieCompta %}
            <div class="fiche-cell">
                <label for="imputation">Imputation budgétaire *</label>
                <input class="input" id="imputation" name="imputation" form="formulaireCompta" placeholder="Ex. 6155 – Entretien et réparations" required>
            </div>
            <div class="fiche-cell">
                <label for="designation">Désignation du type d'opération / Libellé *</label>
                <input class="input" id="designation" name="designation" form="formulaireCompta" value="{{ d.objet }}" required>
            </div>
            <div class="fiche-cell full">
                <span>Pièce(s) justificative(s)</span>
                <b>
                    {% if d.achatFacture %}<a href="{{ path('demande_fichier', {id: d.id, nom: d.achatFacture}) }}" target="_blank">Facture déposée par Facilities</a>{% endif %}
                </b>
                <label for="pieces">Ajouter d'autres factures ou reçus (facultatif)</label>
                <input class="input" type="file" id="pieces" name="pieces[]" form="formulaireCompta" accept=".pdf,.jpg,.jpeg,.png" multiple>
            </div>
        {% else %}
            <div class="fiche-cell"><span>Imputation budgétaire</span><b>{{ d.imputation ?: '—' }}</b></div>
            <div class="fiche-cell"><span>Désignation du type d'opération / Libellé</span><b>{{ d.designation ?: '—' }}</b></div>
            <div class="fiche-cell full">
                <span>Pièce(s) justificative(s)</span>
                <b>
                    {% for piece in [d.achatFacture]|merge(d.piecesJustificatives)|filter(p => p) %}
                        <a href="{{ path('demande_fichier', {id: d.id, nom: piece}) }}" target="_blank">Pièce {{ loop.index }}</a>{{ not loop.last ? ' · ' }}
                    {% else %}—{% endfor %}
                </b>
            </div>
        {% endif %}
    </div>
    <div class="fiche-signs single">
        <div class="fiche-sign">
            <h3>Visa Comptabilité</h3>
            {% if saisieCompta %}
                <div class="level-form">
                    <div class="sign-box">Votre signature enregistrée sera apposée ici</div>
                    <form method="post" id="formulaireCompta" enctype="multipart/form-data" action="{{ path('demande_action', {id: d.id, action: 'viser-compta'}) }}">
                        <input type="hidden" name="_token" value="{{ jeton }}">
                        <button class="btn btn-success">Viser et clôturer</button>
                    </form>
                    {{ m.motif(d, 'rejeter', 'Rejeter et notifier le demandeur', 'Rejeter', 'Ex. La facture ne correspond pas au montant validé.') }}
                </div>
            {% else %}
                {{ m.signature(visas.compta ?? null, d.statut == 'md_compta' ? 'À viser par la Comptabilité' : '—', integrite.compta ?? false) }}
            {% endif %}
        </div>
    </div>
    <p class="fiche-note">Après décaissement des fonds, la fiche et les justificatifs de la dépense (factures, reçus) devront être transmis au service Comptabilité.</p>
</div>
```

Fichier : `templates/demande/_bon_commande.html.twig`

```twig
{% set saisieBc = acteur and d.statut == 'bc_compta' %}
{% set retenue = d.proformaRetenue is not null ? d.proformas[d.proformaRetenue] : null %}
<div class="fiche" id="bonDeCommande">
    <div class="fiche-head">
        <span class="fiche-code">05SUP03V03</span>
        <span class="fiche-title">Bon de commande</span>
        <span class="ref">{{ d.bcNumero ?: 'N° attribué à la délivrance' }}</span>
    </div>

    {% if saisieBc %}
        <form method="post" action="{{ path('demande_action', {id: d.id, action: 'delivrer-bc'}) }}" data-bon-commande>
            <input type="hidden" name="_token" value="{{ jeton }}">
            <div class="fiche-grid">
                <div class="fiche-cell"><span>Date</span><b>{{ 'now'|date('d/m/Y') }}</b></div>
                <div class="fiche-cell"><span>N°</span><b>Attribué automatiquement</b></div>
                {% if repertoire %}
                    <div class="fiche-cell full">
                        <label for="choixRepertoire">Choisir dans le répertoire des fournisseurs</label>
                        <select class="input" id="choixRepertoire" data-repertoire>
                            <option value="">— Saisie libre —</option>
                            {% for f in repertoire %}
                                <option value="{{ f.nom }}" data-adresse="{{ f.adresse }}" data-telephone="{{ f.telephone }}" data-email="{{ f.email }}">{{ f.nom }}{{ f.domaine ? ' – ' ~ f.domaine }}</option>
                            {% endfor %}
                        </select>
                    </div>
                {% endif %}
                <div class="fiche-cell full">
                    <label for="fournisseur">Nom fournisseur *</label>
                    <input class="input" id="fournisseur" name="fournisseur" value="{{ retenue ? retenue.fournisseur }}" required>
                </div>
                <div class="fiche-cell full"><label for="adresse">Adresse</label><input class="input" id="adresse" name="adresse" value="ABIDJAN"></div>
                <div class="fiche-cell full"><label for="reference">Référence</label><input class="input" id="reference" name="reference" value="{{ retenue ? retenue.reference }}" placeholder="Réf. de la proforma ou du devis"></div>
                <div class="fiche-cell"><label for="telephone">Téléphone</label><input class="input" id="telephone" name="telephone" placeholder="+225 00 00 00 00 00"></div>
                <div class="fiche-cell"><label for="email">Email</label><input class="input" id="email" name="email" type="email" placeholder="contact@fournisseur.ci"></div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>N°</th><th>Désignation</th><th class="num">Quantité</th><th class="num">Prix unitaire</th><th class="num">Montant</th></tr></thead>
                    <tbody data-lignes>
                    {% for i in 0..1 %}
                        <tr data-ligne>
                            <td>{{ i + 1 }}</td>
                            <td><input class="input" name="lignes[{{ i }}][designation]" value="{{ i == 0 ? d.objet }}"></td>
                            <td><input class="input" name="lignes[{{ i }}][quantite]" type="number" min="0" value="{{ i == 0 ? 1 : '' }}" data-quantite></td>
                            <td><input class="input" name="lignes[{{ i }}][prixUnitaire]" inputmode="numeric" value="{{ i == 0 ? d.montant|number_format(0, ',', ' ') }}" data-montant data-prix></td>
                            <td class="num" data-total-ligne></td>
                        </tr>
                    {% endfor %}
                    </tbody>
                    <tfoot><tr class="bc-total"><td colspan="4">Montant à payer</td><td class="num" data-total data-montant-fed="{{ d.montant }}"></td></tr></tfoot>
                </table>
            </div>
            <div class="fiche-cell full">
                <button type="button" class="lien-bouton" data-ajouter-ligne>+ Ajouter une ligne</button>
                <p class="hint hint-warn" data-avertissement></p>
            </div>
            <div class="fiche-cell full">
                <label for="conditions">Conditions</label>
                <div class="bc-cond">– Paiement de <input class="input bc-pay" id="conditions" name="conditions" value="à la livraison"> 100 %</div>
                <div class="bc-cond">– Mode de paiement : par chèque (APSFD-CI)</div>
            </div>
            <p class="fiche-note">(*) Dépôt de la facture en 3 exemplaires (1 originale + 2 copies) + BL + BC signé par le fournisseur lui-même.</p>
            <div class="fiche-cell full">
                <div><button class="btn btn-success">Délivrer le bon de commande à Facilities</button></div>
            </div>
        </form>
    {% elseif d.bcNumero %}
        <div class="fiche-grid">
            <div class="fiche-cell"><span>Date</span><b>{{ d.bcDelivreLe ? d.bcDelivreLe|date('d/m/Y') }}</b></div>
            <div class="fiche-cell"><span>N°</span><b>{{ d.bcNumero }}</b></div>
            <div class="fiche-cell full"><span>Nom fournisseur</span><b>{{ d.bcFournisseur }}</b></div>
            <div class="fiche-cell full"><span>Adresse</span><b>{{ d.bcAdresse ?: '—' }}</b></div>
            <div class="fiche-cell full"><span>Référence</span><b>{{ d.bcReference ?: '—' }}</b></div>
            <div class="fiche-cell"><span>Téléphone</span><b>{{ d.bcTelephone ?: '—' }}</b></div>
            <div class="fiche-cell"><span>Email</span><b>{{ d.bcEmail ?: '—' }}</b></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>N°</th><th>Désignation</th><th class="num">Quantité</th><th class="num">Prix unitaire</th><th class="num">Montant</th></tr></thead>
                <tbody>
                {% for l in d.bcLignes %}
                    <tr><td>{{ loop.index }}</td><td>{{ l.designation }}</td><td class="num">{{ l.quantite }}</td><td class="num">{{ l.prixUnitaire|fcfa }}</td><td class="num">{{ (l.quantite * l.prixUnitaire)|fcfa }}</td></tr>
                {% endfor %}
                <tr class="bc-total"><td colspan="4">Montant à payer</td><td class="num">{{ d.bcTotal|fcfa }}</td></tr>
                </tbody>
            </table>
        </div>
        <div class="fiche-cell full"><span>Montant HT en lettres</span><b>{{ d.bcTotal|en_lettres }}</b></div>
        <div class="fiche-cell full">
            <span>Conditions</span>
            <div class="bc-cond">– Paiement de {{ d.bcConditions }} 100 %</div>
            <div class="bc-cond">– Mode de paiement : par chèque (APSFD-CI)</div>
        </div>
        <p class="fiche-note">(*) Dépôt de la facture en 3 exemplaires (1 originale + 2 copies) + BL + BC signé par le fournisseur lui-même.</p>
        {% if d.bcDelivreLe %}
            <div class="fiche-cell full">
                <span>Délivré à Facilities</span>
                <b>{{ d.bcDelivreLe|date('d/m/Y à H:i') }}{{ d.bcDelivrePar ? ' par ' ~ d.bcDelivrePar.nomComplet }} (Comptabilité)</b>
            </div>
        {% endif %}
    {% else %}
        <div class="fiche-cell full"><span>Statut</span><b>À établir par la Comptabilité, puis à délivrer à Facilities</b></div>
    {% endif %}

    <div class="fiche-signs three">
        {% for titre in ['RAMG', 'CFO', 'Fournisseur'] %}
            <div class="fiche-sign"><h3>{{ titre }}</h3><div class="sign-box">À signer sur le bon imprimé</div></div>
        {% endfor %}
    </div>
</div>
```

Fichier : `templates/demande/_achat.html.twig`

```twig
{% set debut = d.debutAchat|date('U') %}
{% set fin = (d.dateAchat ?? date())|date('U') %}
{% set pourcentage = min(100, max(0, (fin - debut) / (constant('App\\Entity\\Demande::DELAI_ACHAT_HEURES') * 36))) %}
<div class="card sans-survol">
    <div class="card-head">
        <h2>Traitement de l'achat · Facilities</h2>
        {% if d.dateAchat %}
            <span class="badge {{ d.estEnRetard ? 'b-danger' : 'b-success' }}">{{ d.estEnRetard ? 'Effectué hors délai' : 'Effectué dans les délais' }}</span>
        {% else %}
            <span class="badge {{ d.estEnRetard ? 'b-danger' : 'b-info' }}">{{ d.estEnRetard ? 'Délai dépassé' : 'À effectuer sous 72 h' }}</span>
        {% endif %}
    </div>
    <div class="delai"><span class="{{ d.dateAchat ? 'fait' : (d.estEnRetard ? 'retard' : (pourcentage > 66 ? 'alerte')) }}" style="width: {{ pourcentage|round(1) }}%"></span></div>
    <div class="kv">
        <div><span>{{ d.estMenue ? 'Fiche de menues dépenses signée le' : 'Bon de commande délivré le' }}</span><b>{{ d.debutAchat|date('d/m/Y à H:i') }}</b></div>
        <div><span>Échéance (72 h)</span><b>{{ d.echeanceAchat|date('d/m/Y à H:i') }}</b></div>
        {% if d.dateAchat %}
            <div><span>Achat effectué le</span><b>{{ d.dateAchat|date('d/m/Y à H:i') }}{{ visas.achat is defined ? ' · ' ~ visas.achat.signataire.nomComplet }}</b></div>
            <div><span>Fournisseur · montant</span><b>{{ d.achatFournisseur }} · {{ d.achatMontant|fcfa }}</b></div>
            <div><span>Facture</span><b><a href="{{ path('demande_fichier', {id: d.id, nom: d.achatFacture}) }}" target="_blank">Voir la facture</a></b></div>
            {% if d.achatCommentaire %}<div><span>Commentaire</span><b>{{ d.achatCommentaire }}</b></div>{% endif %}
        {% endif %}
    </div>

    {% if acteur and d.statut in ['md_achat', 'bc_achat'] %}
        <form method="post" enctype="multipart/form-data" action="{{ path('demande_action', {id: d.id, action: 'confirmer-achat'}) }}" class="level-form" style="margin-top:16px">
            <input type="hidden" name="_token" value="{{ jeton }}">
            <h3>Confirmer l'achat effectué *</h3>
            <div class="grille-2">
                <div class="champ"><label for="achatFournisseur">Fournisseur *</label><input class="input" id="achatFournisseur" name="fournisseur" value="{{ d.bcFournisseur ?? (d.proformas[d.indexMoinsDisante].fournisseur ?? '') }}" required></div>
                <div class="champ"><label for="achatMontant">Montant payé (FCFA) *</label><input class="input" id="achatMontant" name="montant" inputmode="numeric" data-montant value="{{ (d.bcTotal ?? d.montant)|number_format(0, ',', ' ') }}" required></div>
                <div class="champ"><label for="facture">Facture ou reçu *</label><input class="input" type="file" id="facture" name="facture" accept=".pdf,.jpg,.jpeg,.png" required></div>
                <div class="champ"><label for="commentaire">Commentaire</label><input class="input" id="commentaire" name="commentaire" placeholder="Facultatif"></div>
            </div>
            <div><button class="btn btn-success">Confirmer l'achat (signature apposée)</button></div>
        </form>
    {% endif %}
</div>
```

Fichier : `src/Controller/DemandeController.php` (extrait)

```php
    #[Route('/demandes/{id}/action/{action}', name: 'demande_action', methods: ['POST'])]
    public function action(Request $request, Demande $demande, string $action): Response
    {
        $utilisateur = $this->utilisateur();
        if (!$this->isCsrfTokenValid('action'.$demande->id, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Recommencez.');

            return $this->redirectToRoute('demande', ['id' => $demande->id]);
        }

        $champ = fn (string $nom): string => trim((string) $request->request->get($nom, ''));
        $nombre = fn (string $nom): int => (int) preg_replace('/\D/', '', $champ($nom));

        try {
            $message = match ($action) {
                'valider-n1' => $this->executer(fn () => $this->circuit->validerN1($demande, $utilisateur), 'FED validée : votre signature a été apposée.'),
                'rejeter' => $this->executerAvecMotif($champ('motif'), fn () => $this->circuit->rejeter($demande, $utilisateur, $champ('motif')), 'Demande rejetée : le demandeur est prévenu.'),
                'valider-raf' => $this->executer(fn () => $this->circuit->validerRaf($demande, $utilisateur, $champ('reserve')), 'Validation (1) enregistrée et signée.'),
                'retourner-n1' => $this->executerAvecMotif($champ('motif'), fn () => $this->circuit->retournerAuN1($demande, $utilisateur, $champ('motif')), 'FED retournée au N+1.'),
                'valider-cfo' => $this->validerCfo($request, $demande, $utilisateur, $nombre('montant'), $champ('reserve')),
                'retourner-raf' => $this->executerAvecMotif($champ('motif'), fn () => $this->circuit->retournerAuRaf($demande, $utilisateur, $champ('motif')), 'FED retournée au RAL/HF.'),
                'signer-menue' => $this->executer(fn () => $this->circuit->signerFicheMenue($demande, $utilisateur), 'Fiche de menues dépenses signée.'),
                'delivrer-bc' => $this->delivrerBc($request, $demande, $utilisateur),
                'confirmer-achat' => $this->confirmerAchat($request, $demande, $utilisateur),
                'viser-compta' => $this->viserCompta($request, $demande, $utilisateur),
                default => throw $this->createNotFoundException(),
            };
            $this->journal->noter($message, $demande->reference);
            $this->addFlash('success', $message);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (\LogicException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('demande', ['id' => $demande->id]);
    }

    private function executer(callable $action, string $message): string
    {
        $action();

        return $message;
    }

    private function executerAvecMotif(string $motif, callable $action, string $message): string
    {
        if (mb_strlen($motif) < 10) {
            throw new \InvalidArgumentException('Le motif est obligatoire (10 caractères minimum).');
        }

        return $this->executer($action, $message);
    }

    private function validerCfo(Request $request, Demande $d, Utilisateur $cfo, int $montant, string $reserve): string
    {
        $proforma = (int) $request->request->get('proforma', -1);
        if (!isset($d->proformas[$proforma]) || $d->proformas[$proforma]['fournisseur'] === '') {
            throw new \InvalidArgumentException('Choisissez la pro-forma retenue.');
        }
        if ($montant <= 0) {
            throw new \InvalidArgumentException('Saisissez le montant validé.');
        }
        $this->circuit->validerCfo($d, $cfo, $proforma, $montant, $reserve);

        return $d->estMenue() ? 'FED validée : la fiche de menues dépenses est transmise au RAL/HF.' : 'FED validée : le bon de commande est à établir par la Comptabilité.';
    }

    private function delivrerBc(Request $request, Demande $d, Utilisateur $compta): string
    {
        $lignes = [];
        foreach ($request->request->all('lignes') as $ligne) {
            $designation = trim((string) ($ligne['designation'] ?? ''));
            $quantite = (int) ($ligne['quantite'] ?? 0);
            $prix = (int) preg_replace('/\D/', '', (string) ($ligne['prixUnitaire'] ?? ''));
            if ($designation !== '' && $quantite > 0 && $prix > 0) {
                $lignes[] = ['designation' => $designation, 'quantite' => $quantite, 'prixUnitaire' => $prix];
            }
        }
        $fournisseur = trim((string) $request->request->get('fournisseur'));
        if ($fournisseur === '' || !$lignes) {
            throw new \InvalidArgumentException('Renseignez le fournisseur et au moins une ligne complète (désignation, quantité, prix).');
        }

        $this->circuit->delivrerBonDeCommande($d, $compta, [
            'fournisseur' => $fournisseur,
            'adresse' => trim((string) $request->request->get('adresse')) ?: null,
            'reference' => trim((string) $request->request->get('reference')) ?: null,
            'telephone' => trim((string) $request->request->get('telephone')) ?: null,
            'email' => trim((string) $request->request->get('email')) ?: null,
            'lignes' => $lignes,
            'conditions' => trim((string) $request->request->get('conditions')) ?: 'à la livraison',
        ]);

        return sprintf('Bon de commande %s délivré à Facilities.', $d->bcNumero);
    }

    private function confirmerAchat(Request $request, Demande $d, Utilisateur $facilities): string
    {
        $fournisseur = trim((string) $request->request->get('fournisseur'));
        $montant = (int) preg_replace('/\D/', '', (string) $request->request->get('montant'));
        $facture = $request->files->get('facture');
        $erreur = $this->fichiers->verifier($facture, true);
        if ($fournisseur === '' || $montant <= 0) {
            throw new \InvalidArgumentException('Renseignez le fournisseur et le montant payé.');
        }
        if ($erreur) {
            throw new \InvalidArgumentException('Facture ou reçu : '.$erreur);
        }
        $nom = $this->fichiers->enregistrer($facture, $d->reference.'_facture');
        $this->circuit->confirmerAchat($d, $facilities, $fournisseur, $montant, $nom, trim((string) $request->request->get('commentaire')));

        return 'Achat confirmé.';
    }

    private function viserCompta(Request $request, Demande $d, Utilisateur $compta): string
    {
        $nombre = fn (string $nom): int => (int) preg_replace('/\D/', '', (string) $request->request->get($nom));
        $imputation = trim((string) $request->request->get('imputation'));
        $designation = trim((string) $request->request->get('designation'));
        if ($imputation === '' || $designation === '' || $nombre('budgetPrevisionnel') <= 0) {
            throw new \InvalidArgumentException("Renseignez le budget prévisionnel, l'imputation et la désignation.");
        }
        $pieces = [];
        foreach ($request->files->all('pieces') as $piece) {
            if ($piece === null) {
                continue;
            }
            $erreur = $this->fichiers->verifier($piece, true);
            if ($erreur) {
                throw new \InvalidArgumentException('Pièce justificative : '.$erreur);
            }
            $pieces[] = $this->fichiers->enregistrer($piece, $d->reference.'_piece');
        }

        $this->circuit->viserCompta($d, $compta, [
            'budgetPrevisionnel' => $nombre('budgetPrevisionnel'),
            'realisationMensuelle' => $nombre('realisationMensuelle'),
            'imputation' => $imputation,
            'designation' => $designation,
            'pieces' => $pieces,
        ]);

        return sprintf('Fiche visée (N° %s) : la demande est clôturée.', $d->comptaNumero);
    }
```

Fichier : `public/js/demande.js`

```javascript
document.addEventListener('DOMContentLoaded', () => {
    const enNombre = (texte) => Number(String(texte).replace(/\D/g, '')) || 0;
    const avecEspaces = (nombre) => String(nombre).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');

    document.addEventListener('input', (evenement) => {
        if (evenement.target.matches('[data-montant]')) {
            const nombre = enNombre(evenement.target.value);
            evenement.target.value = nombre ? avecEspaces(nombre) : '';
        }
    });

    document.querySelectorAll('[data-remplit]').forEach((liste) => {
        liste.addEventListener('change', () => {
            const montant = liste.selectedOptions[0].dataset.montant;
            document.querySelector(liste.dataset.remplit).value = avecEspaces(montant);
        });
    });

    const bon = document.querySelector('[data-bon-commande]');
    if (!bon) {
        return;
    }

    const repertoire = bon.querySelector('[data-repertoire]');
    if (repertoire) {
        repertoire.addEventListener('change', () => {
            const choix = repertoire.selectedOptions[0];
            if (!choix.value) {
                return;
            }
            bon.querySelector('#fournisseur').value = choix.value;
            ['adresse', 'telephone', 'email'].forEach((champ) => {
                if (choix.dataset[champ]) {
                    bon.querySelector('#' + champ).value = choix.dataset[champ];
                }
            });
        });
    }
    const corps = bon.querySelector('[data-lignes]');
    const caseTotal = bon.querySelector('[data-total]');
    const avertissement = bon.querySelector('[data-avertissement]');
    const montantFed = Number(caseTotal.dataset.montantFed);

    function calculer() {
        let total = 0;
        corps.querySelectorAll('[data-ligne]').forEach((ligne) => {
            const quantite = Number(ligne.querySelector('[data-quantite]').value) || 0;
            const montant = quantite * enNombre(ligne.querySelector('[data-prix]').value);
            ligne.querySelector('[data-total-ligne]').textContent = montant ? avecEspaces(montant) + ' FCFA' : '';
            total += montant;
        });
        caseTotal.textContent = avecEspaces(total) + ' FCFA';
        avertissement.textContent = total > montantFed
            ? 'Attention : le total dépasse le montant validé sur la FED (' + avecEspaces(montantFed) + ' FCFA).'
            : '';
    }

    bon.querySelector('[data-ajouter-ligne]').addEventListener('click', () => {
        const numero = corps.querySelectorAll('[data-ligne]').length;
        const nouvelle = corps.querySelector('[data-ligne]').cloneNode(true);
        nouvelle.querySelector('td').textContent = numero + 1;
        nouvelle.querySelectorAll('input').forEach((champ) => {
            champ.name = champ.name.replace(/\[\d+\]/, '[' + numero + ']');
            champ.value = '';
        });
        corps.appendChild(nouvelle);
        calculer();
    });

    bon.addEventListener('input', calculer);
    calculer();
});
```

---

## 8. Administration : nouveau compte

- **Adresse** : `/utilisateurs/nouveau`
- **Pour qui** : Administrateurs

Le champ « Mot de passe provisoire » est prérempli avec une proposition (méthode `motDePasseProvisoire()`) ; l'administrateur peut la garder ou la remplacer. Le serveur vérifie la règle 8 caractères / 1 chiffre.

Fichier : `templates/utilisateur/nouveau.html.twig`

```twig
{% extends 'base.html.twig' %}

{% block title %}Nouveau compte{% endblock %}

{% block body %}
    <div class="page-head">
        <div>
            <h1>Nouveau compte</h1>
            <p class="muted">Pour les chefs de département, validateurs (RAL/HF, CFO, DG, Comptabilité) et administrateurs. La personne se connecte avec le mot de passe provisoire, puis doit choisir le sien.</p>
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
                        <option value="{{ code }}" {{ (saisie.role ?? 'ROLE_MANAGER') == code ? 'selected' }}>{{ libelle }}</option>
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

        <div class="partie">Mot de passe provisoire</div>
        <div class="champ" style="max-width: 360px">
            <label for="motDePasse">Mot de passe provisoire *</label>
            <input class="input" id="motDePasse" name="motDePasse" value="{{ motDePasseSuggere }}" autocomplete="off">
            <span class="aide">Une proposition est déjà écrite : gardez-la ou remplacez-la (8 caractères dont 1 chiffre). L'utilisateur devra la changer à sa première connexion.</span>
            {% if erreurs.motDePasse is defined %}<span class="erreur">{{ erreurs.motDePasse }}</span>{% endif %}
        </div>

        <div class="partie">Options</div>
        <label class="case"><input type="checkbox" name="responsable" {{ saisie.responsable is defined ? 'checked' }}> Chef de département : devient le N+1 de tous les membres du département choisi (remplace le responsable actuel)</label>
        <label class="case"><input type="checkbox" name="facilities" {{ saisie.facilities is defined ? 'checked' }}> Membre de Facilities (effectue les achats et tire la FED finale)</label>
        <label class="case"><input type="checkbox" name="accesRepertoire" {{ saisie.accesRepertoire is defined ? 'checked' }}> Accès au répertoire des fournisseurs (Communication ; déjà inclus pour Facilities)</label>
        <label class="case"><input type="checkbox" name="compteMenuesDepenses" {{ saisie.compteMenuesDepenses is defined ? 'checked' }}> Ouvrir un compte menues dépenses</label>

        <div class="actions">
            <a href="{{ path('utilisateurs') }}" class="btn btn-ghost">Annuler</a>
            <button class="btn btn-primary">Créer le compte</button>
        </div>
    </form>
{% endblock %}
```

Fichier : `src/Controller/UtilisateurController.php` (extrait)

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
            if (!isset(Utilisateur::ROLES[$champ('role')])) {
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
                    ->setAccesRepertoire(isset($saisie['accesRepertoire']))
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
                $journal->noter('Création d\'un compte par l\'administrateur', $email);

                return $this->render('utilisateur/identifiants.html.twig', ['u' => $utilisateur, 'motDePasse' => $motDePasse, 'nouveau' => true]);
            }
        }

        return $this->render('utilisateur/nouveau.html.twig', [
            'saisie' => $saisie,
            'erreurs' => $erreurs,
            'roles' => Utilisateur::ROLES,
            'departements' => $departements->findBy([], ['nom' => 'ASC']),
            'responsables' => $utilisateurs->findResponsables(),
            'domaine' => $domaine,
            'motDePasseSuggere' => $saisie['motDePasse'] ?? $this->motDePasseProvisoire(),
        ]);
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
```

Fichier : `templates/utilisateur/identifiants.html.twig`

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

---

## 9. Administration : modifier un compte et réinitialiser le mot de passe

- **Adresse** : `/utilisateurs/<n°>`
- **Pour qui** : Administrateurs

Fichier : `templates/utilisateur/modifier.html.twig`

```twig
{% extends 'base.html.twig' %}

{% block title %}{{ u.nomComplet }}{% endblock %}

{% block body %}
    <div class="page-head">
        <div>
            <h1>{{ u.nomComplet }}</h1>
            <p class="muted">{{ u.email }} · compte créé le {{ u.creeLe|date('d/m/Y') }} · signature {{ u.signature ? 'enregistrée' : 'non enregistrée' }}</p>
        </div>
        <a href="{{ path('utilisateurs') }}" class="btn btn-ghost">Retour à la liste</a>
    </div>

    {% if erreurs.formulaire is defined %}<div class="alert alert-error">{{ erreurs.formulaire }}</div>{% endif %}

    <form method="post" class="card sans-survol formulaire" style="max-width: 760px">
        <input type="hidden" name="_token" value="{{ csrf_token('utilisateur' ~ u.id) }}">
        <div class="grille-2">
            <div class="champ">
                <label for="fonction">Fonction *</label>
                <input class="input" id="fonction" name="fonction" value="{{ u.fonction }}">
                {% if erreurs.fonction is defined %}<span class="erreur">{{ erreurs.fonction }}</span>{% endif %}
            </div>
            <div class="champ">
                <label for="role">Rôle *</label>
                <select class="input" id="role" name="role">
                    {% for code, libelle in roles %}
                        <option value="{{ code }}" {{ u.role == code ? 'selected' }}>{{ libelle }}</option>
                    {% endfor %}
                </select>
                {% if erreurs.role is defined %}<span class="erreur">{{ erreurs.role }}</span>{% endif %}
            </div>
            <div class="champ">
                <label for="departement">Département *</label>
                <select class="input" id="departement" name="departement">
                    <option value="">Choisir…</option>
                    {% for dep in departements %}
                        <option value="{{ dep.id }}" {{ u.departement == dep ? 'selected' }}>{{ dep.nom }}</option>
                    {% endfor %}
                </select>
                {% if erreurs.departement is defined %}<span class="erreur">{{ erreurs.departement }}</span>{% endif %}
            </div>
            <div class="champ">
                {% if u.estResponsable %}
                    <label for="n1">N+1 du responsable</label>
                    <select class="input" id="n1" name="n1">
                        <option value="">Aucun</option>
                        {% for r in responsables|filter(r => r != u) %}
                            <option value="{{ r.id }}" {{ u.n1 == r ? 'selected' }}>{{ r.nomComplet }} – {{ r.fonction }} ({{ r.departement }})</option>
                        {% endfor %}
                    </select>
                    <span class="aide">{{ u.prenom }} est responsable de son département : choisissez qui signe ses propres FED (par exemple la Direction Générale).</span>
                    {% if erreurs.n1 is defined %}<span class="erreur">{{ erreurs.n1 }}</span>{% endif %}
                {% else %}
                    <span class="partie-libelle">N+1</span>
                    <b>{{ u.n1 ? u.n1.nomComplet ~ ' (responsable du département)' : 'Aucun : le département n\'a pas de responsable' }}</b>
                    <span class="aide">Le N+1 est le responsable du département. Il se change dans Administration › Départements.</span>
                {% endif %}
            </div>
        </div>

        <div class="partie">Autorisations</div>
        <label class="case"><input type="checkbox" name="actif" {{ u.actif ? 'checked' }}> Compte actif (peut se connecter)</label>
        <label class="case"><input type="checkbox" name="facilities" {{ u.facilities ? 'checked' }}> Membre de Facilities (effectue les achats et tire la FED finale)</label>
        <label class="case"><input type="checkbox" name="accesRepertoire" {{ u.accesRepertoire ? 'checked' }}> Accès au répertoire des fournisseurs (Communication ; déjà inclus pour Facilities)</label>
        <label class="case">
            <input type="checkbox" name="compteMenuesDepenses" {{ u.compteMenuesDepenses ? 'checked' }}>
            Compte menues dépenses {{ u.numeroCompteMd ? '(n° ' ~ u.numeroCompteMd ~ ')' : '(un numéro sera attribué)' }}
        </label>

        <div class="actions">
            <a href="{{ path('utilisateurs') }}" class="btn btn-ghost">Annuler</a>
            <button class="btn btn-primary">Enregistrer</button>
        </div>
    </form>

    <form method="post" action="{{ path('utilisateur_reinitialiser', {id: u.id}) }}" class="card sans-survol formulaire" style="max-width: 760px">
        <input type="hidden" name="_token" value="{{ csrf_token('reinitialiser' ~ u.id) }}">
        <div class="partie">Mot de passe oublié</div>
        <p class="aide">Attribuez un nouveau mot de passe provisoire (gardez la proposition ou écrivez le vôtre) : {{ u.prenom }} devra le remplacer à sa prochaine connexion.</p>
        <div class="groupe-boutons">
            <input class="input" name="motDePasse" value="{{ motDePasseSuggere }}" autocomplete="off" style="max-width: 260px" aria-label="Nouveau mot de passe provisoire">
            <button class="btn btn-ghost" onclick="return confirm('Remplacer le mot de passe de {{ u.nomComplet|e('js') }} ?')">Réinitialiser le mot de passe</button>
        </div>
    </form>
{% endblock %}
```

Fichier : `src/Controller/UtilisateurController.php` (extrait)

```php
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
                    ->setFacilities($request->request->has('facilities'))
                    ->setAccesRepertoire($request->request->has('accesRepertoire'));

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
            'motDePasseSuggere' => $this->motDePasseProvisoire(),
        ]);
    }

    #[Route('/utilisateurs/{id}/reinitialiser', name: 'utilisateur_reinitialiser', methods: ['POST'])]
    public function reinitialiser(Request $request, Utilisateur $utilisateur, UserPasswordHasherInterface $hasher, EntityManagerInterface $em, Journal $journal): Response
    {
        $motDePasse = trim((string) $request->request->get('motDePasse'));
        if (!$this->isCsrfTokenValid('reinitialiser'.$utilisateur->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Recommencez.');

            return $this->redirectToRoute('utilisateur_modifier', ['id' => $utilisateur->getId()]);
        }
        if (!preg_match('/^(?=.*\d).{8,}$/', $motDePasse)) {
            $this->addFlash('error', 'Le mot de passe provisoire doit faire 8 caractères minimum, dont au moins 1 chiffre.');

            return $this->redirectToRoute('utilisateur_modifier', ['id' => $utilisateur->getId()]);
        }

        $utilisateur->setMotDePasse($hasher->hashPassword($utilisateur, $motDePasse))->setMotDePasseProvisoire(true);
        $em->flush();
        $journal->noter('Réinitialisation du mot de passe', $utilisateur->getEmail());

        return $this->render('utilisateur/identifiants.html.twig', ['u' => $utilisateur, 'motDePasse' => $motDePasse, 'nouveau' => false]);
    }
```

---

## 10. Administration : liste des utilisateurs, liens d'inscription, demandes en attente

- **Adresse** : `/utilisateurs`
- **Pour qui** : Administrateurs

Les boutons Valider / Refuser sont deux petits formulaires par ligne.

Fichier : `templates/utilisateur/index.html.twig`

```twig
{% extends 'base.html.twig' %}

{% block title %}Utilisateurs{% endblock %}

{% block body %}
    <div class="page-head">
        <div>
            <h1>Utilisateurs</h1>
            <p class="muted">Chaque utilisateur appartient à un département. Son N+1, qui signe ses FED, est le responsable de ce département.</p>
        </div>
        <div class="groupe-boutons">
            <input type="search" class="input recherche" placeholder="Rechercher un nom, un département…" data-filtre-tableau="#tableUtilisateurs">
            <a href="{{ path('utilisateur_nouveau') }}" class="btn btn-primary">Nouveau compte</a>
        </div>
    </div>

    <div class="card sans-survol">
        <div class="card-head"><h2>Liens d'inscription</h2></div>
        <div class="liens-inscription">
            <div>
                <b>Collaborateurs (utilisateurs standards)</b>
                <span class="aide">Public. Le compte créé est toujours « Demandeur » et actif tout de suite.</span>
                <div class="groupe-boutons"><input class="input" readonly value="{{ url('inscription') }}" id="lienCollaborateurs"><button type="button" class="btn btn-ghost btn-petit" data-copier="#lienCollaborateurs">Copier</button></div>
            </div>
            <div>
                <b>Responsables et administrateurs</b>
                <span class="aide">Secret : à donner uniquement aux chefs de département, validateurs et administrateurs. Chaque compte créé attend votre validation ci-dessous.</span>
                <div class="groupe-boutons"><input class="input" readonly value="{{ url('inscription_responsables', {cle: cle}) }}" id="lienResponsables"><button type="button" class="btn btn-ghost btn-petit" data-copier="#lienResponsables">Copier</button></div>
            </div>
        </div>
    </div>

    {% if enAttente %}
        <div class="card sans-survol">
            <div class="card-head"><h2>Demandes de compte responsable en attente</h2><span class="badge b-warning">{{ enAttente|length }}</span></div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Personne</th><th>Rôle demandé</th><th>Département</th><th>Demandé le</th><th></th></tr></thead>
                    <tbody>
                    {% for u in enAttente %}
                        <tr>
                            <td><b>{{ u.nomComplet }}</b><div class="muted petit">{{ u.email }} · {{ u.fonction }}</div></td>
                            <td>{{ u.roleLibelle }}{% if u.chefDemande %} <span class="badge b-info">Chef de département</span>{% endif %}</td>
                            <td>{{ u.departement }}</td>
                            <td>{{ u.creeLe|date('d/m/Y H:i') }}</td>
                            <td>
                                <div class="groupe-boutons">
                                    <form method="post" action="{{ path('utilisateur_valider', {id: u.id}) }}">
                                        <input type="hidden" name="_token" value="{{ csrf_token('demande' ~ u.id) }}">
                                        <button class="btn btn-success btn-petit">Valider</button>
                                    </form>
                                    <form method="post" action="{{ path('utilisateur_refuser', {id: u.id}) }}" onsubmit="return confirm('Refuser et supprimer cette demande ?')">
                                        <input type="hidden" name="_token" value="{{ csrf_token('demande' ~ u.id) }}">
                                        <button class="btn btn-ghost btn-petit">Refuser</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    {% endfor %}
                    </tbody>
                </table>
            </div>
        </div>
    {% endif %}

    <div class="table-wrap">
        <table id="tableUtilisateurs">
            <thead>
            <tr>
                <th>Utilisateur</th>
                <th>Fonction</th>
                <th>Département</th>
                <th>Rôle</th>
                <th>N+1</th>
                <th>Menues dépenses</th>
                <th>Statut</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            {% for u in utilisateurs %}
                <tr>
                    <td>
                        <div class="who">
                            <span class="avatar">{{ u.initiales }}</span>
                            <div><b>{{ u.nomComplet }}</b><div class="muted petit">{{ u.email }}</div></div>
                        </div>
                    </td>
                    <td>{{ u.fonction }}</td>
                    <td>{{ u.departement }}</td>
                    <td>{{ u.roleLibelle }}{% if u.estResponsable %} <span class="badge b-info">Responsable</span>{% endif %}</td>
                    <td>
                        {% if u.n1 %}
                            {{ u.n1.nomComplet }}
                        {% else %}
                            <span class="muted">—</span>
                        {% endif %}
                    </td>
                    <td>{{ u.compteMenuesDepenses ? u.numeroCompteMd : '—' }}</td>
                    <td>
                        {% if u.actif %}<span class="badge b-success">Actif</span>{% else %}<span class="badge b-neutral">Désactivé</span>{% endif %}
                        {% if u.facilities %}<span class="badge b-info">Facilities</span>{% endif %}
                        {% if u.motDePasseProvisoire %}<span class="badge b-warning">Mot de passe provisoire</span>{% endif %}
                    </td>
                    <td><a href="{{ path('utilisateur_modifier', {id: u.id}) }}" class="btn btn-ghost btn-petit">Modifier</a></td>
                </tr>
            {% endfor %}
            </tbody>
        </table>
    </div>
{% endblock %}
```

Fichier : `src/Controller/UtilisateurController.php` (extrait)

```php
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
        if ($this->isCsrfTokenValid('demande'.$utilisateur->getId(), (string) $request->request->get('_token')) && $utilisateur->isEnAttenteValidation()) {
            $email = $utilisateur->getEmail();
            $em->remove($utilisateur);
            $em->flush();
            $journal->noter('Refus d\'une demande de compte responsable', $email);
            $this->addFlash('success', sprintf('Demande de %s refusée et supprimée.', $email));
        }

        return $this->redirectToRoute('utilisateurs');
    }
```

---

## 11. Administration : départements

- **Adresse** : `/departements`
- **Pour qui** : Administrateurs

Un formulaire « Ajouter » en haut, et un formulaire par ligne (nom + responsable) relié à son bouton « Enregistrer » par l'attribut `form="dep<n°>"`.

Fichier : `templates/admin/departements.html.twig`

```twig
{% extends 'base.html.twig' %}

{% block title %}Départements{% endblock %}

{% block body %}
    <div class="page-head">
        <div>
            <h1>Départements</h1>
            <p class="muted">Chaque département a un responsable : c'est le N+1 de tous ses membres, qui signe leurs FED.</p>
        </div>
    </div>

    <form method="post" class="card sans-survol groupe-boutons">
        <input type="hidden" name="_token" value="{{ csrf_token('departement') }}">
        <input class="input recherche" name="nom" placeholder="Nom du nouveau département" maxlength="100">
        <button class="btn btn-primary">Ajouter</button>
        {% if erreur %}<span class="erreur">{{ erreur }}</span>{% endif %}
    </form>

    <div class="table-wrap">
        <table>
            <thead><tr><th>Département</th><th>Responsable (N+1 du département)</th><th>N+1 du responsable</th><th class="num">Membres</th><th></th></tr></thead>
            <tbody>
            {% for dep in departements %}
                <tr>
                    <td><input class="input champ-departement" name="nom" form="dep{{ dep.id }}" value="{{ dep.nom }}" maxlength="100"></td>
                    <td class="pile-serree">
                        <select class="input" name="responsable" form="dep{{ dep.id }}">
                            <option value="">— Aucun —</option>
                            {% for u in membres[dep.id] %}
                                <option value="{{ u.id }}" {{ dep.responsable == u ? 'selected' }}>{{ u.nomComplet }} – {{ u.fonction }}</option>
                            {% endfor %}
                        </select>
                        {% if not dep.responsable %}<span><span class="badge b-warning">À désigner</span></span>{% endif %}
                    </td>
                    <td>
                        {% if dep.responsable %}
                            {{ dep.responsable.n1 ? dep.responsable.n1.nomComplet : '—' }}
                            <a href="{{ path('utilisateur_modifier', {id: dep.responsable.id}) }}" class="petit">modifier</a>
                        {% else %}—{% endif %}
                    </td>
                    <td class="num">{{ membres[dep.id]|length }}</td>
                    <td>
                        <form method="post" id="dep{{ dep.id }}" action="{{ path('departement_modifier', {id: dep.id}) }}">
                            <input type="hidden" name="_token" value="{{ csrf_token('departement' ~ dep.id) }}">
                            <button class="btn btn-ghost btn-petit">Enregistrer</button>
                        </form>
                    </td>
                </tr>
            {% endfor %}
            </tbody>
        </table>
    </div>
    <p class="aide">Le responsable est choisi parmi les membres actifs du département. Si c'était un simple demandeur, il devient automatiquement Manager.</p>
{% endblock %}
```

Fichier : `src/Controller/AdministrationController.php`

```php
<?php

namespace App\Controller;

use App\Entity\Departement;
use App\Repository\DepartementRepository;
use App\Repository\JournalAuditRepository;
use App\Repository\UtilisateurRepository;
use App\Service\Journal;
use App\Service\Responsables;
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
        Journal $journal,
        Responsables $responsables,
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
            $departement->setNom($nom);
            $reattribuees = $responsables->designer($departement, $responsable, $this->getUser());
            $journal->noter('Modification du département', $nom);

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
```

---

## 12. Notifications : « Tout marquer comme lu »

- **Adresse** : `/notifications`
- **Pour qui** : Toute personne connectée

Fichier : `templates/notification/index.html.twig`

```twig
{% extends 'base.html.twig' %}

{% block title %}Notifications{% endblock %}

{% block body %}
    <div class="page-head">
        <div>
            <h1>Notifications</h1>
            <p class="muted">Les 100 dernières. Une notification est marquée comme lue quand vous ouvrez la demande.</p>
        </div>
        <form method="post" action="{{ path('notifications_lues') }}">
            <input type="hidden" name="_token" value="{{ csrf_token('notifications') }}">
            <button class="btn btn-ghost">Tout marquer comme lu</button>
        </form>
    </div>

    <div class="liste">
        {% for n in notifications %}
            <a class="liste-item {{ n.lue ? '' : 'non-lue' }}" href="{{ n.demande ? path('demande', {id: n.demande.id}) : '#' }}">
                <span>{{ n.message }}</span>
                <small>{{ n.le|date('d/m/Y H:i') }}</small>
            </a>
        {% else %}
            <div class="vide">Aucune notification.</div>
        {% endfor %}
    </div>
{% endblock %}
```

Fichier : `src/Controller/NotificationController.php`

```php
<?php

namespace App\Controller;

use App\Repository\NotificationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class NotificationController extends AbstractController
{
    #[Route('/notifications', name: 'notifications')]
    public function index(NotificationRepository $notifications): Response
    {
        return $this->render('notification/index.html.twig', [
            'notifications' => $notifications->findBy(['destinataire' => $this->getUser()], ['le' => 'DESC'], 100),
        ]);
    }

    #[Route('/notifications/tout-lire', name: 'notifications_lues', methods: ['POST'])]
    public function toutLire(Request $request, NotificationRepository $notifications): Response
    {
        if ($this->isCsrfTokenValid('notifications', (string) $request->request->get('_token'))) {
            $notifications->marquerLues($this->getUser());
        }

        return $this->redirectToRoute('notifications');
    }
}
```

---
