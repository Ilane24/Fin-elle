# Guide utilisateur Fin'Elle

**Fin'Elle** est l'application du circuit des dépenses de Fin'Elle (filiale du Groupe Cofina). Elle remplace la FED papier : chaque demande d'achat est remplie, signée et validée en ligne, étape par étape, jusqu'à l'achat par Facilities.

Ce guide explique, **rôle par rôle**, ce que vous avez à faire. Lisez la partie 1 (pour tout le monde), puis la partie qui correspond à votre rôle.

| Partie | Pour qui |
|---|---|
| [1. Premiers pas](#1-premiers-pas-tout-le-monde) | Tout le monde |
| [2. Faire une demande (FED)](#2-faire-une-demande-fed-tout-le-monde) | Tout le monde |
| [3. Valider en tant que N+1](#3-valider-en-tant-que-n1-chefs-de-departement-et-remplacants) | Chefs de département et remplaçants |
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

- **Collaborateurs** : ouvrez l'adresse du site (par exemple `https://finelle.cofina.local`), saisissez votre e-mail professionnel et votre mot de passe.
- **Responsables** (chefs de département, RAL/HF, CFO, DG, Comptabilité, administrateurs) : utilisez l'adresse de l'**espace responsables** que l'administrateur vous a donnée (`…/espace-responsables`). Vous pouvez aussi utiliser la page des collaborateurs.

Après **5 mots de passe faux**, la connexion est bloquée 15 minutes. Après **30 minutes sans activité**, vous êtes déconnecté automatiquement : reconnectez-vous.

![Page de connexion](images/01-connexion.png)

### Créer son compte

- **Collaborateur** : sur la page de connexion, cliquez sur « Créer un compte ». Choisissez votre **département** : votre N+1 (le chef du département) s'affiche tout seul. Cochez « Compte menues dépenses » si vous en avez besoin.
- **Responsable** : l'administrateur crée votre compte, ou vous envoie le **lien d'inscription des responsables**. Dans ce cas, votre compte sera actif après sa validation.

### La première connexion

1. Si l'administrateur vous a donné un **mot de passe provisoire**, le site vous demande d'abord d'en choisir un nouveau (8 caractères minimum, dont 1 chiffre).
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
5. **Validateur de la FED** : votre N+1 est choisi par défaut. **S'il est absent**, tapez un nom dans la barre de recherche et choisissez un remplaçant dans la liste. Votre N+1 sera prévenu. **Si vous n'avez pas de N+1** (par exemple la Direction Générale, ou un département sans chef), ce choix est obligatoire : vous choisissez la personne qui validera votre FED.
6. Cliquez sur **« Signer et transmettre au N+1 »** : votre signature est apposée, la demande part.

![Nouvelle demande](images/03-nouvelle-demande.png)

*Choisir un remplaçant quand le N+1 est absent : tapez un nom dans la barre de recherche, puis ouvrez la liste.*

![Choix d'un remplaçant](images/04-remplacant.png)

**Suivre sa demande** : menu **Demandes**, cliquez sur la référence. La frise en haut montre l'étape en cours ; l'historique à droite indique qui a fait quoi et quand.

**Demande rejetée** : vous recevez une notification avec le motif. Ouvrez la demande, cliquez sur **« Corriger et renvoyer »**, corrigez, puis signez à nouveau. La demande repart du début (version 2).

---

## 3. Valider en tant que N+1 (chefs de département et remplaçants)

Menu **À traiter** : les FED de votre département (ou celles qu'on vous a confiées en remplacement).

![À traiter](images/05-a-traiter.png)

1. Ouvrez la demande : toutes les informations sont en lecture seule.
2. **Valider** : cliquez sur « Valider ». Votre signature est apposée dans la case « Signature Manager », la demande passe au RAL/HF.
3. **Rejeter** : cliquez sur « Rejeter », écrivez le motif (obligatoire). Le demandeur est prévenu et peut corriger.

![Validation du N+1](images/06-validation-n1.png)

Si la FED vous a été confiée **en remplacement**, le titre l'indique (« Votre validation (en remplacement de … ) ») : vous validez exactement comme le N+1.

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
| **Utilisateurs** | Les deux **liens d'inscription** (bouton « Copier ») ; les **demandes de compte** des responsables à valider ou refuser ; **Nouveau compte** (avec mot de passe provisoire modifiable) ; **Modifier** un compte (rôle, département, actif, Facilities, accès au répertoire, compte menues dépenses) ; **réinitialiser** un mot de passe oublié |
| **Départements** | Créer, renommer ; choisir le **chef** (N+1) de chaque département |
| **Journal d'audit** | Qui a fait quoi, quand, depuis quel poste (connexions, validations, téléchargements…) |

![Administration des utilisateurs](images/12-utilisateurs.png)

![Départements et chefs de département](images/13-departements.png)

À retenir :

- Le **N+1 d'un collaborateur** est le chef de son département. Le N+1 d'un chef se choisit dans sa fiche (par exemple la DG).
- Changer le chef d'un département transmet automatiquement les FED en attente au nouveau chef.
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

**Mon N+1 est en congé.**
Dans la FED, choisissez un remplaçant dans « Validateur de la FED ».

**Je ne peux pas télécharger la FED finale.**
Une fois toutes les validations faites, la FED finale est réservée à Facilities. Avant, chacun peut télécharger une version marquée « DOCUMENT DE TRAVAIL ».

**Je ne reçois pas les e-mails.**
Vérifiez vos courriers indésirables, puis prévenez l'administrateur : les notifications restent de toute façon visibles dans la cloche.
