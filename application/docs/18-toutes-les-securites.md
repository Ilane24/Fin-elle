# 18. Toutes les sécurités de l'application

Ce document liste **toutes** les protections de Fin'Elle, rangées par thème. Pour chacune : ce qu'elle empêche, où est le code, et comment elle marche, en termes simples.

## Le tableau récapitulatif

| # | Sécurité | Ce qu'elle empêche | Où |
|---|---|---|---|
| 1 | **Requêtes SQL à paramètres** | Les injections SQL | Tous les `Repository` |
| 2 | Liste blanche des colonnes | Une colonne inventée dans une requête | `DemandeRepository::compterCommencantPar` |
| 3 | Caractères `%` et `_` neutralisés | Une recherche « joker » qui renvoie tout | `DemandeRepository::requeteVisibles` |
| 4 | Mot de passe chiffré (bcrypt/argon2) | Lire les mots de passe si la base est volée | `security.yaml` (`password_hashers: auto`) |
| 5 | Mot de passe solide (8 caractères dont 1 chiffre) | Les mots de passe trop faciles | `MotDePasseController`, `UtilisateurController` |
| 6 | Mot de passe par défaut à changer, puis signature | Qu'un compte créé par l'admin reste avec son mot de passe connu | `PremiereConnexionSubscriber` |
| 7 | Blocage après 5 essais (15 min) | Deviner un mot de passe en essayant des milliers de fois | `security.yaml` (`login_throttling`) |
| 8 | Déconnexion après 30 min d'inactivité | Un poste laissé ouvert utilisé par quelqu'un d'autre | `InactiviteSubscriber` |
| 9 | Comptes désactivés refusés | Qu'un ancien employé se connecte | `VerificationCompte` |
| 10 | Une seule porte d'entrée, comptes créés par l'admin | Qu'un inconnu se crée un compte | `security.yaml`, `SecurityController` |
| 11 | Pages réservées par rôle | Qu'un collaborateur ouvre l'administration | `security.yaml` (`access_control`) |
| 12 | Contrôle « qui voit / qui agit » sur chaque FED | Voir ou valider la FED d'un autre en changeant l'adresse | `Circuit::peutVoir`, `estActeurAttendu` |
| 13 | On ne valide jamais sa propre FED | L'auto-validation | `Circuit::estActeurAttendu`, `changerValidateur` |
| 14 | Jeton CSRF sur chaque formulaire | Qu'un site piégé envoie un formulaire à votre place | Tous les contrôleurs (`isCsrfTokenValid`) |
| 15 | Échappement automatique de Twig | Les injections de code dans les pages (XSS) | Twig (aucun filtre `raw`) |
| 16 | En-têtes de sécurité | Le site affiché dans un cadre piégé, fichiers mal interprétés | `EntetesDeSecuriteSubscriber` |
| 17 | Fichiers joints contrôlés | Envoyer un virus ou un script déguisé | `Fichiers` |
| 18 | Fichiers rangés hors du site public | Ouvrir un fichier sans autorisation | `Fichiers` (`var/fichiers`) |
| 19 | Signatures chiffrées (XChaCha20-Poly1305) | Voler ou recopier la signature d'un autre | `ChiffrementSignature` |
| 20 | Empreinte SHA-256 de chaque visa | Modifier une FED après signature sans que ça se voie | `Circuit::empreinte` |
| 21 | PDF final réservé à Facilities | Que n'importe qui imprime un bon d'achat validé | `Circuit::peutTirerPdf` |
| 22 | Journal d'audit (qui, quoi, quand, adresse IP) | Les actions sans trace | `Journal` |
| 23 | L'admin ne peut pas retirer ses propres droits | Se retrouver sans aucun administrateur | `UtilisateurController::modifier` |
| 24 | Pages d'erreur sans détails techniques | Donner des informations à un attaquant | `templates/bundles/TwigBundle/Exception/` |
| 25 | Bibliothèques à jour | Les failles connues | `composer audit` : 0 alerte |
| 26 | Secrets hors du code | Que les clés partent avec le code | `.env.local` (jamais envoyé sur GitHub) |

---

## 1. Les injections SQL

### C'est quoi ?

