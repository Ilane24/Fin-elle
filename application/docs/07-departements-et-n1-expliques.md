# Changement expliqué : les départements de Fin'Elle et le N+1 de département

**Ce que vous avez demandé** :

- utiliser la liste réelle des départements : IT, OPERATION (OPS), FINANCES ET COMPTABILITES, FACILITIES, CALL CENTER, CREDIT, CONTROLE INTERNE, REMEDIATION, REMEDIAL, RECOUVREMENT AMIABLE ;
- chaque département est lié à **un** utilisateur, son N+1 ;
- les utilisateurs sont rangés par département et **rattachés automatiquement** au N+1 du département choisi.

---

## 1. Avant / après, en clair

| | Avant | Après |
|---|---|---|
| Qui choisit le N+1 ? | L'utilisateur, dans une liste, à la création du compte | Personne : c'est **le responsable du département** |
| Formulaire « Créer un compte » | Liste « Supérieur hiérarchique (N+1) » | La liste disparaît. Le nom du N+1 s'affiche dès qu'on choisit le département |
| Où est enregistré le N+1 ? | Sur chaque utilisateur (colonne `utilisateur.n1_id`) | Sur le département (nouvelle colonne `departement.responsable_id`) |
| Changer de N+1 pour tout un département | Modifier chaque utilisateur un par un | Changer le responsable **une fois** dans Administration › Départements |
| Le N+1 du responsable lui-même | — | Choisi par l'administrateur dans la fiche du responsable (par exemple la DG) |

**L'idée en une phrase** : on ne stocke plus « le N+1 de Fatou », on stocke « le responsable de FACILITIES ». Le N+1 de Fatou est **calculé** : c'est le responsable de son département.

### Et le responsable, qui est son N+1 ?

Serge est responsable de FACILITIES. S'il crée une FED, il ne peut pas la valider lui-même. Il lui faut donc un N+1 au-dessus de lui : c'est le seul cas où le N+1 est choisi à la main, par l'administrateur, dans la fiche de Serge. Dans la démo, tous les responsables ont la Directrice Générale comme N+1.

