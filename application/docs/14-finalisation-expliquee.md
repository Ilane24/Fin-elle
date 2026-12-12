# Étape finale expliquée : sécurité, performance, tests, historique, fournisseurs, rappels et e-mails

Ce document explique tout ce qui a été ajouté pour **finaliser** l'application avant sa mise en service dans toute l'organisation.

| N° | Ajout | Partie |
|---|---|---|
| A1 | Blocage après 5 mots de passe faux (15 min) | [1](#1-limiter-les-essais-de-mot-de-passe-a1) |
| A2 | Déconnexion après 30 min d'inactivité | [2](#2-deconnexion-apres-30-minutes-dinactivite-a2) |
| A3 | Pages d'erreur en français | [3](#3-pages-derreur-en-francais-a3) |
| A4 | Listes rapides et paginées | [4](#4-listes-rapides-et-paginees-a4) |
| A5 | Tests automatiques | [5](#5-tests-automatiques-a5) |
| A7 | Guide utilisateur par rôle | [6](#6-guide-utilisateur-a7) |
| B9 | Historique mensuel et export Excel | [7](#7-historique-mensuel-et-export-b9) |
| B10 | Répertoire des fournisseurs (Facilities et Communication) | [8](#8-repertoire-des-fournisseurs-b10) |
| B12 | Rappels et alertes du délai de 72 h | [9](#9-rappels-du-delai-de-72-h-b12) |
| B13 | Notifications par e-mail | [10](#10-notifications-par-e-mail-b13) |
| + | Barre de recherche dans la liste des remplaçants | [11](#11-recherche-dans-la-liste-des-remplacants) |
| + | Mise à jour de sécurité des bibliothèques | [12](#12-mises-a-jour-de-securite) |

Nouvelles bibliothèques installées avec Composer : `symfony/rate-limiter` (compter les essais de connexion), `symfony/mailer` (envoyer les e-mails), et pour les tests seulement `symfony/test-pack` (PHPUnit) et `dama/doctrine-test-bundle` (annuler chaque test).

---

## 1. Limiter les essais de mot de passe (A1)

Fichier : `config/packages/security.yaml` (extrait)

```yaml
            login_throttling:
                max_attempts: 5
                interval: '15 minutes'
```


Trois lignes de réglage : Symfony compte les échecs de connexion **par adresse e-mail et par poste**. Au 6ᵉ essai dans les 15 minutes, la connexion est refusée sans même vérifier le mot de passe. Cela empêche quelqu'un d'essayer des milliers de mots de passe.

Le message affiché vient du contrôleur de connexion :

Fichier : `src/Controller/SecurityController.php` (extrait)

```php
        $message = match (true) {
            $erreur === null => $request->query->has('expiree') ? 'Votre session a expiré après une période d\'inactivité. Reconnectez-vous.' : null,
            $erreur instanceof TooManyLoginAttemptsAuthenticationException => 'Trop de tentatives de connexion. Pour votre sécurité, réessayez dans 15 minutes.',
            $erreur instanceof CustomUserMessageAccountStatusException => $erreur->getMessageKey(),
            $erreur instanceof InvalidCsrfTokenException => 'Le formulaire a expiré. Recommencez.',
            default => 'E-mail ou mot de passe incorrect.',
        };
```


`TooManyLoginAttemptsAuthenticationException` est l'erreur envoyée par Symfony quand la limite est atteinte.

---

## 2. Déconnexion après 30 minutes d'inactivité (A2)

Fichier : `src/EventSubscriber/InactiviteSubscriber.php`

```php
<?php

namespace App\EventSubscriber;

use App\Entity\Utilisateur;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class InactiviteSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private Security $security,
        private UrlGeneratorInterface $urls,
        #[Autowire('%env(int:APP_INACTIVITE_MINUTES)%')] private int $minutes,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['verifier', 5]];
    }

    public function verifier(RequestEvent $event): void
    {
        $requete = $event->getRequest();
        if (!$event->isMainRequest() || !$requete->hasSession() || !$this->security->getUser() instanceof Utilisateur) {
            return;
        }

        $session = $requete->getSession();
        $maintenant = time();
        $derniere = (int) $session->get('derniere_activite', $maintenant);

        if ($maintenant - $derniere > $this->minutes * 60) {
            $this->security->logout(false);
            $event->setResponse(new RedirectResponse($this->urls->generate('connexion', ['expiree' => 1])));

            return;
        }
        $session->set('derniere_activite', $maintenant);
    }
}
```


À **chaque page** demandée par une personne connectée :

1. on lit dans la session l'heure de sa dernière action (`derniere_activite`) ;
2. si elle date de plus de 30 minutes, on la **déconnecte** (`$this->security->logout(false)`) et on l'envoie sur la page de connexion avec `?expiree=1`, qui affiche « Votre session a expiré… » ;
3. sinon, on note l'heure actuelle.

La durée se règle dans `.env` (`APP_INACTIVITE_MINUTES=30`) sans toucher au code.

---

## 3. Pages d'erreur en français (A3)

Fichier : `templates/bundles/TwigBundle/Exception/error.html.twig`

```twig
{% extends 'base_simple.html.twig' %}

{% set titres = {
    403: ['Accès refusé', "Vous n'avez pas les droits nécessaires pour ouvrir cette page."],
    404: ['Page introuvable', "Cette page n'existe pas ou n'est plus disponible. Vérifiez l'adresse, ou revenez à l'accueil."],
    405: ['Action non autorisée', "Cette action ne peut pas être faite de cette façon. Revenez à la page précédente."],
    429: ['Trop de tentatives', 'Patientez quelques minutes avant de réessayer.'],
} %}
{% set titre = titres[status_code][0] ?? 'Une erreur est survenue' %}
{% set message = titres[status_code][1] ?? "Le service rencontre un problème inattendu. Réessayez dans quelques instants ; si le problème continue, prévenez l'administrateur." %}

{% block title %}{{ titre }}{% endblock %}

{% block body %}
    <span class="badge b-neutral">Erreur {{ status_code }}</span>
    <h1>{{ titre }}</h1>
    <p class="muted">{{ message }}</p>
    <a href="{{ path('accueil') }}" class="btn btn-primary btn-large">Retour à l'accueil</a>
{% endblock %}
```


Le chemin `templates/bundles/TwigBundle/Exception/error.html.twig` est **reconnu par Symfony** : en production, il remplace la page d'erreur anglaise par défaut. Le tableau `titres` donne un titre et une phrase claire selon le code (403 accès refusé, 404 page introuvable, 429 trop de tentatives) ; toute autre erreur (500…) affiche un message général, sans jamais montrer de détail technique.

En développement (sur votre Mac), Symfony affiche toujours sa page détaillée, utile pour corriger. Pour voir la page de production en étant connecté : `http://localhost:8000/_error/404` (ou `/_error/403`).

---

## 4. Listes rapides et paginées (A4)

**Avant**, les pages « Demandes », « À traiter » et le tableau de bord chargeaient **toutes** les demandes de la base, puis PHP gardait celles que la personne pouvait voir. Avec quelques milliers de FED, cela devient lent.

**Maintenant**, c'est **la base de données** qui fait le tri et ne renvoie que 25 lignes à la fois.

Fichier : `src/Repository/DemandeRepository.php` (extrait)

```php
    public function requeteVisibles(Utilisateur $moi, array $filtres = []): QueryBuilder
    {
        $requete = $this->createQueryBuilder('d')
            ->innerJoin('d.demandeur', 'dem')->addSelect('dem')
            ->innerJoin('dem.departement', 'dep')
            ->orderBy('d.creeLe', 'DESC')->addOrderBy('d.id', 'DESC');

        if (!in_array($moi->getRole(), Circuit::ROLES_QUI_VOIENT_TOUT, true)) {
            $condition = 'd.demandeur = :moi OR d.n1 = :moi OR d.n1Absent = :moi'
                .' OR EXISTS (SELECT v.id FROM App\\Entity\\Visa v WHERE v.demande = d AND v.signataire = :moi)';
            if ($moi->isFacilities()) {
                $condition .= ' OR d.debutAchat IS NOT NULL';
            }
            $requete->andWhere($condition)->setParameter('moi', $moi);
        }

        if (($filtres['q'] ?? '') !== '') {
            $requete->andWhere('d.reference LIKE :q OR d.objet LIKE :q OR dem.nom LIKE :q OR dem.prenom LIKE :q')
                ->setParameter('q', '%'.$filtres['q'].'%');
        }
        if (($filtres['statut'] ?? '') !== '') {
            $requete->andWhere('d.statut = :statut')->setParameter('statut', $filtres['statut']);
        }
        if (($filtres['type'] ?? '') !== '') {
            $requete->andWhere('d.type = :type')->setParameter('type', $filtres['type']);
        }
        if (($filtres['departement'] ?? '') !== '') {
            $requete->andWhere('dep.id = :departement')->setParameter('departement', (int) $filtres['departement']);
        }
        if (preg_match('/^\\d{4}-\\d{2}$/', $filtres['mois'] ?? '')) {
            $debut = new \DateTimeImmutable($filtres['mois'].'-01 00:00:00');
            $requete->andWhere('d.creeLe >= :debut AND d.creeLe < :fin')
                ->setParameter('debut', $debut)
                ->setParameter('fin', $debut->modify('+1 month'));
        }

        return $requete;
    }

    public function pageVisibles(Utilisateur $moi, array $filtres, int $page): Paginator
    {
        $requete = $this->requeteVisibles($moi, $filtres)
            ->setFirstResult((max(1, $page) - 1) * self::PAR_PAGE)
            ->setMaxResults(self::PAR_PAGE);

        return new Paginator($requete, false);
    }

    public function compter(QueryBuilder $requete): int
    {
        return (int) (clone $requete)->select('COUNT(d.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
    }

    public function sommeMontantValide(QueryBuilder $requete): int
    {
        return (int) (clone $requete)->select('COALESCE(SUM(d.montantValide), 0)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
    }

    /** @return Demande[] les demandes
```


- `requeteVisibles()` écrit en DQL (le SQL de Doctrine) la même règle que `Circuit::peutVoir()` : tout voir pour Admin, RAL/HF, CFO, DG, Comptabilité ; sinon ses demandes, celles dont on est le N+1 (ou le N+1 absent), celles qu'on a signées (`EXISTS … Visa`), et pour Facilities celles où l'achat a commencé.
- Elle accepte des **filtres** (recherche, statut, type, département, mois), réutilisés par l'historique.
- `pageVisibles()` découpe en pages de 25 avec le `Paginator` de Doctrine.
- `compter()` et `sommeMontantValide()` font un `COUNT` ou une `SUM` en SQL, sans charger les lignes.

Fichier : `src/Repository/DemandeRepository.php` (extrait)

```php
    /** @return Demande[] les demandes qui pourraient attendre cette personne (à confirmer avec Circuit::estActeurAttendu) */
    public function findCandidatesATraiter(Utilisateur $moi): array
    {
        $statuts = self::STATUTS_PAR_ROLE[$moi->getRole()] ?? [];
        if ($moi->isFacilities()) {
            $statuts = array_merge($statuts, ['md_achat', 'bc_achat']);
        }

        $requete = $this->createQueryBuilder('d')
            ->innerJoin('d.demandeur', 'dem')->addSelect('dem')
            ->where("d.statut = 'attente_n1' AND d.n1 = :moi")
            ->setParameter('moi', $moi)
            ->orderBy('d.creeLe', 'DESC');
        if ($statuts) {
            $requete->orWhere('d.statut IN (:statuts)')->setParameter('statuts', $statuts);
        }

        return $requete->getQuery()->getResult();
    }
```


« À traiter » ne charge plus que les demandes **aux statuts qui concernent la personne** (par exemple `attente_raf` et `md_raf` pour le RAL/HF), puis `Circuit::estActeurAttendu()` confirme une à une, comme avant.

La page « Demandes » a une **recherche côté serveur** (elle cherche dans toutes les demandes, pas seulement la page affichée) et des boutons « Précédente / Suivante ».

---

## 5. Tests automatiques (A5)

Les tests vérifient **en une seconde** que tout marche encore après une modification. Une commande :

```bash
composer tests
```

Elle crée une **base de test séparée** (`finelle_test`, vos données ne sont jamais touchées), la remplit avec les données de démonstration, puis lance PHPUnit. Résultat attendu : `OK (29 tests, …)`.

| Fichier | Ce qu'il vérifie |
|---|---|
| `tests/Unitaire/MontantEnLettresTest.php` | Les montants en lettres (21, 80, 85 000, 1 190 000…) |
| `tests/Unitaire/DemandeTest.php` | Les cases « Montant achat », la pro-forma la moins chère, le seuil DG de 150 001, le délai de 72 h |
| `tests/Circuit/CircuitTest.php` | Le circuit complet sur la vraie base : menue dépense avec reprise des signatures, DG, bascule en bon de commande, BC jusqu'à la clôture, personne ne valide sa propre demande, rejet et version 2, retour au N+1, modification après signature détectée, remplaçant, e-mails envoyés, rappels des 72 h |
| `tests/Pages/PagesTest.php` | Les pages comme dans un navigateur : redirection vers la connexion, lien responsables absent, accès refusés, répertoire, historique et export, recherche, **blocage après 5 essais**, **expiration de session** |

Chaque test de circuit est **annulé à la fin** (`dama/doctrine-test-bundle`) : les tests peuvent créer des demandes sans se gêner les uns les autres.

Fichier : `tests/Circuit/CircuitTest.php` (extrait)

```php
    public function testMenueDepenseSansDgAvecRepriseDesSignatures(): void
    {
        $d = $this->fed('fatou.diallo', Demande::MENUE, 90000);
        self::assertSame('attente_n1', $d->statut);
        $this->jusquAuCfo($d, 90000);

        self::assertSame('md_achat', $d->statut, 'RAL/HF et Direction Centrale ont déjà signé : leurs signatures sont reprises, pas de DG sous 150 001 FCFA.');
        self::assertTrue($this->visa($d, 'md_raf')->reprise);
        self::assertTrue($this->visa($d, 'md_dc')->reprise);
        self::assertNull($this->visa($d, 'md_dg'));
        self::assertNotNull($d->debutAchat);
    }
```


Un test se lit comme une phrase : on crée une FED, on fait valider par le N+1, le RAL/HF et le CFO, puis on **affirme** (`assertSame`, `assertTrue`) ce qui doit être vrai. Si une modification casse le circuit, le test le dit immédiatement, avec la phrase d'explication.

Sur votre Mac, `composer tests` utilise MySQL de MAMP (la base `finelle_test` est créée automatiquement).

---

## 6. Guide utilisateur (A7)

`docs/guide-utilisateur/README.md` : un guide **non technique**, rôle par rôle (demandeur, N+1 et remplaçant, RAL/HF, CFO, DG, Comptabilité, Facilities, répertoire, administrateur), avec les questions fréquentes. C'est le « guide utilisateur » exigé par le cahier des charges (§12).

---

## 7. Historique mensuel et export (B9)

Fichier : `src/Controller/HistoriqueController.php`

```php
<?php

namespace App\Controller;

use App\Entity\Demande;
use App\Entity\Utilisateur;
use App\Repository\DemandeRepository;
use App\Repository\DepartementRepository;
use App\Service\Journal;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

class HistoriqueController extends AbstractController
{
    #[Route('/historique', name: 'historique')]
    public function index(Request $request, DemandeRepository $demandes, DepartementRepository $departements): Response
    {
        $filtres = $this->filtres($request);
        $requete = $demandes->requeteVisibles($this->moi(), $filtres);
        $page = max(1, $request->query->getInt('page', 1));
        $resultats = $demandes->pageVisibles($this->moi(), $filtres, $page);

        $parStatut = [];
        foreach ((clone $requete)->select('d.statut AS statut, COUNT(d.id) AS nombre')->resetDQLPart('orderBy')->groupBy('d.statut')->getQuery()->getArrayResult() as $ligne) {
            $parStatut[$ligne['statut']] = (int) $ligne['nombre'];
        }

        return $this->render('historique/index.html.twig', [
            'filtres' => $filtres,
            'demandes' => $resultats,
            'total' => count($resultats),
            'montantValide' => $demandes->sommeMontantValide($requete),
            'parStatut' => $parStatut,
            'page' => $page,
            'pages' => max(1, (int) ceil(count($resultats) / DemandeRepository::PAR_PAGE)),
            'departements' => $departements->findBy([], ['nom' => 'ASC']),
            'statuts' => Demande::STATUTS,
        ]);
    }

    #[Route('/historique/export', name: 'historique_export')]
    public function export(Request $request, DemandeRepository $demandes, Journal $journal): StreamedResponse
    {
        $filtres = $this->filtres($request);
        $lignes = $demandes->requeteVisibles($this->moi(), $filtres)->getQuery()->toIterable();
        $journal->noter('Export de l\'historique (Excel / CSV)', $filtres['mois'] ?: 'toutes périodes');

        $reponse = new StreamedResponse(function () use ($lignes) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\u{FEFF}");
            fputcsv($sortie, ['Référence', 'Date', 'Demandeur', 'Département', 'Type', 'Objet', 'Montant estimé (FCFA)', 'Montant validé (FCFA)', 'Statut', 'Validateur N+1', 'En remplacement de', 'N° bon de commande', 'Date de l\'achat', 'Fournisseur de l\'achat', 'Montant payé (FCFA)'], ';', '"', '');
            foreach ($lignes as $d) {
                fputcsv($sortie, [
                    $d->reference,
                    $d->creeLe->format('d/m/Y'),
                    $d->demandeur->getNomComplet(),
                    (string) $d->demandeur->getDepartement(),
                    $d->getTypeLibelle(),
                    $d->objet,
                    $d->montantEstime,
                    $d->montantValide,
                    $d->getStatutLibelle(),
                    $d->n1->getNomComplet(),
                    $d->n1Absent?->getNomComplet(),
                    $d->bcNumero,
                    $d->dateAchat?->format('d/m/Y H:i'),
                    $d->achatFournisseur,
                    $d->achatMontant,
                ], ';', '"', '');
            }
            fclose($sortie);
        });
        $nom = 'historique-finelle-'.($filtres['mois'] ?: 'tout').'.csv';
        $reponse->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $reponse->headers->set('Content-Disposition', 'attachment; filename="'.$nom.'"');

        return $reponse;
    }

    private function filtres(Request $request): array
    {
        $mois = (string) $request->query->get('mois', date('Y-m'));

        return [
            'mois' => preg_match('/^\d{4}-\d{2}$/', $mois) ? $mois : '',
            'statut' => isset(Demande::STATUTS[$request->query->get('statut')]) ? (string) $request->query->get('statut') : '',
            'type' => in_array($request->query->get('type'), [Demande::MENUE, Demande::BON_COMMANDE], true) ? (string) $request->query->get('type') : '',
            'departement' => ctype_digit((string) $request->query->get('departement')) ? (string) $request->query->get('departement') : '',
            'q' => trim((string) $request->query->get('q', '')),
        ];
    }

    private function moi(): Utilisateur
    {
        $moi = $this->getUser();
        if (!$moi instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }

        return $moi;
    }
}
```


- La page **Historique mensuel** (`/historique`) s'ouvre sur le **mois en cours**. Filtres : mois, statut, département, type, recherche. Elle affiche le nombre de demandes, le montant validé, les clôturées et les rejetées, puis la liste paginée.
- Chacun ne voit que **les demandes qu'il a le droit de voir** (même règle que partout).
- **Exporter (Excel / CSV)** télécharge un fichier `historique-finelle-2026-12.csv` avec les mêmes filtres. Il s'ouvre **directement dans Excel** avec les accents et les colonnes séparées, grâce à deux détails : le caractère invisible `\u{FEFF}` au début (il dit à Excel « ce fichier est en UTF-8 ») et le séparateur `;` (celui d'Excel en français).
- `StreamedResponse` écrit le fichier **ligne par ligne** au fil de la lecture (`toIterable()`) : même 10 000 lignes ne saturent pas la mémoire.
- Chaque export est noté dans le journal d'audit.

---

## 8. Répertoire des fournisseurs (B10)

### Qui y a accès

Fichier : `src/Entity/Utilisateur.php` (extrait)

```php
    public function peutGererRepertoire(): bool
    {
        return $this->actif && ($this->facilities || $this->accesRepertoire || $this->role === 'ROLE_ADMIN');
    }
```


Les membres de **Facilities**, les personnes dont l'administrateur a coché **« Accès au répertoire des fournisseurs »** (la **Communication**), et les administrateurs. Les autres reçoivent « accès refusé » et ne voient pas le menu.

### La table et la page

Fichier : `src/Entity/Fournisseur.php`

```php
<?php

namespace App\Entity;

use App\Repository\FournisseurRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FournisseurRepository::class)]
class Fournisseur
{
    public const TYPES = ['fournisseur' => 'Fournisseur', 'prestataire' => 'Prestataire'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 150, unique: true)]
    public string $nom = '';

    #[ORM\Column(length: 20)]
    public string $type = 'fournisseur';

    #[ORM\Column(length: 150, nullable: true)]
    public ?string $domaine = null;

    #[ORM\Column(length: 150, nullable: true)]
    public ?string $contact = null;

    #[ORM\Column(length: 30, nullable: true)]
    public ?string $telephone = null;

    #[ORM\Column(length: 180, nullable: true)]
    public ?string $email = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $adresse = null;

    #[ORM\Column]
    public bool $actif = true;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Utilisateur $ajoutePar = null;

    #[ORM\Column(type: 'datetime_immutable')]
    public \DateTimeImmutable $creeLe;

    public function __construct()
    {
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getTypeLibelle(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
```


Fichier : `src/Controller/FournisseurController.php`

```php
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
```


Ajout, modification, désactivation (un fournisseur inactif n'est plus proposé, mais son historique reste). Le nom est unique.

### Utilisation dans les formulaires

- **FED** : les champs « Proforma 1 à 3 » proposent les noms du répertoire pendant la saisie (balise HTML `<datalist>` : simple suggestion, on peut toujours taper un autre nom).
- **Bon de commande** : une liste « Choisir dans le répertoire des fournisseurs » remplit le nom, l'adresse, le téléphone et l'e-mail (quelques lignes dans `public/js/demande.js`).

---

## 9. Rappels du délai de 72 h (B12)

Fichier : `src/Service/RappelsAchats.php`

```php
<?php

namespace App\Service;

use App\Repository\DemandeRepository;
use Doctrine\ORM\EntityManagerInterface;

class RappelsAchats
{
    public const HEURES_AVANT_ECHEANCE = 24;

    public function __construct(
        private DemandeRepository $demandes,
        private Notificateur $notificateur,
        private EntityManagerInterface $em,
    ) {
    }

    /** @return array{rappels: int, retards: int} */
    public function executer(): array
    {
        $resultat = ['rappels' => 0, 'retards' => 0];
        $maintenant = new \DateTimeImmutable();

        foreach ($this->demandes->findBy(['statut' => ['md_achat', 'bc_achat']]) as $d) {
            $echeance = $d->getEcheanceAchat();
            if ($echeance === null) {
                continue;
            }

            if ($maintenant > $echeance && !$d->retardAchatSignale) {
                $message = sprintf("Délai de 72 h dépassé : l'achat de la demande %s devait être fait avant le %s.", $d->reference, $echeance->format('d/m/Y à H:i'));
                $this->notificateur->notifierFacilities($d, $message);
                $this->notificateur->notifierRole('ROLE_RAF', $d, $message);
                $this->notificateur->notifier($d->demandeur, $d, $message);
                $d->retardAchatSignale = true;
                $d->rappelAchatEnvoye = true;
                ++$resultat['retards'];
            } elseif ($maintenant <= $echeance && !$d->rappelAchatEnvoye && $maintenant > $echeance->modify('-'.self::HEURES_AVANT_ECHEANCE.' hours')) {
                $message = sprintf("Rappel : il reste moins de %d h pour effectuer l'achat de la demande %s (échéance le %s).", self::HEURES_AVANT_ECHEANCE, $d->reference, $echeance->format('d/m/Y à H:i'));
                $this->notificateur->notifierFacilities($d, $message);
                $this->notificateur->notifier($d->demandeur, $d, $message);
                $d->rappelAchatEnvoye = true;
                ++$resultat['rappels'];
            }
        }
        $this->em->flush();

        return $resultat;
    }
}
```


Pour chaque achat en cours :

- **moins de 24 h restantes** et pas encore de rappel → notification (et e-mail) à Facilities et au demandeur ;
- **délai dépassé** et pas encore signalé → alerte à Facilities, au RAL/HF et au demandeur.

Deux colonnes (`rappel_achat_envoye`, `retard_achat_signale`) garantissent qu'**un même message ne part qu'une fois**.

**Qui lance la vérification ?** Deux façons, qui se complètent :

Fichier : `src/EventSubscriber/RappelsAutomatiquesSubscriber.php`

```php
<?php

namespace App\EventSubscriber;

use App\Service\RappelsAchats;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class RappelsAutomatiquesSubscriber implements EventSubscriberInterface
{
    private const INTERVALLE_SECONDES = 900;

    public function __construct(
        private RappelsAchats $rappels,
        #[Autowire(service: 'cache.app')] private CacheItemPoolInterface $cache,
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'executer'];
    }

    public function executer(TerminateEvent $event): void
    {
        $repere = $this->cache->getItem('rappels_achats_dernier_passage');
        if ($repere->isHit()) {
            return;
        }
        $repere->set(time())->expiresAfter(self::INTERVALLE_SECONDES);
        $this->cache->save($repere);

        try {
            $this->rappels->executer();
        } catch (\Throwable $erreur) {
            $this->logger->error('Rappels des achats impossibles', ['erreur' => $erreur->getMessage()]);
        }
    }
}
```


- **Automatiquement** : après chaque page affichée (`KernelEvents::TERMINATE`, c'est-à-dire **après** que la page est partie vers le navigateur, donc sans ralentir personne), au plus **une fois toutes les 15 minutes** (repère mémorisé dans le cache). Rien à installer.
- **Par une tâche planifiée** (`php bin/console app:rappels-achats`) pour que les rappels partent aussi la nuit et le week-end : voir `15-serveur-de-messagerie.md`.

---

## 10. Notifications par e-mail (B13)

Fichier : `src/Service/Courriel.php`

```php
<?php

namespace App\Service;

use App\Entity\Demande;
use App\Entity\Utilisateur;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class Courriel
{
    public function __construct(
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urls,
        private LoggerInterface $logger,
        #[Autowire('%env(MAILER_FROM)%')] private string $expediteur,
    ) {
    }

    public function envoyer(Utilisateur $destinataire, string $message, ?Demande $demande = null): void
    {
        $lien = $demande?->id
            ? $this->urls->generate('demande', ['id' => $demande->id], UrlGeneratorInterface::ABSOLUTE_URL)
            : $this->urls->generate('notifications', [], UrlGeneratorInterface::ABSOLUTE_URL);

        $email = (new TemplatedEmail())
            ->from(new Address($this->expediteur, "Fin'Elle"))
            ->to(new Address($destinataire->getEmail(), $destinataire->getNomComplet()))
            ->subject("Fin'Elle · ".($demande ? $demande->reference.' · ' : '').mb_strimwidth($message, 0, 80, '…'))
            ->htmlTemplate('email/notification.html.twig')
            ->textTemplate('email/notification.txt.twig')
            ->context(['destinataire' => $destinataire, 'message' => $message, 'demande' => $demande, 'lien' => $lien]);

        try {
            $this->mailer->send($email);
        } catch (TransportExceptionInterface $erreur) {
            $this->logger->error("Envoi d'e-mail impossible", ['destinataire' => $destinataire->getEmail(), 'erreur' => $erreur->getMessage()]);
        }
    }
}
```


- `Notificateur::notifier()` appelle maintenant `Courriel::envoyer()` : **chaque notification de la cloche part aussi par e-mail**, sans rien changer au reste du circuit.
- L'e-mail reprend le message, la référence et le montant, avec un bouton **« Ouvrir dans Fin'Elle »** vers la demande (gabarits `templates/email/notification.html.twig` et `.txt.twig`).
- Si le serveur de messagerie ne répond pas, l'erreur est **notée dans le journal technique** et l'application continue : la notification reste dans la cloche.
- Réglages dans `.env` / `.env.local` : `MAILER_DSN` (le serveur), `MAILER_FROM` (l'expéditeur), `APP_URL` (l'adresse du site pour le bouton).

**Ce que vous devez faire pour le serveur de messagerie** : voir `15-serveur-de-messagerie.md`.

---

## 11. Recherche dans la liste des remplaçants

Fichier : `public/js/fed.js` (extrait)

```javascript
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

    validateur
```


Ce que fait ce code, exactement :

1. Il garde une copie des personnes de chaque groupe de la liste.
2. À chaque lettre tapée, il retire toutes les options, puis remet seulement celles qui contiennent **tous les mots** tapés (nom, fonction ou département), **sans tenir compte des accents ni des majuscules** (`normalize('NFD')` enlève les accents : « Kone » trouve « Koné »).
3. La personne déjà choisie reste toujours dans la liste.
4. Il affiche « 3 remplaçant(s) trouvé(s) ».

On retire et remet les options (plutôt que de les cacher) car Safari ne sait pas cacher une option de liste.

---

## 12. Mises à jour de sécurité

`composer audit` signalait 18 failles connues dans Symfony et Twig (redirections vers un autre site, contournements du bac à sable Twig…). Elles sont corrigées en mettant à jour vers Symfony 7.4.24 et Twig 3.31.1 :

```bash
composer update "symfony/*" "twig/*" --with-all-dependencies
composer audit
```

À refaire régulièrement en production (une fois par mois) : `composer audit` dit s'il reste des failles connues.

---

## 13. La base de données

Fichier : `migrations/Version20261212095408.php`

```php
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212095408 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Répertoire des fournisseurs, accès au répertoire, rappels du délai d\'achat de 72 h';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE fournisseur (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(150) NOT NULL, type VARCHAR(20) NOT NULL, domaine VARCHAR(150) DEFAULT NULL, contact VARCHAR(150) DEFAULT NULL, telephone VARCHAR(30) DEFAULT NULL, email VARCHAR(180) DEFAULT NULL, adresse VARCHAR(255) DEFAULT NULL, actif TINYINT NOT NULL, cree_le DATETIME NOT NULL, ajoute_par_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_369ECA326C6E55B5 (nom), INDEX IDX_369ECA32DAA76F43 (ajoute_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE fournisseur ADD CONSTRAINT FK_369ECA32DAA76F43 FOREIGN KEY (ajoute_par_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE demande ADD rappel_achat_envoye TINYINT DEFAULT 0 NOT NULL, ADD retard_achat_signale TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE utilisateur ADD acces_repertoire TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE fournisseur DROP FOREIGN KEY FK_369ECA32DAA76F43');
        $this->addSql('DROP TABLE fournisseur');
        $this->addSql('ALTER TABLE demande DROP rappel_achat_envoye, DROP retard_achat_signale');
        $this->addSql('ALTER TABLE utilisateur DROP acces_repertoire');
    }
}
```

