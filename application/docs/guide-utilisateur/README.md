# Guide utilisateur Fin'Elle

**Fin'Elle** est l'application du circuit des dépenses de Fin'Elle (filiale du Groupe Cofina). Elle remplace la FED papier : chaque demande d'achat est remplie, signée et validée en ligne, étape par étape, jusqu'à l'achat par Facilities.

Ce guide explique, **rôle par rôle**, ce que vous avez à faire. Lisez la partie 1 (pour tout le monde), puis la partie qui correspond à votre rôle.

| Partie | Pour qui |
|---|---|
| [1. Premiers pas](#1-premiers-pas-tout-le-monde) | Tout le monde |
| [2. Faire une demande (FED)](#2-faire-une-demande-fed-tout-le-monde) | Tout le monde |
| [3. Valider une FED](#3-valider-une-fed-tout-utilisateur-choisi-comme-validateur) | Toute personne choisie comme validateur |
| [4. RAL/HF](#4-ralhf-validation-1) | Responsable achats |
| [5. CFO](#5-cfo-validation-2-et-direction-centrale) | Directeur financier et comptable |
| [6. Direction Générale](#6-direction-generale) | DG |
| [7. Comptabilité](#7-comptabilite) | Comptables |
| [8. Facilities](#8-facilities-achats-sous-72-h) | Membres de Facilities |
| [9. Répertoire des fournisseurs](#9-repertoire-des-fournisseurs-facilities-et-communication) | Facilities et Communication |
| [10. Administrateur](#10-administrateur) | Administrateurs |
| [11. Questions fréquentes](#11-questions-frequentes) | Tout le monde |

---

## Le circuit en un coup d'œil

```
Vous remplissez et signez la FED
        ▼
Votre N+1 (le chef de votre département) valide ou rejette
        ▼
RAL/HF : validation (1)          ── ou retour au N+1
        ▼
CFO : validation (2)             ── ou retour au RAL/HF
        │
        ├─ Menue dépense (jusqu'à 250 000 FCFA, avec un compte menues dépenses)
        │     fiche signée par RAL/HF, Direction Centrale, DG dès 150 001 FCFA
        │     → Facilities achète sous 72 h → la Comptabilité vise → clôturée
        │
        └─ Bon de commande
              la Comptabilité établit le bon de commande
              → Facilities achète sous 72 h → clôturée
```

Chaque validation appose **votre signature enregistrée** en un clic. Une fiche signée est **verrouillée** : si quelqu'un la modifiait ensuite, elle s'afficherait en rouge « Modifié après signature ! ».

---

## 1. Premiers pas (tout le monde)

### Se connecter

Il y a **une seule page de connexion pour tout le monde** (collaborateurs, chefs, RAL/HF, CFO, DG, Comptabilité, administrateurs) : ouvrez l'adresse du site (par exemple `https://finelle.cofina.local`), saisissez votre e-mail professionnel et votre mot de passe.

Après **5 mots de passe faux**, la connexion est bloquée 15 minutes. Après **30 minutes sans activité**, vous êtes déconnecté automatiquement : reconnectez-vous.

![Page de connexion](images/01-connexion.png)

### Créer son compte

Vous ne créez pas votre compte vous-même : **c'est l'administrateur qui le crée**. Il vous donne votre e-mail de connexion et un **mot de passe par défaut**.

### La première connexion

1. Le site vous demande d'abord de remplacer le **mot de passe par défaut** par le vôtre (8 caractères minimum, dont 1 chiffre).
2. Vous **enregistrez votre signature** : dessinez-la 3 fois à la souris (ou au doigt sur un écran tactile). Le site garde l'essai le plus représentatif. C'est cette signature qui sera apposée sur vos fiches.

### Le menu

| Menu | Contenu |
|---|---|
| Tableau de bord | Vos chiffres du moment et les dernières demandes |
| Nouvelle demande | Remplir une FED |
| Demandes | Toutes les demandes que vous pouvez consulter (recherche par référence, objet, demandeur) |
| À traiter | Les demandes qui attendent **votre** action |
| Achats à traiter | (Facilities) les achats à faire sous 72 h |
| Historique mensuel | Les demandes par mois, avec filtres et export Excel |
| Fournisseurs | (Facilities et Communication) le répertoire des fournisseurs |
| Notifications | Vos messages ; le nombre en rouge en haut à droite indique les non-lus |
| Ma signature / Mon mot de passe | Votre compte |

**Historique mensuel** : choisissez le mois (ou « Toutes les périodes »), filtrez par statut, département ou type, puis cliquez sur **« Exporter (Excel / CSV) »** : le fichier s'ouvre directement dans Excel.

![Historique mensuel](images/11-historique.png)

Chaque notification arrive aussi **par e-mail**, avec un bouton « Ouvrir dans Fin'Elle ».

![Tableau de bord](images/02-tableau-de-bord.png)

---

## 2. Faire une demande (FED) (tout le monde)

Menu **Nouvelle demande**.

1. **Type de demande** : « Menue dépense » (si vous avez un compte menues dépenses, jusqu'à 250 000 FCFA) ou « Bon de commande ».
2. **Objet** : ce que vous voulez acheter, en quelques mots.
3. **Pro-forma** : « Oui » si vous avez un devis, et joignez le fichier (PDF, JPG ou PNG, 5 Mo maximum).
4. **Pro-formas 1 à 3** (dans le bloc RAL/HF) : pour chaque devis, le fournisseur et le montant. La **référence** (`FED-…-PF1`) et le **montant estimé** (la moins chère) se remplissent tout seuls. Des noms de fournisseurs du répertoire vous sont proposés pendant la saisie.
5. **Validateur de la FED** : **n'importe quel utilisateur** peut valider votre FED. Votre N+1 est proposé par défaut ; s'il est absent, a changé de poste ou a quitté l'entreprise, tapez un nom dans la barre de recherche et choisissez une autre personne. Si vous n'avez pas de N+1, choisissez simplement la personne qui validera. Vous ne pouvez pas valider votre propre FED.
6. Cliquez sur **« Signer et transmettre au validateur »** : votre signature est apposée, la demande part.

**Changer de validateur après l'envoi** : tant que la FED n'est pas validée, ouvrez-la et cliquez sur **« Changer de validateur »** (sous la case « Signature Manager »). Choisissez une autre personne, puis « Confier la FED à cette personne ». L'ancien et le nouveau validateur sont prévenus.

![Nouvelle demande](images/03-nouvelle-demande.png)

*Choisir le validateur : tapez un nom dans la barre de recherche, puis ouvrez la liste.*

![Choix du validateur](images/04-remplacant.png)

**Suivre sa demande** : menu **Demandes**, cliquez sur la référence. La frise en haut montre l'étape en cours ; l'historique à droite indique qui a fait quoi et quand.

**Demande rejetée** : vous recevez une notification avec le motif. Ouvrez la demande, cliquez sur **« Corriger et renvoyer »**, corrigez, puis signez à nouveau. La demande repart du début (version 2).

---

## 3. Valider une FED (tout utilisateur choisi comme validateur)

Menu **À traiter** : les FED dont vous avez été choisi comme validateur, quel que soit votre poste.

![À traiter](images/05-a-traiter.png)

1. Ouvrez la demande : toutes les informations sont en lecture seule.
2. **Valider** : cliquez sur « Valider ». Votre signature est apposée dans la case « Signature Manager », la demande passe au RAL/HF.
3. **Rejeter** : cliquez sur « Rejeter », écrivez le motif (obligatoire). Le demandeur est prévenu et peut corriger.

![Validation du N+1](images/06-validation-n1.png)

---

## 4. RAL/HF (validation 1)

Menu **À traiter**.

1. Vérifiez les pro-formas, les montants et le fournisseur.
2. **Valider et signer** : ajoutez une réserve si besoin (facultatif).
3. **Retourner au N+1** : si la fiche est mal remplie ; motif obligatoire.

Pour une **menue dépense**, vous signez ensuite la fiche de menues dépenses. Si vous avez déjà signé la FED, votre signature est **reprise automatiquement** : vous n'avez rien à refaire.

---

## 5. CFO (validation 2) et Direction Centrale

Menu **À traiter**.

1. **Proforma retenue** : la moins chère est proposée ; changez-la si besoin.
2. **Montant en chiffre** : confirmez ou modifiez. Le montant en lettres est écrit automatiquement.
3. **Valider et signer**, ou **Retourner au RAL/HF** (motif obligatoire).

![Validation du CFO](images/07-validation-cfo.png)

Au-delà de **250 000 FCFA**, une menue dépense passe **automatiquement en bon de commande**.

En tant que **Direction Centrale**, vous signez la fiche de menues dépenses : votre signature de CFO est reprise automatiquement.

---

## 6. Direction Générale

Menu **À traiter** : les fiches de menues dépenses **à partir de 150 001 FCFA**. Cliquez sur **« Signer et valider »**, ou rejetez avec un motif.

---

## 7. Comptabilité

**Bon de commande** (après la validation du CFO) : ouvrez la demande, complétez le bon de commande en bas de page.

- Choisissez le fournisseur dans le **répertoire** (adresse, téléphone et e-mail se remplissent) ou saisissez-le.
- Ajoutez les lignes (désignation, quantité, prix unitaire) : le total se calcule seul ; un avertissement s'affiche s'il dépasse le montant validé.
- Cliquez sur **« Délivrer le bon de commande à Facilities »** : le numéro BC est attribué, la date et votre nom sont enregistrés (la Comptabilité ne signe pas le BC dans l'application), le délai de 72 h démarre.

**Menue dépense** (après l'achat) : renseignez le budget prévisionnel, la réalisation mensuelle, l'imputation et la désignation, ajoutez d'autres justificatifs si besoin, puis **« Viser et clôturer »**.

---

## 8. Facilities (achats sous 72 h)

Menu **Achats à traiter** : les achats à faire, les plus anciens d'abord. Le badge **« En retard »** signale un délai dépassé.

![Achats à traiter](images/08-achats.png)

1. Ouvrez la demande et cliquez sur **« Tirer la FED (PDF) »** : c'est la FED finale à présenter (elle vous est réservée).
2. Effectuez l'achat.
3. Dans le cadre « Traitement de l'achat », indiquez le fournisseur, le montant payé, **joignez la facture ou le reçu**, puis **« Confirmer l'achat »**.

![Traitement de l'achat](images/09-achat-detail.png)

Vous recevez un **rappel** quand il reste moins de 24 h, et une **alerte** si le délai est dépassé (le RAL/HF est aussi prévenu).

Vous ne pouvez pas traiter l'achat de **vos propres** demandes : un autre membre de Facilities s'en charge.

---

## 9. Répertoire des fournisseurs (Facilities et Communication)

Menu **Fournisseurs**.

- **Ajouter** : nom, type (fournisseur ou prestataire), domaine d'activité, contact, téléphone, e-mail, adresse.
- **Modifier** : cliquez sur « Modifier ». Décochez « Actif » pour qu'un fournisseur ne soit plus proposé, sans perdre son historique.

Les fournisseurs actifs sont proposés à tout le monde pendant la saisie des pro-formas et du bon de commande.

![Répertoire des fournisseurs](images/10-fournisseurs.png)

---

## 10. Administrateur

Menu **Administration**.

| Page | Ce que vous y faites |
|---|---|
| **Utilisateurs** | **Nouveau compte** : vous êtes le seul à pouvoir créer les accès (e-mail + mot de passe par défaut modifiable, que la personne changera à sa première connexion avant d'enregistrer sa signature) ; **Modifier** un compte (rôle, département, actif, Facilities, accès au répertoire, compte menues dépenses) ; **réinitialiser** un mot de passe oublié |
| **Départements** | Créer, renommer ; choisir le **chef** (N+1) de chaque département |
| **Journal d'audit** | Qui a fait quoi, quand, depuis quel poste (connexions, validations, téléchargements…) |

![Administration des utilisateurs](images/12-utilisateurs.png)

![Départements et chefs de département](images/13-departements.png)

À retenir :

- Le **chef du département** est seulement proposé par défaut comme validateur des FED de ses membres. **Tout utilisateur peut signer et valider une FED, sauf la sienne.** Un chef n'a pas de N+1 : pour ses propres FED, il choisit le validateur dans la liste.
- **Nouveau compte avec compte menues dépenses** : le numéro est attribué automatiquement, affiché sur la page des identifiants et envoyé à la personne (notification et e-mail). Pareil quand vous ouvrez un compte menues dépenses depuis la fiche d'un utilisateur.
- Les chefs de département se désignent uniquement dans **Administration › Départements**.
- Changer le chef d'un département transmet automatiquement au nouveau chef les FED qui attendaient l'ancien.
- **Désactiver** un compte (licenciement, fin de contrat) : si des FED attendaient sa validation, leurs demandeurs sont prévenus et choisissent un autre validateur.
- Un compte **désactivé** ne peut plus se connecter ; ses anciennes signatures restent valables.
- Pour donner l'accès au répertoire des fournisseurs à la **Communication**, cochez « Accès au répertoire des fournisseurs » dans la fiche de chaque personne concernée.

---

## 11. Questions fréquentes

**Je ne vois pas « Menue dépense » dans le type de demande.**
Vous n'avez pas de compte menues dépenses : demandez son ouverture à l'administrateur.

**Je n'ai pas de N+1 (je suis en haut de la hiérarchie, ou mon département n'a pas encore de chef).**
Tout le monde peut faire une demande : dans la FED, choisissez vous-même la personne qui la validera (liste « Validateur de la FED », avec la barre de recherche). Pour que votre département ait un chef par défaut, l'administrateur le désigne dans Administration › Départements.

**J'ai oublié mon mot de passe.**
Demandez à l'administrateur de le réinitialiser : il vous donnera un mot de passe provisoire à changer à la connexion.

**« Trop de tentatives de connexion ».**
Attendez 15 minutes, puis réessayez avec le bon mot de passe.

**Mon N+1 est en congé ou a quitté l'entreprise.**
Dans la FED, choisissez une autre personne dans « Validateur de la FED ». Si la FED est déjà envoyée, ouvrez-la et cliquez sur « Changer de validateur ».

**Je ne peux pas télécharger la FED finale.**
Une fois toutes les validations faites, la FED finale est réservée à Facilities. Avant, chacun peut télécharger une version marquée « DOCUMENT DE TRAVAIL ».

**Je ne reçois pas les e-mails.**
Vérifiez vos courriers indésirables, puis prévenez l'administrateur : les notifications restent de toute façon visibles dans la cloche.
