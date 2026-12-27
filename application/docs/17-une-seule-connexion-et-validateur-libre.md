# 17. Une seule page de connexion, et tout le monde peut valider une FED

Ce document explique les changements demandés :

1. Le système hiérarchique reste, mais **seulement pour ranger** les gens (départements, chefs). Un N+1 ou un chef de département peut changer à tout moment (licenciement, fin de contrat…).
2. Donc **tout le monde peut faire une demande ET valider une demande**, quel que soit son rang.
3. **Une seule page de connexion** est la porte d'entrée du site.
4. **Seuls les administrateurs créent les accès**, avec un mot de passe par défaut. À sa première connexion, la personne change ce mot de passe, puis enregistre sa signature, et seulement après elle entre dans la plateforme.

## En résumé, terre à terre

| Avant | Maintenant |
|---|---|
| Deux pages de connexion : `/connexion` et `/espace-responsables` | Une seule : `/connexion` |
| Deux pages d'inscription : `/inscription` et `/inscription-responsables/<clé>` | Aucune. Seul l'admin crée les comptes |
| Le N+1 valide ; s'il est absent, on choisit un « remplaçant » | Le demandeur choisit **n'importe quel utilisateur** comme validateur. Son N+1 est juste proposé par défaut |
| Une fois la FED envoyée, impossible de changer de validateur | Bouton **« Changer de validateur »** tant que la FED n'est pas validée |
| Compte désactivé : ses FED à valider restaient bloquées | Les demandeurs concernés sont prévenus et choisissent quelqu'un d'autre |

Les étapes RAL/HF, CFO, DG, Comptabilité et Facilities ne changent pas : ce sont des **fonctions** dans l'entreprise, pas des niveaux hiérarchiques. Elles restent liées au rôle du compte.

Les anciennes adresses (`/espace-responsables`, `/inscription`, `/inscription-responsables/…`) ne cassent pas : elles renvoient vers `/connexion`, pour ceux qui les avaient en favori.

---

## Partie 1 : une seule porte d'entrée

### Fichiers supprimés

- `src/Controller/InscriptionController.php` et `src/Controller/InscriptionResponsableController.php` (les deux pages d'inscription) ;
- `templates/inscription/` (leurs formulaires et la page « compte en attente ») ;
- `public/js/inscription.js` ;
- la ligne `APP_CLE_RESPONSABLES` dans `.env` (la clé du lien secret ne sert plus).

### La page de connexion

`src/Controller/SecurityController.php`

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

        return $this->pageDeConnexion($request, $authentification);
    }

    #[Route('/espace-responsables', name: 'ancienne_connexion_responsables')]
    #[Route('/inscription', name: 'ancienne_inscription')]
    #[Route('/inscription-responsables/{cle}', name: 'ancienne_inscription_responsables')]
    public function anciennesAdresses(): Response
    {
        return $this->redirectToRoute('connexion');
    }

    #[Route('/deconnexion', name: 'deconnexion')]
    public function deconnexion(): never
    {
        throw new \LogicException('Cette méthode est interceptée par le pare-feu (logout dans security.yaml).');
    }

    private function pageDeConnexion(Request $request, AuthenticationUtils $authentification): Response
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
            'dernierEmail' => $authentification->getLastUsername(),
            'erreur' => $message,
        ]);
    }
}
```

**Explications**

- `connexion()` : si on est déjà connecté, on va au tableau de bord ; sinon on affiche la page.
- `anciennesAdresses()` : une méthode, trois adresses (trois lignes `#[Route]`). Elle ne fait qu'une chose : rediriger vers `/connexion`.
- `pageDeConnexion()` : choisit le message d'erreur en français (mauvais mot de passe, trop d'essais, compte désactivé, session expirée). Avant, elle recevait aussi un paramètre `espace` (collaborateurs ou responsables) : il a disparu.

`templates/securite/connexion.html.twig`

```twig
{% extends 'base_simple.html.twig' %}

{% block title %}Connexion{% endblock %}

{% block body %}
    <h1>Connexion</h1>
    <p class="muted">Accès réservé aux collaborateurs. Votre compte est créé par l'administrateur.</p>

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
        <button class="btn btn-primary btn-large" type="submit">Se connecter</button>
    </form>

    <p class="bas-de-carte">Pas encore de compte ? Demandez-le à l'administrateur de Fin'Elle.</p>
{% endblock %}
```

