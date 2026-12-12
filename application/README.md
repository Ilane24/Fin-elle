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
| `docs/11-tous-les-formulaires.md` | **Le code de tous les formulaires du site**, où ils sont et comment les modifier |
| `docs/06-mise-en-production.md` | Installer l'application sur le serveur de l'entreprise (mode production, secrets, Apache, sauvegardes) |

## Démarrage rapide

```bash
composer install   # télécharge Symfony et les bibliothèques
composer base      # recrée la base de zéro, les tables et les données de démonstration
composer start     # démarre le site sur http://localhost:8000 (Ctrl + C pour l'arrêter)
composer tests     # (facultatif) lance les 29 tests automatiques sur une base de test séparée
```

Deux pages de connexion :

- **Espace collaborateurs** : <http://localhost:8000/connexion> (et « Créer un compte » pour les utilisateurs standards) ;
- **Espace responsables et administration** : <http://localhost:8000/espace-responsables> (chefs de département, RAL/HF, CFO, DG, Comptabilité, administrateurs).

Deux liens de création de compte (affichés dans Administration › Utilisateurs, avec un bouton « Copier ») :

- **Collaborateurs** : <http://localhost:8000/inscription> ;
- **Responsables et administrateurs** : `http://localhost:8000/inscription-responsables/<APP_CLE_RESPONSABLES>` (clé dans `.env`). Le compte attend la validation d'un administrateur ; s'il n'existe encore aucun administrateur, le premier compte créé devient administrateur.

**Compte administrateur par défaut** : voir `COMPTE-ADMIN-PAR-DEFAUT.txt` (`admin@cofina-demo.com` / `Admin2026`, à changer à la première connexion).

Comptes de démonstration : `prenom.nom@cofina-demo.com`, mot de passe `demo2026` (par exemple `fatou.diallo@cofina-demo.com`). L'administratrice est `mireille.gbagbo@cofina-demo.com`. Les comptes de démonstration ont déjà une signature ; un compte créé avec « Créer un compte » enregistre la sienne à la première connexion.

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
