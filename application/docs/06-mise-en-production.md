# Mise en production

Ce guide installe Fin'Elle sur le **serveur interne** de l'entreprise, pour que les collaborateurs l'ouvrent depuis leur PC Windows avec un simple navigateur (Edge, Chrome, Firefox), sans rien installer sur leur poste.

> Sur votre Mac, vous utilisez le mode **développement** (`composer start`, données de démonstration, messages d'erreur détaillés). En production, on passe en mode **prod** : pas de données de démonstration, erreurs cachées aux utilisateurs, site plus rapide.

---

## 1. Ce qu'il faut sur le serveur

| Élément | Version | Remarque |
|---|---|---|
| Serveur web | Apache 2.4 (ou Nginx) | WAMP ou XAMPP conviennent sur un serveur Windows |
| PHP | 8.2 minimum (8.3 conseillé) | Extensions : `pdo_mysql`, `sodium`, `gd`, `mbstring`, `intl`, `xml`, `ctype`, `fileinfo` |
| MySQL | 8.0 (ou MariaDB 10.11) | |
| Composer | 2.x | https://getcomposer.org |

Vérifier les extensions PHP :

```bash
php -m
```

`sodium` sert au chiffrement des signatures, `gd` aux images, `fileinfo` à reconnaître le type des fichiers envoyés. Sous WAMP/XAMPP, une extension manquante s'active en retirant le `;` devant sa ligne dans `php.ini` (par exemple `;extension=sodium` → `extension=sodium`), puis en redémarrant Apache.

---

## 2. Copier le projet

Copier le dossier `application` sur le serveur (clé USB, partage réseau ou `git clone`), par exemple dans `C:\wamp64\www\finelle` (Windows) ou `/var/www/finelle` (Linux).

Puis, dans ce dossier :

```bash
composer install --no-dev --optimize-autoloader
```

- `--no-dev` : n'installe pas les outils de développement (données de démonstration, MakerBundle).
- `--optimize-autoloader` : PHP trouve les classes plus vite.

---

## 3. Le fichier `.env.local` (les secrets)

Le fichier `.env` contient les réglages du Mac de développement. **On ne le modifie pas** : on crée à côté un fichier `.env.local`, qui le remplace ligne par ligne. Il n'est jamais envoyé sur GitHub (il est dans `.gitignore`).

Générer d'abord deux valeurs secrètes :

```bash
php -r "echo bin2hex(random_bytes(16)), PHP_EOL;"
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
php -r "echo bin2hex(random_bytes(12)), PHP_EOL;"
```

La première ligne affichée sert pour `APP_SECRET`, la deuxième pour `APP_SIGNATURE_KEY`, la troisième pour `APP_CLE_RESPONSABLES`. Créer ensuite `.env.local` :

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=coller_ici_la_premiere_valeur
DATABASE_URL="mysql://finelle:MotDePasseSolide@127.0.0.1:3306/finelle?serverVersion=8.0.32&charset=utf8mb4"
APP_DOMAINE_EMAIL=cofina.ci
APP_SIGNATURE_KEY=coller_ici_la_seconde_valeur
APP_CLE_RESPONSABLES=coller_ici_la_troisieme_valeur
APP_URL=https://finelle.cofina.local
MAILER_DSN=null://null
MAILER_FROM=noreply-finelle@cofina.ci
```

| Ligne | Explication |
|---|---|
| `APP_ENV=prod` | Mode production |
| `APP_DEBUG=0` | Pas de détails techniques affichés en cas d'erreur |
| `APP_SECRET` | Sert à protéger les sessions et les jetons des formulaires |
| `DATABASE_URL` | Utilisateur MySQL, mot de passe, adresse, port (3306 en général, 8889 seulement sous MAMP) et nom de la base |
| `APP_DOMAINE_EMAIL` | Seules les adresses `@cofina.ci` pourront créer un compte (mettre le vrai domaine) |
| `APP_SIGNATURE_KEY` | La clé qui chiffre les signatures |
| `APP_CLE_RESPONSABLES` | La partie secrète du lien d'inscription des responsables et administrateurs (`/inscription-responsables/<clé>`). La changer rend l'ancien lien inutilisable |
| `APP_URL` | L'adresse du site, utilisée dans les e-mails (bouton « Ouvrir dans Fin'Elle ») |
| `MAILER_DSN`, `MAILER_FROM` | Le serveur de messagerie et l'adresse d'expédition des e-mails. Tant que `MAILER_DSN=null://null`, aucun e-mail ne part (les notifications restent dans la cloche). **Voir `15-serveur-de-messagerie.md`** |
| `APP_INACTIVITE_MINUTES` | (facultatif) Minutes sans activité avant déconnexion automatique ; 30 par défaut |

> ⚠️ **`APP_SIGNATURE_KEY` ne doit plus jamais changer** une fois que des signatures sont enregistrées : avec une autre clé, elles deviennent illisibles. Conservez-la dans un endroit sûr (coffre-fort de mots de passe), en plus du serveur. Ne réutilisez **pas** la clé de démonstration du fichier `.env`.

Créer l'utilisateur MySQL dédié (dans phpMyAdmin, onglet SQL) plutôt que d'utiliser `root` :

```sql
CREATE DATABASE finelle CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'finelle'@'localhost' IDENTIFIED BY 'MotDePasseSolide';
GRANT ALL PRIVILEGES ON finelle.* TO 'finelle'@'localhost';
```

---

## 4. Créer les tables et le premier administrateur

```bash
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console app:creer-admin
php bin/console cache:clear
```

- La première commande crée toutes les tables (les migrations sont rejouées dans l'ordre).
- Pour le premier administrateur, trois possibilités : la commande ci-dessous, sa variante `--par-defaut`, ou **le lien des responsables** (`/inscription-responsables/<APP_CLE_RESPONSABLES>`) : tant qu'aucun administrateur n'existe, le premier compte créé par ce lien devient administrateur.
- La deuxième pose quelques questions (e-mail, prénom, nom, fonction, département, mot de passe) et crée le compte administrateur. **Variante** : `php bin/console app:creer-admin --par-defaut` crée sans question le compte `admin@<votre domaine>` avec le mot de passe provisoire `Admin2026`, qu'il faudra changer à la première connexion (voir le fichier `COMPTE-ADMIN-PAR-DEFAUT.txt`).
- La troisième prépare le cache de production.

> Ne lancez **pas** `composer base` en production : cette commande charge les données de démonstration et **efface** la base.

---

## 5. Brancher Apache sur le dossier `public`

Le site doit pointer vers le dossier **`public`** (et non vers le dossier du projet) : ainsi, `.env.local`, `var/fichiers` et le code ne sont jamais accessibles depuis un navigateur.

Exemple d'hôte virtuel Apache (WAMP : menu *Vos VirtualHosts* ou fichier `httpd-vhosts.conf`) :

```apache
<VirtualHost *:80>
    ServerName finelle.cofina.local
    DocumentRoot "C:/wamp64/www/finelle/public"
    <Directory "C:/wamp64/www/finelle/public">
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

- `AllowOverride All` autorise le fichier `public/.htaccess` fourni avec le projet : il envoie toutes les adresses (`/demandes/12`…) vers `index.php`.
- Le module Apache `rewrite` doit être actif (WAMP : *Apache > Modules > rewrite_module*).
- Demandez au service informatique de faire pointer le nom `finelle.cofina.local` vers le serveur, et si possible d'installer un certificat **HTTPS**.

Les collaborateurs ouvrent alors `http://finelle.cofina.local` (ou `https://…`).

---

## 6. Droits d'écriture

Le serveur web doit pouvoir écrire dans `var/` : cache, journaux et surtout **`var/fichiers`**, où sont rangés les pro-formas, factures et justificatifs.

- Windows : l'utilisateur du service Apache doit avoir le droit *Modifier* sur le dossier `var`.
- Linux : `chown -R www-data:www-data var`.

---

## 7. Premiers pas après l'installation

1. Se connecter avec le compte administrateur par la page `/espace-responsables`, choisir son mot de passe s'il était provisoire, puis enregistrer sa signature (3 essais).
2. **Administration > Départements** : les 10 départements de Fin'Elle sont déjà créés par la migration. Pour chacun, choisissez son **responsable** (le N+1 de tous ses membres) dès qu'il a créé son compte, puis indiquez dans la fiche de chaque responsable **son propre N+1** (par exemple la DG). Ajoutez un département « Direction Générale » si besoin.
3. **Administration > Utilisateurs > Nouveau compte** : créer les comptes des chefs de département (case « Chef de département »), du RAL/HF, du CFO, de la DG, de la Comptabilité. Chaque compte reçoit un mot de passe provisoire, affiché une seule fois, à transmettre à la personne.
4. Demander aux autres collaborateurs de créer eux-mêmes leur compte (page « Créer un compte » de l'espace collaborateurs).
5. **Administration > Utilisateurs > Modifier** si besoin : rôle (Manager, RAL/HF, CFO, DG, Comptabilité), case **Membre de Facilities** pour l'équipe Facilities, ouverture du **compte menues dépenses** si besoin.

Un collaborateur dont le département n'a pas de responsable ne peut pas encore créer de FED. Il faut aussi au minimum un compte actif pour chacun des rôles RAL/HF, CFO, DG et Comptabilité, et au moins un membre de Facilities, sinon les demandes resteront bloquées à l'étape correspondante.

---

## 7 bis. Rappels des 72 h et e-mails

- Les rappels du délai d'achat sont vérifiés **automatiquement** toutes les 15 minutes pendant que le site est utilisé.
- Pour qu'ils partent aussi la nuit et le week-end, programmez `php bin/console app:rappels-achats` **toutes les heures** (Planificateur de tâches Windows ou cron Linux) : voir `15-serveur-de-messagerie.md`, partie 4.
- Pour les e-mails, suivez `15-serveur-de-messagerie.md`, puis testez avec `php bin/console mailer:test votre.adresse@cofina.ci`.

---

## 8. Sauvegardes

Deux choses à sauvegarder **chaque jour** :

| Quoi | Comment |
|---|---|
| La base de données | `mysqldump -u finelle -p finelle > sauvegarde-finelle-AAAA-MM-JJ.sql` (ou phpMyAdmin > Exporter) |
| Les pièces jointes | Copier le dossier `var/fichiers` |

Et une fois pour toutes : le fichier `.env.local` (il contient la clé des signatures).

Pour restaurer : réimporter le fichier `.sql`, recopier `var/fichiers`, remettre le même `.env.local`.

---

## 9. Mettre à jour l'application

```bash
git pull                                   # ou recopier les nouveaux fichiers
composer install --no-dev --optimize-autoloader
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console cache:clear
```

Faites une sauvegarde (point 8) **avant** chaque mise à jour.

**Une fois par mois**, vérifiez qu'aucune faille de sécurité connue ne touche les bibliothèques utilisées :

```bash
composer audit
```

S'il en signale, appliquez les correctifs (`composer update "symfony/*" "twig/*" --with-all-dependencies`), relancez les tests (sur un poste de test, `composer tests`), puis mettez en production.

---

## 10. En cas de problème

| Symptôme | Cause probable |
|---|---|
| Page blanche ou « Oops! An Error Occurred » | Lire `var/log/prod.log` |
| Toutes les pages sauf l'accueil donnent « Not Found » | `AllowOverride All` absent ou module `rewrite` inactif |
| « Impossible de lire la signature » partout | `APP_SIGNATURE_KEY` différente de celle utilisée à l'enregistrement |
| Erreur à l'envoi d'un fichier | Droits d'écriture sur `var/fichiers`, ou `upload_max_filesize` < 5 Mo dans `php.ini` |
| « Ce compte est désactivé » | Réactiver le compte dans Administration > Utilisateurs |
