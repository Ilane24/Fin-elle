# Changement expliqué : la création de compte par liens

**Ce que vous avez demandé** : que les comptes se créent **par des liens** : un lien pour les collaborateurs (utilisateurs standards), un autre lien pour les comptes responsables et administrateurs.

---

## 1. Les deux liens, en clair

| | Lien collaborateurs | Lien responsables et administrateurs |
|---|---|---|
| Adresse | `/inscription` | `/inscription-responsables/<clé secrète>` |
| Qui le connaît | Tout le monde (lien « Créer un compte » de la page de connexion) | Seulement ceux à qui l'administrateur le donne |
| Rôle du compte créé | Toujours « Demandeur » | Choisi dans le formulaire : Manager (N+1), RAL/HF, CFO, DG, Comptabilité, Administrateur |
| Case « Je suis chef de ce département » | Non | Oui |
| Le compte est actif | Tout de suite | **Après validation par un administrateur** |
| Exception | — | S'il n'existe **aucun** administrateur, le premier compte devient administrateur, actif tout de suite |

L'administrateur retrouve les deux liens, avec un bouton **Copier**, en haut de **Administration › Utilisateurs**.

### Pourquoi une validation par l'administrateur ?

Un lien se transfère facilement (mail, WhatsApp…). Sans validation, quelqu'un qui récupère le lien pourrait se donner le rôle d'administrateur ou de chef de département et valider ses propres achats. Avec la validation, le lien ne fait que **déposer une demande** : c'est toujours un administrateur qui donne les droits.

### Pourquoi l'exception du premier administrateur ?

Pour pouvoir valider, il faut un administrateur. Le tout premier ne peut donc pas attendre une validation : tant que la base n'a aucun administrateur actif, le lien crée directement un administrateur. Dès qu'il existe, l'exception ne joue plus. Cela permet d'installer le site **sans passer par le Terminal**. (La commande `app:creer-admin` et le compte par défaut restent disponibles.)

### Le parcours d'un chef de département

```
1. L'administrateur copie le lien responsables et l'envoie à Jean
2. Jean ouvre le lien, remplit : identité, fonction, rôle « Manager (N+1) »,
   département REMEDIATION, coche « Je suis chef de ce département », N+1 : la DG,
   choisit son mot de passe
3. Page « Demande envoyée » ; les administrateurs reçoivent une notification
   (Jean ne peut pas encore se connecter : « compte en attente de validation »)
4. L'administrateur : Utilisateurs › « Demandes en attente » › Valider
   → le compte devient actif ET Jean devient chef (N+1) de REMEDIATION
5. Jean se connecte, enregistre sa signature, arrive sur « À traiter »
```

« Refuser » supprime la demande.

---

## 2. La clé secrète

Dans `.env` (et en production dans `.env.local`, avec une autre valeur) :

```dotenv
# Clé secrète du lien d'inscription des responsables et administrateurs (en production : en générer une nouvelle dans .env.local)
APP_CLE_RESPONSABLES=ad0cb691c9c2c97a2a370642
```


Pour générer une clé : `php -r "echo bin2hex(random_bytes(12)), PHP_EOL;"` (24 caractères au hasard). **Changer la clé rend l'ancien lien inutilisable** : c'est la façon de « fermer » un lien qui aurait trop circulé.

---

## 3. La base de données

```php
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204171701 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Inscription des responsables par lien : compte en attente de validation, demande de chef de département';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD en_attente_validation TINYINT DEFAULT 0 NOT NULL, ADD chef_demande TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP en_attente_validation, DROP chef_demande');
    }
}
```


Deux colonnes sur `utilisateur`, à 0 par défaut :

- `en_attente_validation` : le compte a été demandé par le lien responsables et n'est pas encore validé ;
- `chef_demande` : la personne a coché « Je suis chef de ce département » ; appliqué à la validation.

```php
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

    public function estResponsableOuAdministration
```


---

## 4. La page d'inscription des responsables

### Le contrôleur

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
```


Ligne par ligne, l'essentiel :

- `{cle}` dans l'adresse : Symfony passe la fin de l'adresse dans la variable `$cle`. `hash_equals()` la compare à la clé attendue ; si elle est fausse → **404 « page introuvable »**, comme si la page n'existait pas.
- `array_diff_key(Utilisateur::ROLES, ['ROLE_DEMANDEUR' => true])` : la liste des rôles **sans** « Demandeur » (les demandeurs passent par l'autre lien).
- Mêmes contrôles qu'à l'inscription standard (champs, adresse du domaine, mot de passe), mais la personne choisit son rôle.
- `$premierAdministrateur` : vrai s'il n'y a aucun administrateur actif. Dans ce cas : rôle forcé à Administrateur, compte actif, connexion immédiate, redirection vers la signature.
- Sinon : compte **inactif et en attente**, notification aux administrateurs, page « Demande envoyée ».

### Le formulaire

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
        <div class="alert alert-warning"><b>Aucun super administrateur n'existe encore.</b><p>Le compte créé maintenant deviendra le super administrateur de Fin'Elle et sera actif immédiatement.</p></div>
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
                {% if aucunAdministrateur %}
                    <b>Super administrateur</b>
                    <input type="hidden" name="role" value="ROLE_SUPER_ADMIN">
                {% else %}
                    <select class="input" id="role" name="role">
                        {% for code, libelle in roles %}
                            <option value="{{ code }}" {{ (saisie.role ?? 'ROLE_MANAGER') == code ? 'selected' }}>{{ libelle }}</option>
                        {% endfor %}
                    </select>
                {% endif %}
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


Quand il n'y a pas encore d'administrateur, la liste des rôles est grisée sur « Administrateur » (`disabled`). Un champ grisé n'est pas envoyé par le navigateur : le champ caché `role` envoie la valeur à sa place. (Le serveur force de toute façon le rôle.)

```twig
{% extends 'base_simple.html.twig' %}

