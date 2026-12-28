# Fin'Elle · Application de gestion des achats (Symfony)

Application web du circuit des dépenses (FED, menue dépense, bon de commande), réalisée avec **Symfony 7.4**, **Twig**, du **CSS classique**, un peu de **JavaScript** et une base **MySQL**.

La maquette d'origine se trouve dans le dossier `../maquette` et n'est pas modifiée.

## Documentation

| Fichier | Contenu |
|---|---|
| `docs/01-installation-sur-mac-avec-mamp.md` | Installer et lancer le site sur un Mac avec MAMP, pas à pas |
| `docs/02-etapes-1-et-2-expliquees.md` | Étapes 1 et 2 : base du projet et base de données, code et explications |
| `docs/03-etape-3-expliquee.md` | Étape 3 : connexion, création de compte et signature, code et explications |
| `docs/04-changement-departement-explique.md` | Changement : le département remplace le service, le matricule disparaît |
| `docs/05-circuit-complet-explique.md` | Étape 4 : le circuit complet (FED, N+1, RAL/HF, CFO, menue dépense, bon de commande, achat 72 h, PDF, notifications, administration), code et explications |
| `docs/07-departements-et-n1-expliques.md` | Changement : liste des départements de Fin'Elle, le N+1 est le responsable du département |
| `docs/08-comptes-responsables-et-connexion-expliques.md` | Changement : espace responsables, comptes créés par l'admin avec mot de passe provisoire, RAL/HF |
| `docs/09-creation-de-compte-par-liens-expliquee.md` | Changement : un lien d'inscription collaborateurs, un lien secret responsables et administrateurs (validation par l'admin) |
| `docs/12-remplacant-du-n1-explique.md` | Changement : choisir un remplaçant pour valider la FED quand le N+1 est absent |
| `docs/13-pdf-fed-fidele-au-word.md` | Changement : le PDF reproduit les formulaires Word (FED 05SUP02V03, fiche de menues dépenses, bon de commande 05SUP03V03) |
| `docs/14-finalisation-expliquee.md` | Étape finale : sécurité (blocage des essais, déconnexion automatique), pages d'erreur, listes paginées, tests, historique mensuel et export, répertoire des fournisseurs, rappels des 72 h, e-mails |
| `docs/15-serveur-de-messagerie.md` | **Brancher l'envoi des e-mails** : quoi demander au service informatique, quoi écrire dans `.env.local` |
| `docs/guide-utilisateur/README.md` | **Guide utilisateur**, rôle par rôle (non technique) |
| `docs/16-processus-bon-de-commande.md` | Le processus du bon de commande (la Comptabilité délivre le BC sans le signer) |
| `docs/19-creation-de-compte-simplifiee.md` | **Changement** : formulaire de création de compte simplifié, plus de « N+1 du chef de département », numéro de compte menues dépenses communiqué |
| `docs/18-toutes-les-securites.md` | **Toutes les sécurités de l'application** (injections SQL, mots de passe, droits, CSRF, fichiers, signatures…) et leur code |
| `docs/17-une-seule-connexion-et-validateur-libre.md` | **Changement** : une seule page de connexion, comptes créés uniquement par l'admin, tout le monde peut valider une FED (le demandeur choisit son validateur) |
| `docs/11-tous-les-formulaires.md` | **Le code de tous les formulaires du site**, où ils sont et comment les modifier |
| `docs/06-mise-en-production.md` | Installer l'application sur le serveur de l'entreprise (mode production, secrets, Apache, sauvegardes) |

## Démarrage rapide

```bash
composer install   # télécharge Symfony et les bibliothèques
composer base      # recrée la base de zéro, les tables et les données de démonstration
composer start     # démarre le site sur http://localhost:8000 (Ctrl + C pour l'arrêter)
composer tests     # (facultatif) lance les 37 tests automatiques sur une base de test séparée
```

Une seule page de connexion pour tout le monde : <http://localhost:8000/connexion>.

Il n'y a pas de page d'inscription : **seul un administrateur crée les comptes** (Administration › Utilisateurs › Nouveau compte), avec un mot de passe par défaut. À sa première connexion, la personne choisit son mot de passe, puis enregistre sa signature, avant d'accéder à la plateforme.

**Compte administrateur par défaut** : voir `COMPTE-ADMIN-PAR-DEFAUT.txt` (`admin@cofinacorp.com` / `Admin2026`, à changer à la première connexion).

Comptes de démonstration : `prenom.nom@cofinacorp.com`, mot de passe `demo2026` (par exemple `fatou.diallo@cofinacorp.com`). L'administratrice est `mireille.gbagbo@cofinacorp.com`. Les comptes de démonstration ont déjà une signature ; un compte créé par l'administrateur enregistre la sienne à la première connexion.

| Compte | Département | Rôle dans le circuit |
|---|---|---|
| `serge.kouadio` | FACILITIES (responsable) | N+1 de Fatou, Awa, Ibrahim, Koffi, Carine |
| `fatou.diallo`, `awa.ndiaye`, `ibrahim.toure`, `koffi.nguessan` | FACILITIES | Demandeurs (Fatou, Koffi et Serge sont aussi membres de Facilities pour les achats) |
| `carine.toro` | FACILITIES | RAL/HF |
| `regis.kouame` | FINANCES ET COMPTABILITES (responsable) | CFO (et Direction Centrale sur la fiche de menues dépenses) |
| `paul.yao` | FINANCES ET COMPTABILITES | Comptabilité |
| `nadia.cisse` / `eric.konan` | CALL CENTER | Responsable / demandeur |
| `adama.sanogo` / `aicha.traore` | CREDIT | Responsable / demandeuse |
| `yves.brou` | IT (responsable) | Manager |
| `aminata.kone` | OPERATION (OPS) (responsable) | Manager |
| `mariam.bamba` | DIRECTION GÉNÉRALE | DG, et N+1 de tous les responsables |
| `mireille.gbagbo` | IT | Administratrice |

En production, voir `docs/06-mise-en-production.md` (commande `php bin/console app:creer-admin`).