> **Un département « DIRECTION GÉNÉRALE »** existe dans les données de démonstration pour ranger la DG (chaque utilisateur doit avoir un département, et la DG n'appartient à aucun des 10). En production, il n'est pas créé automatiquement : l'administrateur l'ajoute s'il en a besoin, ou range la DG ailleurs.

---

## 2. La base de données

### La migration

```php
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202003514 extends AbstractMigration
{
    public const DEPARTEMENTS = [
        'IT (Informatique Technology)',
        'OPERATION (OPS)',
        'FINANCES ET COMPTABILITES',
        'FACILITIES',
        'CALL CENTER',
        'CREDIT',
        'CONTROLE INTERNE',
        'REMEDIATION',
        'REMEDIAL',
        'RECOUVREMENT AMIABLE',
    ];

    public function getDescription(): string
    {
        return 'Chaque département a un responsable (N+1 de ses membres) ; liste des départements de Fin\'Elle';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE departement ADD responsable_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE departement ADD CONSTRAINT FK_C1765B6353C59D72 FOREIGN KEY (responsable_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_C1765B6353C59D72 ON departement (responsable_id)');

        $this->addSql('UPDATE departement d SET d.responsable_id = (
            SELECT u.n1_id FROM utilisateur u INNER JOIN utilisateur chef ON chef.id = u.n1_id
            WHERE u.departement_id = d.id AND chef.departement_id = d.id
            GROUP BY u.n1_id ORDER BY COUNT(*) DESC LIMIT 1
        )');
        $this->addSql('UPDATE utilisateur u INNER JOIN departement d ON d.id = u.departement_id
            SET u.n1_id = NULL WHERE d.responsable_id IS NOT NULL AND d.responsable_id <> u.id');

        foreach (self::DEPARTEMENTS as $nom) {
            $this->addSql('INSERT IGNORE INTO departement (nom) VALUES (?)', [$nom]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('UPDATE utilisateur u INNER JOIN departement d ON d.id = u.departement_id
            SET u.n1_id = d.responsable_id WHERE d.responsable_id <> u.id');
        $this->addSql('ALTER TABLE departement DROP FOREIGN KEY FK_C1765B6353C59D72');
        $this->addSql('DROP INDEX IDX_C1765B6353C59D72 ON departement');
        $this->addSql('ALTER TABLE departement DROP responsable_id');
    }
}
```


Dans l'ordre :

1. **Nouvelle colonne** `departement.responsable_id`, qui pointe vers un utilisateur. `ON DELETE SET NULL` : si ce compte était supprimé, le département n'aurait simplement plus de responsable.
2. **Reprise des données existantes** (pour votre base actuelle, sans rien perdre) : pour chaque département, on cherche le N+1 le plus souvent choisi par ses membres (`GROUP BY … ORDER BY COUNT(*) DESC LIMIT 1`), à condition qu'il soit du même département. Il devient le responsable.
3. On **vide** ensuite l'ancien N+1 des membres ordinaires : il est désormais calculé. On ne garde la colonne `n1_id` que pour les responsables (leur propre N+1).
4. Les **10 départements** sont ajoutés. `INSERT IGNORE` : si un département du même nom existe déjà, la ligne est ignorée au lieu de provoquer une erreur. En production, ils sont donc présents dès l'installation.

La méthode `down()` (retour en arrière) recopie le responsable dans le N+1 de chaque membre, puis supprime la colonne.

### L'entité `Departement`

```php
<?php

namespace App\Entity;

use App\Repository\DepartementRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DepartementRepository::class)]
class Departement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, unique: true)]
    private string $nom = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Utilisateur $responsable = null;

    public function __construct(string $nom = '')
    {
        $this->nom = $nom;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getResponsable(): ?Utilisateur
    {
        return $this->responsable;
    }

    public function setResponsable(?Utilisateur $responsable): static
    {
        $this->responsable = $responsable;

        return $this;
    }

    public function __toString(): string
    {
        return $this->nom;
    }
}
```


Ajout de la propriété `$responsable` avec `getResponsable()` / `setResponsable()`.

### L'entité `Utilisateur` : le N+1 devient calculé

```php
    public function getN1(): ?Utilisateur
    {
        if ($this->estResponsable()) {
            return $this->n1;
        }

        return $this->departement?->getResponsable();
    }

    public function getN1DuResponsable(): ?Utilisateur
    {
        return $this->n1;
    }

    public function setN1DuResponsable(?Utilisateur $n1): static
    {
        $this->n1 = $n1;

        return $this;
    }

    public function estResponsable(): bool
    {
        return $this->departement !== null && $this->departement->getResponsable() === $this;
    }

    public function hasCompteMenuesDepenses
```


- `getN1()` garde **le même nom** qu'avant. Tout le reste de l'application (FED, circuit, PDF, Twig avec `moi.n1`) continue donc de fonctionner sans modification : seule la façon de trouver la réponse a changé.
  - Si la personne est responsable de son département → son N+1 « manuel » (colonne `n1_id`).
  - Sinon → le responsable de son département.
- `getN1DuResponsable()` / `setN1DuResponsable()` remplacent `setN1()` : le nom dit clairement que ce champ ne sert qu'aux responsables.
- `estResponsable()` : vrai si la personne est le responsable de son propre département.
- L'ancienne méthode `isN1DuMemeDepartement()` est supprimée : la règle « N+1 du même département » est maintenant **garantie par construction**.

---

## 3. Création de compte

### Le contrôleur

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
                    : "Compte créé. Votre département n'a pas encore de responsable (N+1) : l'administrateur doit en désigner un avant votre première FED.");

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


Le champ `n1` et ses contrôles ont disparu. On ne fait plus `setN1(...)` : il suffit d'enregistrer le département. Si le département n'a pas encore de responsable, le compte est quand même créé et le message prévient que l'administrateur doit en désigner un avant la première FED.

### Le formulaire (extrait)

```twig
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
```


Chaque option du département porte, dans `data-responsable`, le nom de son responsable.

### Le JavaScript : `public/js/inscription.js`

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


Ce qu'il fait exactement : quand on change de département, il lit le `data-responsable` de l'option choisie et l'écrit à la place de « Supérieur hiérarchique (N+1) ». C'est **seulement de l'affichage** : rien n'est envoyé au serveur, qui retrouve lui-même le N+1 à partir du département. Le script est plus court qu'avant (il ne filtre plus de liste).

---

## 4. Administration

### Administration › Départements

```php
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
```


Chaque ligne du tableau est un petit formulaire : nom du département (renommage possible) et liste de ses membres actifs pour choisir le responsable.

Règles appliquées à l'enregistrement :

- le responsable doit être **membre actif** du département ;
- s'il avait le rôle « Demandeur », il passe automatiquement **Manager** (un N+1 doit pouvoir valider) ;
- l'ancien responsable perd son N+1 « manuel », qui ne lui sert plus : son N+1 devient le nouveau responsable ;
- si le responsable n'a pas de N+1, le message rappelle d'en choisir un dans sa fiche ;
- les **FED déjà en attente** chez l'ancien N+1 sont transmises au nouveau (voir ci-dessous).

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


L'attribut `form="dep12"` relie les champs de la ligne au formulaire placé dans la dernière colonne (même technique que pour la réserve du RAL/HF).

### Les FED en attente suivent le nouveau N+1