Une injection SQL, c'est quand quelqu'un tape **du code SQL** dans un champ (recherche, e-mail…) pour que la base de données l'exécute. Exemple : dans la recherche, taper `' OR '1'='1`. Si le programme colle ce texte directement dans la requête, la condition devient « toujours vraie » et la personne voit toutes les demandes, ou pire : `'; DROP TABLE demande; --` efface la table.

### Comment Fin'Elle l'empêche : les paramètres

Dans tout le code, **aucune** valeur tapée par l'utilisateur n'est collée dans une requête. On écrit un **paramètre** (`:q`, `:statut`…) et on donne la valeur à part avec `setParameter()`. La base reçoit la requête et la valeur séparément : la valeur est toujours traitée comme du **texte**, jamais comme du code.

`src/Repository/DemandeRepository.php` (extrait)

```php
        if (($filtres['q'] ?? '') !== '') {
            $requete->andWhere('d.reference LIKE :q OR d.objet LIKE :q OR dem.nom LIKE :q OR dem.prenom LIKE :q')
                ->setParameter('q', '%'.addcslashes(mb_substr($filtres['q'], 0, 100), '%_\\').'%');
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
        $debut = preg_match('/^\\d{4}-(0[1-9]|1[0-2])$/', $filtres['mois'] ?? '') ? new \DateTimeImmutable($filtres['mois'].'-01 00:00:00') : null;
        if ($debut !== null) {
            $requete->andWhere('d.creeLe >= :debut AND d.creeLe < :fin')
                ->setParameter('debut', $debut)
                ->setParameter('fin', $debut->modify('+1 month'));
        }

        return $requete;

```

**Explications, ligne par ligne**

- `LIKE :q` : on réserve une place nommée `q`. Ce qu'a tapé l'utilisateur n'est **pas** dans le texte de la requête.
- `setParameter('q', …)` : la valeur part à part. Doctrine (la bibliothèque qui parle à MySQL) utilise des « requêtes préparées » : même `' OR '1'='1` est cherché comme une simple phrase.
- `addcslashes(…, '%_\\')` : en SQL, `%` veut dire « n'importe quoi » et `_` « n'importe quelle lettre ». On les neutralise avec un `\` devant, pour que `%` cherche vraiment le caractère `%`. Sinon, taper `%` dans la recherche renverrait tout.
- `mb_substr(…, 0, 100)` : on coupe la recherche à 100 caractères.
- `(int) $filtres['departement']` : le département est forcé en nombre. `abc` devient `0`.
- Le mois doit avoir la forme `AAAA-MM` avec un mois de 01 à 12 (`preg_match`). Sinon il est ignoré : `2026-13` ou une attaque ne provoquent pas d'erreur.

### La seule partie variable : une liste blanche

Il y a un endroit où un **nom de colonne** change (pour numéroter les FED et les bons de commande). Un nom de colonne ne peut pas être un paramètre, donc on vérifie qu'il est dans une liste autorisée :

`src/Repository/DemandeRepository.php` (méthode `compterCommencantPar`)

```php
    private function compterCommencantPar(string $champ, string $debut): int
    {
        if (!in_array($champ, self::CHAMPS_NUMEROTES, true)) {
            throw new \InvalidArgumentException('Champ non autorisé.');
        }

        return (int) $this->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->where("d.$champ LIKE :debut")
            ->setParameter('debut', $debut.'%')
            ->getQuery()
            ->getSingleScalarResult();
    }
```

**Explications** : `CHAMPS_NUMEROTES = ['reference', 'bcNumero']`. Ce nom vient toujours du code, jamais de l'utilisateur ; la liste blanche est une **ceinture de sécurité** : si un jour quelqu'un modifie le code et y fait passer une saisie, la requête est refusée.

### Et la connexion ?

L'e-mail tapé à la connexion est cherché par Symfony avec un paramètre lui aussi (`providers` dans `security.yaml`). Taper `admin@cofina-demo.com' OR '1'='1' --` donne simplement « E-mail ou mot de passe incorrect ».

### Les tests qui le prouvent

`tests/Pages/PagesTest.php` (méthode `testLesInjectionsSqlSontNeutralisees`)

```php
    public function testLesInjectionsSqlSontNeutralisees(): void
    {
        $client = static::createClient();
        $this->connecter($client, 'awa.ndiaye');
        $attaques = ["' OR '1'='1", "%' OR 1=1 -- ", "'; DROP TABLE demande; --", '" OR ""="', "' UNION SELECT email, mot_de_passe FROM utilisateur -- "];

        foreach ($attaques as $attaque) {
            $client->request('GET', '/demandes', ['q' => $attaque]);
            self::assertResponseIsSuccessful();
            self::assertSelectorCount(0, '#tableDemandes tbody a.ref', 'La recherche « '.$attaque.' » ne doit rien renvoyer.');

            $client->request('GET', '/historique', ['q' => $attaque, 'statut' => $attaque, 'type' => $attaque, 'departement' => $attaque, 'mois' => $attaque]);
            self::assertResponseIsSuccessful();
        }

        $client->request('GET', '/demandes', ['q' => '%']);
        self::assertSelectorCount(0, '#tableDemandes tbody a.ref', 'Le caractère % est cherché tel quel, ce n\'est pas un joker.');
        $client->request('GET', '/historique', ['mois' => '2026-13']);
        self::assertResponseIsSuccessful('Un mois impossible est ignoré au lieu de provoquer une erreur.');

        self::assertGreaterThan(0, self::getContainer()->get('doctrine')->getConnection()->fetchOne('SELECT COUNT(*) FROM demande'), 'La table demande existe toujours.');
    }
```

**Explications** : on envoie 5 attaques classiques dans la recherche et dans **tous** les filtres de l'historique. On vérifie que la page marche, qu'aucune FED n'est renvoyée, et à la fin que la table `demande` existe toujours. Un deuxième test (`testUneInjectionSqlALaConnexionEchoue`) fait la même chose sur la page de connexion.

---

## 2. Mots de passe et connexion

- **Chiffrement** : `password_hashers: 'auto'` dans `config/packages/security.yaml`. Symfony choisit le meilleur algorithme disponible (bcrypt ou argon2). La base ne contient **jamais** le mot de passe, seulement une empreinte impossible à inverser.
- **Règle** : `preg_match('/^(?=.*\d).{8,}$/', …)` : 8 caractères minimum, dont au moins un chiffre. Le nouveau mot de passe doit être différent de l'ancien.
- **Blocage** :

`config/packages/security.yaml` (extrait)

```yaml
            login_throttling:
                max_attempts: 5
                interval: '15 minutes'
```

  Au 6e essai raté en 15 minutes, la connexion est bloquée (message « Trop de tentatives »).

- **Première connexion** : `PremiereConnexionSubscriber` renvoie vers `/mon-mot-de-passe` tant que le mot de passe par défaut n'est pas changé, puis vers `/ma-signature` (voir document 17).
- **Inactivité** : `InactiviteSubscriber` note l'heure de chaque page. Après `APP_INACTIVITE_MINUTES` (30) sans activité, il déconnecte (`$this->security->logout(false)`) et renvoie vers `/connexion?expiree=1`.
- **Compte désactivé** :

`src/Security/VerificationCompte.php` (méthode `checkPreAuth`)

```php
    public function checkPreAuth(UserInterface $utilisateur): void
    {
        if ($utilisateur instanceof Utilisateur && $utilisateur->isEnAttenteValidation()) {
            throw new CustomUserMessageAccountStatusException("Votre compte est en attente de validation par l'administrateur.");
        }
        if ($utilisateur instanceof Utilisateur && !$utilisateur->isActif()) {
            throw new CustomUserMessageAccountStatusException("Ce compte est désactivé. Contactez l'administrateur.");
        }
    }
```


---

## 3. Qui a le droit de faire quoi

`config/packages/security.yaml` (extrait)

```yaml
    access_control:
        - { path: ^/(connexion|deconnexion), roles: PUBLIC_ACCESS }
        - { path: ^/(utilisateurs|departements|journal), roles: ROLE_ADMIN }
        - { path: ^/, roles: ROLE_USER }
```

**Explications** : Symfony lit ces lignes de haut en bas. Sans être connecté, on ne peut ouvrir que la connexion. L'administration (`/utilisateurs`, `/departements`, `/journal`) exige `ROLE_ADMIN` ; sinon : page « Accès refusé » (403).

Mais une page autorisée ne suffit pas : il faut aussi vérifier **chaque FED**. Sinon, quelqu'un pourrait taper `/demandes/12` dans l'adresse et voir la FED d'un autre.

`src/Service/Circuit.php` (méthode `peutVoir`)

```php
    public function peutVoir(Demande $d, Utilisateur $u): bool
    {
        if (in_array($u->getRole(), self::ROLES_QUI_VOIENT_TOUT, true) || $u === $d->demandeur || $u === $d->n1) {
            return true;
        }
        if ($u->isFacilities() && $d->estFinale()) {
            return true;
        }

        return $this->visas->count(['demande' => $d, 'signataire' => $u]) > 0;
    }
```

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

**Explications** : `peutVoir` est appelé avant d'afficher une FED, sa pièce jointe ou son PDF. `estActeurAttendu` est appelé avant **chaque action** (valider, rejeter, signer…) : même si quelqu'un fabrique un formulaire à la main, le service refuse (`verifierActeur` lance une erreur). La première ligne interdit au demandeur de valider sa propre FED.

---

## 4. Les formulaires (CSRF)

Chaque formulaire contient un champ caché avec un **jeton** unique, par exemple :

```twig
<input type="hidden" name="_token" value="{{ csrf_token('mot_de_passe') }}">
```

et le contrôleur le vérifie :

```php
if (!$this->isCsrfTokenValid('mot_de_passe', (string) $request->request->get('_token'))) {
```

**Pourquoi** : sans ce jeton, un site piégé ouvert dans un autre onglet pourrait envoyer en cachette le formulaire « Valider la FED » avec votre session. Il ne connaît pas le jeton, donc la demande est refusée. La page de connexion a aussi son jeton (`enable_csrf: true`).

---

## 5. Les pages (XSS) et les en-têtes

- **Twig échappe tout automatiquement** : si quelqu'un écrit `<script>…</script>` dans l'objet d'une FED, la page affiche ce texte tel quel, sans l'exécuter. Le filtre `|raw` (qui désactive cette protection) n'est utilisé **nulle part**.
- **En-têtes de sécurité**, ajoutés à chaque page :

`src/EventSubscriber/EntetesDeSecuriteSubscriber.php`

```php
<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class EntetesDeSecuriteSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'ajouter'];
    }

    public function ajouter(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $entetes = $event->getResponse()->headers;
        $entetes->set('X-Frame-Options', 'DENY');
        $entetes->set('X-Content-Type-Options', 'nosniff');
        $entetes->set('Referrer-Policy', 'same-origin');
        $entetes->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }
}
```

**Explications**

- `X-Frame-Options: DENY` : interdit d'afficher Fin'Elle dans un cadre (`<iframe>`) d'un autre site. Ça bloque le « clickjacking » : un faux site qui place un bouton invisible par-dessus « Valider ».
- `X-Content-Type-Options: nosniff` : le navigateur respecte le type annoncé d'un fichier. Une image ne peut pas être exécutée comme un script.
- `Referrer-Policy: same-origin` : les adresses des pages Fin'Elle (avec les numéros de FED) ne sont pas transmises aux autres sites.
- `Permissions-Policy` : la caméra, le micro et la localisation sont coupés.

---

## 6. Les fichiers joints

`src/Service/Fichiers.php` (méthode `verifier`)

```php
    public function verifier(?UploadedFile $fichier, bool $obligatoire): ?string
    {
        if ($fichier === null) {
            return $obligatoire ? 'Joignez le fichier (PDF, JPG ou PNG).' : null;
        }
        if (!$fichier->isValid() || $fichier->getSize() > self::TAILLE_MAX) {
            return 'Le fichier est trop volumineux (5 Mo maximum).';
        }
        if (!isset(self::TYPES_ACCEPTES[$fichier->getMimeType()])) {
            return 'Seuls les fichiers PDF, JPG et PNG sont acceptés.';
        }

        return null;
    }
```

`src/Service/Fichiers.php` (méthode `enregistrer`)

```php
    public function enregistrer(UploadedFile $fichier, string $prefixe): string
    {
        $nom = sprintf('%s_%s.%s', $prefixe, bin2hex(random_bytes(6)), self::TYPES_ACCEPTES[$fichier->getMimeType()]);
        $fichier->move($this->dossier, $nom);

        return $nom;
    }
```

`src/Service/Fichiers.php` (méthode `chemin`)

```php
    public function chemin(string $nom): ?string
    {
        $chemin = $this->dossier.'/'.basename($nom);

        return is_file($chemin) ? $chemin : null;
    }
```

**Explications**

- Taille limitée à 5 Mo.
- Le **vrai type** du fichier est lu dans son contenu (`getMimeType()`), pas dans son nom : un `virus.exe` renommé `facture.pdf` est refusé. Seuls PDF, JPG et PNG passent.
- Le fichier est renommé par le serveur (référence + hasard) : le nom choisi par l'utilisateur n'est jamais utilisé.
- Il est rangé dans `var/fichiers`, **en dehors** du dossier `public/` : on ne peut pas l'ouvrir par une adresse directe. Il passe par `/demandes/{id}/piece`, qui vérifie `peutVoir`.
- `basename()` empêche de remonter dans les dossiers (une attaque du type `../../.env.local`).

---

## 7. Les signatures et l'intégrité des FED

- **Signatures chiffrées** : l'image et les traits de chaque signature sont chiffrés avec `sodium_crypto_aead_xchacha20poly1305_ietf_encrypt` et la clé `APP_SIGNATURE_KEY`. Le chiffrement est **lié au compte** (`'utilisateur-'.id`) : une signature recopiée dans le compte d'un autre ne se déchiffre pas.
- **Empreinte de chaque visa** : à chaque signature, on calcule une empreinte SHA-256 des données signées (montant, pro-formas, réserve…).

`src/Service/Circuit.php` (méthode `empreinte`)

```php
    private function empreinte(Visa $visa): string
    {
        $d = $visa->demande;
        $contenu = match ($visa->niveau) {
            'demandeur' => [$d->objet, $d->precisions, $d->montantEstime, $d->proformas, $d->fichierProforma],
            'raf' => [$d->reserveRaf],
            'cfo' => [$d->proformaRetenue, $d->montantValide, $d->reserveCfo],
            'achat' => [$d->achatFournisseur, $d->achatMontant, $d->achatFacture],
            'compta' => [$d->comptaNumero, $d->budgetPrevisionnel, $d->realisationMensuelle, $d->imputation, $d->designation],
            default => [],
        };

        return hash('sha256', json_encode([
            $d->reference, $d->version, $visa->niveau, $visa->signataire->getId(), $visa->signeLe->format('Y-m-d H:i:s'), $contenu,
        ]));
    }
```

  Si quelqu'un modifie la base après coup, l'empreinte ne correspond plus : la FED affiche « Modifié après signature ! » en rouge au lieu de « Signé et verrouillé ».

- **PDF final** : `peutTirerPdf` réserve la FED complètement validée à Facilities (et jamais à son propre demandeur). Avant, chacun ne peut tirer qu'un « DOCUMENT DE TRAVAIL ».

---

## 8. La traçabilité et l'administration

`src/Service/Journal.php` (méthode `noter`)

```php
    public function noter(string $action, string $cible = '—', ?string $utilisateur = null): void
    {
        $connecte = $this->security->getUser();
        $qui = $utilisateur ?? ($connecte instanceof Utilisateur ? $connecte->getEmail() : 'système');
        $ip = $this->requetes->getCurrentRequest()?->getClientIp() ?? '—';

        $this->em->persist(new JournalAudit($qui, $action, mb_substr($cible, 0, 50), $ip));
        $this->em->flush();
    }
```

**Explications** : chaque action importante (connexion, échec de connexion, validation, téléchargement, refus d'accès, modification de compte…) est écrite dans le journal avec la personne, l'heure et l'adresse IP du poste. L'admin le consulte dans Administration › Journal d'audit. Chaque FED a aussi son propre historique.

- Un administrateur ne peut ni retirer ses propres droits, ni désactiver son compte (`UtilisateurController::modifier`).
- Désactiver un compte le bloque immédiatement, sans effacer ses anciennes signatures.

---

## 9. Le serveur

- **Pages d'erreur** : en production (`APP_ENV=prod`, `APP_DEBUG=0`), les erreurs affichent une page en français (« Page introuvable », « Accès refusé ») sans aucun détail technique.
- **Secrets** : `APP_SECRET`, `APP_SIGNATURE_KEY`, le mot de passe MySQL et celui de la messagerie vont dans `.env.local`, qui n'est **jamais** envoyé sur GitHub (`.gitignore`). Voir document 06.
- **Mises à jour** : `composer audit` vérifie les failles connues des bibliothèques. Résultat actuel : aucune.

---

## Lancer les tests de sécurité

```bash
composer tests
```

36 tests, dont ceux-ci pour la sécurité : injections SQL (recherche, filtres, connexion), en-têtes, blocage après 5 essais, expiration de session, accès refusé à l'administration et au répertoire, première connexion (mot de passe puis signature), personne ne valide sa propre FED, empreinte cassée détectée.