{% block title %}Demande envoyée{% endblock %}

{% block body %}
    <h1>Demande envoyée</h1>
    <div class="alert alert-success">
        <b>Votre compte {{ u.roleLibelle }} a bien été créé.</b>
        <p>Il est en attente de validation par l'administrateur, qui vient d'être prévenu. Vous pourrez vous connecter dès qu'il l'aura validé.</p>
    </div>
    <p class="muted">{{ u.nomComplet }} · {{ u.email }} · {{ u.departement }}{{ u.chefDemande ? ' · chef de département' }}</p>
    <p class="bas-de-carte"><a href="{{ path('connexion_responsables') }}">Aller à la connexion responsables</a></p>
{% endblock %}
```


---

## 5. La connexion d'un compte en attente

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


Avant même de vérifier le mot de passe, un compte en attente est refusé avec : « Votre compte est en attente de validation par l'administrateur. »

---

## 6. Côté administrateur

### Prévenir les administrateurs

```php
    public function notifierAdministrateurs(string $message): void
    {
        foreach ($this->utilisateurs->findBy(['role' => Utilisateur::ROLES_ADMINISTRATION, 'actif' => true]) as $administrateur) {
            $this->em->persist(new Notification($administrateur, null, $message));
        }
    }
```


Une notification « sans demande » (la colonne `demande` est vide) pour chaque administrateur actif : le compteur rouge de la cloche augmente.

### Valider ou refuser

```php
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

    #[Route('/utilisateurs/nouveau'
```


- `index()` sépare les comptes normaux (`enAttenteValidation = false`) des demandes en attente, et transmet la clé pour afficher le lien.
- `valider()` : compte actif, plus en attente. Si la personne avait coché « chef de département », elle devient responsable du département grâce au service `Responsables` (les FED en attente de ce département lui sont transmises).
- `refuser()` : supprime la demande. C'est sans risque : un compte en attente n'a encore ni signature, ni demande, ni visa.

### La page Utilisateurs (extrait)

```twig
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
                                {% if not app.user.peutGerer(u) %}
                                    <span class="muted petit">À valider par le super administrateur</span>
                                {% else %}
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
                                {% endif %}
```


`url()` (et non `path()`) écrit l'adresse **complète**, avec `http://…`, prête à être copiée.

### Le bouton « Copier » (`public/js/app.js`)

```javascript
    document.querySelectorAll('[data-copier]').forEach((bouton) => {
        bouton.addEventListener('click', () => {
            const champ = document.querySelector(bouton.dataset.copier);
            champ.select();
            const copie = navigator.clipboard
                ? navigator.clipboard.writeText(champ.value)
                : Promise.resolve(document.execCommand('copy'));
            copie.then(() => {
                bouton.textContent = 'Copié !';
                setTimeout(() => { bouton.textContent = 'Copier'; }, 2000);
            });
```


Ce qu'il fait exactement : il sélectionne le texte du champ, le copie dans le presse-papiers et affiche « Copié ! » pendant 2 secondes. `navigator.clipboard` est la méthode moderne, mais les navigateurs ne l'autorisent qu'en HTTPS ou sur `localhost`. Sur le réseau interne en simple `http://`, c'est l'ancienne méthode `document.execCommand('copy')` qui prend le relais.

---

## 7. Ce qui ne change pas

- Le lien collaborateurs (`/inscription`) fonctionne exactement comme avant.
- L'administrateur peut toujours créer un compte lui-même (« Nouveau compte », avec mot de passe provisoire) : utile pour quelqu'un qui n'arrive pas à s'inscrire.
- La commande `app:creer-admin` et le compte par défaut `admin@cofina-demo.com` restent disponibles.

---

## 8. Ce qui a été testé

- Les deux liens s'affichent dans Administration › Utilisateurs ; une mauvaise clé donne « page introuvable » (404).
- Formulaire vide refusé avec les bons messages ; la liste des rôles ne propose pas « Demandeur ».
- Jean demande un compte chef de REMEDIATION : page « Demande envoyée », connexion refusée (« en attente de validation »), les administrateurs voient la notification et la demande.
- Validation : Jean devient actif et chef (N+1) de REMEDIATION, se connecte et doit enregistrer sa signature.
- Refus d'une autre demande : supprimée.
- Base vide (production) : la page annonce « Aucun administrateur n'existe encore », le premier compte devient administrateur, actif et connecté directement.
- Tous les parcours précédents fonctionnent toujours.