**Explications** : un seul formulaire, plus de lien « Créer un compte ». Le bas de la carte dit simplement de demander un compte à l'administrateur.

### Qui a le droit d'ouvrir quelle page

`config/packages/security.yaml` (extrait)

```yaml
    access_control:
        - { path: ^/(connexion|deconnexion), roles: PUBLIC_ACCESS }
        - { path: ^/(utilisateurs|departements|journal), roles: ROLE_ADMIN }
        - { path: ^/, roles: ROLE_USER }
```

**Explications** : seules `/connexion` et `/deconnexion` sont ouvertes à tous (`PUBLIC_ACCESS`). Toute autre page demande d'être connecté (`ROLE_USER`) ; sinon Symfony renvoie vers `/connexion`.

### Le contrôle du compte à la connexion

`src/Security/VerificationCompte.php`

```php
<?php

namespace App\Security;

use App\Entity\Utilisateur;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class VerificationCompte implements UserCheckerInterface
{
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
    }
}
```

**Explications** : avant, `checkPostAuth()` refusait l'espace responsables aux simples collaborateurs. Cet espace n'existe plus, donc la méthode est vide (Symfony l'exige quand même). `checkPreAuth()` refuse toujours un compte désactivé.

---

## Partie 2 : première connexion = mot de passe, puis signature

Ce mécanisme existait déjà ; il est maintenant le **seul** chemin pour un nouveau compte.

`src/EventSubscriber/PremiereConnexionSubscriber.php`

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
    private const ROUTES_TOUJOURS_AUTORISEES = ['connexion', 'deconnexion'];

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

**Explications**

- Ce « subscriber » s'exécute **avant chaque page** (`KernelEvents::REQUEST`).
- Si le mot de passe est encore celui par défaut (`isMotDePasseProvisoire()`), toute page renvoie vers `/mon-mot-de-passe`.
- Ensuite, tant qu'il n'y a pas de signature, toute page renvoie vers `/ma-signature`.
- `ROUTES_TOUJOURS_AUTORISEES` : on laisse passer la connexion et la déconnexion. Avant, la liste contenait aussi les pages d'inscription supprimées.

`src/Controller/MotDePasseController.php` (méthode `changer`)

```php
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
```

**Explications** : après le nouveau mot de passe, la personne est envoyée directement sur `/ma-signature` avec le message « Dernière étape : enregistrez votre signature ». Avant, elle passait par une redirection intermédiaire.

La création du compte par l'administrateur (`UtilisateurController::nouveau()`, page **Administration › Utilisateurs › Nouveau compte**) ne change pas : mot de passe par défaut proposé et modifiable, que la personne remplacera.

---

## Partie 3 : tout le monde peut valider

### La liste des validateurs possibles

`src/Repository/UtilisateurRepository.php` (méthode `findValidateursPossibles`)

```php
    public function findValidateursPossibles(Utilisateur $demandeur): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.actif = true')
            ->andWhere('u != :demandeur')
            ->setParameter('demandeur', $demandeur)
            ->orderBy('u.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }
```

**Explications** : tous les comptes **actifs**, sauf le demandeur lui-même (`u != :demandeur`), triés par nom. Le rôle ne compte pas : un comptable, un agent ou une directrice peuvent valider. Elle remplace les deux anciennes méthodes `findRemplacantsPossibles` et `findSansDroitDeRemplacement`.

### Le choix dans le formulaire

`templates/demande/_choix_validateur.html.twig`

```twig
<label for="validateur" class="petit muted">Validateur de la FED *</label>
<input type="search" class="input" id="rechercheValidateur" placeholder="Rechercher : nom, fonction, département…" autocomplete="off" aria-label="Rechercher un validateur">
<span class="aide" id="resultatRecherche" aria-live="polite"></span>
<select class="input" id="validateur" name="validateur" required>
    <option value="" data-nom="à choisir" {{ d.validateur is null ? 'selected' }}>— Choisissez la personne qui validera la FED —</option>
    <optgroup label="Tous les utilisateurs">
        {% for v in validateurs %}
            <option value="{{ v.id }}" data-nom="{{ v.nomComplet }}" {{ d.validateur == v ? 'selected' }}>{{ v.nomComplet }} – {{ v.fonction }} ({{ v.departement }}){{ v == app.user.n1 ? ' – mon N+1' }}</option>
        {% endfor %}
    </optgroup>
</select>
<span class="aide">N'importe quel utilisateur peut valider{{ app.user.n1 ? ' : votre N+1 est proposé par défaut, choisissez une autre personne s\'il est absent ou a quitté son poste' }}. Vous ne pouvez pas valider votre propre FED.</span>
```

**Explications**

- Ce petit morceau de page est **inclus à deux endroits** : le formulaire de la FED et le cadre « Changer de validateur ». C'est pour ça qu'il est dans un fichier à part (`{% include %}`).
- La barre de recherche filtre la liste (voir `validateur.js` plus bas).
- `d.validateur == v ? 'selected'` : la personne déjà choisie est présélectionnée. Pour une nouvelle FED, c'est le N+1 (si le département a un chef), marqué « – mon N+1 ».
- S'il n'y a pas de N+1, la première ligne « — Choisissez… — » reste sélectionnée et le choix est obligatoire.

Côté serveur, dans `DemandeController` :

`src/Controller/DemandeController.php` (extrait)

```php
            $choisi = $this->choisirValidateur($validateurs, $champ('validateur'));
            if ($choisi === null) {
                $erreurs['validateur'] = 'Choisissez dans la liste la personne qui validera votre FED.';
            } else {
                $demande->n1 = $choisi;
            }

            if (!$erreurs) {
```

`src/Controller/DemandeController.php` (méthode `choisirValidateur`)

```php
    private function choisirValidateur(array $validateurs, string $id): ?Utilisateur
    {
        foreach ($validateurs as $validateur) {
            if ((string) $validateur->getId() === $id) {
                return $validateur;
            }
        }

        return null;
    }
```

**Explications** : on ne fait **jamais confiance** au numéro envoyé par le navigateur. On vérifie qu'il est bien dans la liste autorisée (actifs, sauf soi-même). Sinon, message d'erreur et la FED n'est pas envoyée.

### La règle « qui doit agir ? »

`src/Service/Circuit.php` (méthode `estActeurAttendu`)

```php
    public function estActeurAttendu(Demande $d, Utilisateur $u): bool
    {
        if ($u === $d->demandeur || !$u->isActif()) {
            return false;
        }

        return match ($d->statut) {
            'attente_n1' => $u === $d->n1,
            'attente_raf', 'md_raf' => $u->getRole() === 'ROLE_RAF',
            'attente_cfo', 'md_dc' => $u->getRole() === 'ROLE_CFO',
            'md_dg' => $u->getRole() === 'ROLE_DG',
            'md_compta', 'bc_compta' => $u->getRole() === 'ROLE_COMPTA',
            'md_achat', 'bc_achat' => $u->isFacilities(),
            default => false,
        };
    }
```

**Explications** : à l'étape `attente_n1`, la règle est maintenant toute simple : **la personne choisie** (`$d->n1`) valide, et personne d'autre. Avant, il fallait vérifier si c'était le vrai N+1, un remplaçant, ou un demandeur sans N+1. Le nom de la colonne `n1` est resté pour ne pas tout renommer, mais il veut dire « validateur de la FED ». Le demandeur ne peut jamais valider sa propre FED (première ligne).

### Changer de validateur après l'envoi

`src/Service/Circuit.php` (méthode `changerValidateur`)

```php
    public function changerValidateur(Demande $d, Utilisateur $demandeur, Utilisateur $nouveau): void
    {
        if ($d->statut !== 'attente_n1' || $demandeur !== $d->demandeur) {
            throw new \LogicException('Seul le demandeur peut changer de validateur, tant que la FED n\'est pas validée.');
        }
        if ($nouveau === $demandeur || !$nouveau->isActif()) {
            throw new \InvalidArgumentException('Choisissez une autre personne : vous ne pouvez pas valider votre propre FED.');
        }
        if ($nouveau === $d->n1) {
            return;
        }

        $ancien = $d->n1;
        $d->n1 = $nouveau;
        $this->noter($d, $demandeur, sprintf('Validateur changé : %s à la place de %s', $nouveau->getNomComplet(), $ancien->getNomComplet()));
        $this->notificateur->notifier($nouveau, $d, sprintf('%s vous a transmis la FED %s à valider.', $demandeur->getNomComplet(), $d->reference));
        $this->notificateur->notifier($ancien, $d, sprintf('La FED %s de %s a été confiée à %s : vous n\'avez plus à la valider.', $d->reference, $demandeur->getNomComplet(), $nouveau->getNomComplet()));
        $this->em->flush();
    }
```

**Explications**

- Seul **le demandeur** peut le faire, et seulement tant que la FED est `attente_n1` (pas encore validée). Sinon : `LogicException`, affichée en message rouge.
- On refuse de se choisir soi-même ou un compte désactivé.
- On note le changement dans l'historique de la FED, et on prévient les deux personnes : le nouveau validateur (« vous a transmis la FED ») et l'ancien (« vous n'avez plus à la valider »).

`src/Controller/DemandeController.php` (méthode `changerValidateur`)

```php
    private function changerValidateur(Demande $d, Utilisateur $demandeur, string $id): string
    {
        $nouveau = $this->choisirValidateur($this->utilisateurs->findValidateursPossibles($demandeur), $id);
        if ($nouveau === null) {
            throw new \InvalidArgumentException('Choisissez dans la liste la personne qui validera votre FED.');
        }
        $this->circuit->changerValidateur($d, $demandeur, $nouveau);

        return sprintf('Validateur changé : la FED est maintenant chez %s.', $nouveau->getNomComplet());
    }
```

**Explications** : le contrôleur vérifie le choix avec `choisirValidateur()`, appelle le service, et renvoie le message vert. L'action est branchée dans `action()` sous le nom `changer-validateur`.

Dans la page de la FED (`templates/demande/_fed.html.twig`) :

`templates/demande/_fed.html.twig` (extrait)

```twig
                {% if validateurs %}
                    <form method="post" action="{{ path('demande_action', {id: d.id, action: 'changer-validateur'}) }}" class="changer-validateur">
                        <input type="hidden" name="_token" value="{{ jeton }}">
                        <details>
                            <summary>Changer de validateur</summary>
                            <div class="pile-validateur">
                                {% include 'demande/_choix_validateur.html.twig' %}
                                <button class="btn btn-ghost btn-petit">Confier la FED à cette personne</button>
                            </div>
                        </details>
                    </form>
                {% endif %}
```

**Explications** : `<details>` / `<summary>` est un élément HTML qui s'ouvre et se ferme au clic, sans JavaScript. Le cadre n'apparaît que si `validateurs` n'est pas vide, c'est-à-dire pour le demandeur, tant que la FED attend sa validation (le contrôleur ne remplit la liste que dans ce cas).

### Quand l'administrateur change un chef ou désactive un compte

`src/Service/Circuit.php` (méthode `reattribuerN1`)

```php
    public function reattribuerN1(array $demandeurs, ?Utilisateur $ancienN1, Utilisateur $administrateur): int
    {
        $nombre = 0;
        foreach ($this->demandes->findBy(['statut' => 'attente_n1', 'demandeur' => $demandeurs]) as $d) {
            $nouveau = $d->demandeur->getN1();
            if ($ancienN1 === null || $d->n1 !== $ancienN1 || $nouveau === null || $nouveau === $d->n1 || $nouveau === $d->demandeur) {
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

**Explications** : quand l'admin change le chef d'un département (ou change quelqu'un de département), les FED en attente **qui étaient chez l'ancien N+1** passent au nouveau. Si le demandeur avait choisi quelqu'un d'autre, on n'y touche pas : c'est son choix. Le paramètre `$ancienN1` est nouveau ; il est donné par `Responsables::designer()` (l'ancien chef) et par `UtilisateurController::modifier()` (le N+1 avant la modification).

`src/Service/Circuit.php` (méthode `prevenirDepartDuValidateur`)

```php
    public function prevenirDepartDuValidateur(Utilisateur $parti, Utilisateur $administrateur): int
    {
        $demandes = $this->demandes->findBy(['statut' => 'attente_n1', 'n1' => $parti]);
        foreach ($demandes as $d) {
            $this->noter($d, $administrateur, sprintf('Compte de %s désactivé : le demandeur doit choisir un autre validateur', $parti->getNomComplet()));
            $this->notificateur->notifier($d->demandeur, $d, sprintf('%s ne peut plus valider votre FED %s : ouvrez-la et choisissez un autre validateur.', $parti->getNomComplet(), $d->reference));
        }
        $this->em->flush();

        return count($demandes);
    }
```

**Explications** : appelée quand l'admin **désactive** un compte (licenciement, fin de contrat). Chaque FED qui attendait cette personne reçoit une ligne d'historique, et son demandeur une notification (et un e-mail) : « ouvrez-la et choisissez un autre validateur ». La page de la FED l'affiche aussi en gras.

### La recherche dans la liste

`public/js/validateur.js`

```js
document.addEventListener('DOMContentLoaded', () => {
    const validateur = document.getElementById('validateur');
    const recherche = document.getElementById('rechercheValidateur');
    const resultat = document.getElementById('resultatRecherche');
    if (!validateur || !recherche) {
        return;
    }

    const groupe = validateur.querySelector('optgroup');
    const options = [...groupe.children];
    const sansAccents = (texte) => texte.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    recherche.addEventListener('input', () => {
        const mots = sansAccents(recherche.value.trim()).split(/\s+/).filter(Boolean);
        options.forEach((option) => option.remove());
        const correspond = (option) => mots.every((mot) => sansAccents(option.textContent).includes(mot));
        options.filter((option) => option.selected || correspond(option)).forEach((option) => groupe.append(option));
        resultat.textContent = mots.length ? options.filter(correspond).length + ' personne(s) trouvée(s) : ouvrez la liste ci-dessous pour choisir.' : '';
    });

    validateur.addEventListener('change', () => {
        const nom = validateur.selectedOptions[0].dataset.nom;
        document.querySelectorAll('[data-nom-validateur]').forEach((zone) => {
            zone.textContent = nom;
        });
    });
});
```

**Explications**

- `sansAccents()` : enlève les accents et met en minuscules, pour que « kone » trouve « Koné ».
- À chaque frappe, on retire toutes les lignes de la liste, puis on remet seulement celles qui contiennent **tous** les mots tapés (et toujours celle déjà sélectionnée, pour ne pas perdre le choix).
- Le compteur dit combien de personnes correspondent.
- Au changement de choix, le nom s'affiche dans les zones `data-nom-validateur` (case « Signature Manager », phrase du haut).
- Avant, ce code était dans `fed.js` ; il est dans son propre fichier pour servir aussi sur la page de détail.

### La base de données

`migrations/Version20261227233630.php`

```php
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227233630 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Plus de notion de « remplaçant » : le validateur est simplement la personne choisie par le demandeur';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande DROP FOREIGN KEY FK_2694D7A51C7DB4DB');
        $this->addSql('DROP INDEX IDX_2694D7A51C7DB4DB ON demande');
        $this->addSql('ALTER TABLE demande DROP n1_absent_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande ADD n1_absent_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE demande ADD CONSTRAINT FK_2694D7A51C7DB4DB FOREIGN KEY (n1_absent_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_2694D7A51C7DB4DB ON demande (n1_absent_id)');
    }
}
```

**Explications** : la colonne `n1_absent_id` (le N+1 absent remplacé) ne sert plus : la migration la supprime. Sur ton Mac, lance `php bin/console doctrine:migrations:migrate` (ou `composer base` pour tout recréer). L'historique des anciennes FED garde quand même la trace des remplacements passés, car il est écrit en texte.

---

## Tests automatiques

Dans `tests/Circuit/CircuitTest.php` et `tests/Pages/PagesTest.php` :

| Test | Ce qu'il vérifie |
|---|---|
| `testNImporteQuelUtilisateurPeutEtreChoisiCommeValidateur` | Un comptable choisi comme validateur peut valider ; le N+1 non choisi ne peut pas |
| `testLeDemandeurPeutChangerDeValidateurAvantLaValidation` | Le changement fonctionne, et on ne peut pas se choisir soi-même |
| `testPersonneDAutreQueLeDemandeurNeChangeLeValidateur` | Personne d'autre ne peut changer le validateur |
| `testLaConnexionEstLaSeulePorteDEntree` | Pas de lien d'inscription ; les anciennes adresses renvoient vers `/connexion` |
| `testPremiereConnexionMotDePassePuisSignatureAvantLaPlateforme` | Nouveau compte : d'abord le mot de passe, puis la signature, sinon pas d'accès |

Lance `composer tests` : 33 tests.