```php
    public function reattribuerN1(array $demandeurs, Utilisateur $administrateur): int
    {
        $nombre = 0;
        foreach ($this->demandes->findBy(['statut' => 'attente_n1', 'demandeur' => $demandeurs]) as $d) {
            $nouveau = $d->demandeur->getN1();
            if ($nouveau === null || $nouveau === $d->n1 || $d->estValideeParRemplacant()) {
                continue;
            }
            $d->n1 = $nouveau;
            $this->noter($d, $administrateur, sprintf('Nouveau N+1 : %s (changement de responsable du département)', $nouveau->getNomComplet()));
            $this->notificateur->notifier($nouveau, $d, sprintf('La FED %s de %s attend votre validation.', $d->reference, $d->demandeur->getNomComplet()));
            ++$nombre;
        }
        $this->em->flush();

        return $nombre;
    }
```


Sans cela, une FED envoyée à Serge resterait bloquée si Carine devenait responsable : Serge n'est plus le N+1, et Carine n'était pas le N+1 enregistré sur la FED. La méthode reprend toutes les FED « En attente N+1 » des membres concernés, les attribue au N+1 actuel, l'écrit dans l'historique et prévient le nouveau N+1. Elle est appelée après la modification d'un département et après la modification d'un utilisateur (s'il change de département, par exemple).

Le contrôle « qui doit valider » a aussi été mis à jour :

```php
'attente_n1' => $u === $d->n1 && ($d->estValideeParRemplacant() || $u === $d->demandeur->getN1()),
```


C'est-à-dire : la personne est le N+1 enregistré sur la FED **et** reste le N+1 actuel du demandeur.

### Administration › Utilisateurs › Modifier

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
            'motDePasseSuggere' => $this->motDePasseProvisoire(),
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
}
```


- Pour un membre ordinaire, la page **affiche** son N+1 (le responsable du département) sans permettre de le changer : cela se fait dans Départements.
- Pour un responsable, une liste permet de choisir **son** N+1, parmi les responsables de tous les départements.
- Si un responsable change de département, l'ancien département se retrouve sans responsable (badge « À désigner »).
- On ne peut pas repasser un responsable en simple « Demandeur » sans avoir d'abord désigné un autre responsable.

---

## 5. Données de démonstration et `composer base`

| Département | Responsable (N+1) | Membres |
|---|---|---|
| IT (Informatique Technology) | Yves Brou | Mireille Gbagbo (administratrice) |
| OPERATION (OPS) | Aminata Koné | — |
| FINANCES ET COMPTABILITES | Régis Kouamé (CFO) | Paul Yao (Comptabilité) |
| FACILITIES | Serge Kouadio | Carine Toro (RAL/HF), Fatou Diallo, Awa Ndiaye, Ibrahim Touré, Koffi N'Guessan |
| CALL CENTER | Nadia Cissé | Éric Konan |
| CREDIT | Adama Sanogo | Aïcha Traoré |
| CONTROLE INTERNE, REMEDIATION, REMEDIAL, RECOUVREMENT AMIABLE | À désigner | — |
| DIRECTION GÉNÉRALE (démo) | Mariam Bamba (DG) | — |

Le N+1 de chaque responsable est la DG. Mot de passe de tous les comptes : `demo2026`.

**`composer base` a changé** : il supprime et recrée entièrement la base avant de charger les données.

```json
"base": [
            "@php bin/console doctrine:database:drop --force --if-exists",
            "@php bin/console doctrine:database:create",
            "@php bin/console doctrine:migrations:migrate --no-interaction",
            "@php bin/console doctrine:fixtures:load --append --no-interaction"
        ]
```


Pourquoi : le département pointe vers un utilisateur (son responsable) et l'utilisateur pointe vers un département. Pour vider les tables, Doctrine ne savait plus laquelle supprimer en premier (chacune bloque l'autre). Repartir d'une base neuve évite le problème ; `--append` indique qu'il n'y a plus rien à vider. Les données de démonstration réutilisent les 10 départements créés par la migration.

---

## 6. Ce qui a été testé

- Création de compte : plus de liste N+1 ; choisir CREDIT affiche « Adama SANOGO – Responsable Crédit », choisir REMEDIAL affiche « Pas encore de responsable » et le compte est créé avec un message d'avertissement.
- Serge (responsable de FACILITIES) crée une FED : elle part chez la DG, qui la valide comme N+1.
- L'administratrice désigne le nouvel inscrit responsable de REMEDIAL : il passe Manager, puis on lui choisit la DG comme N+1.
- L'administratrice remplace Serge par Carine à la tête de FACILITIES : la FED en attente de Koffi est transmise à Carine, qui peut la valider ; Serge ne la voit plus.
- Les parcours complets de l'étape 4 (menue dépense, bon de commande, rejet, retours, PDF, droits) fonctionnent toujours.
