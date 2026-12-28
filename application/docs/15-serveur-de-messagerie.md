# Brancher l'envoi des e-mails (serveur de messagerie)

Fin'Elle envoie un e-mail à chaque notification (FED à valider, validée, rejetée, achat à faire, rappel des 72 h…). Il ne peut pas envoyer d'e-mail seul : il doit passer par **le serveur de messagerie de l'entreprise**, comme Outlook le fait quand vous envoyez un message.

Tant que rien n'est réglé, l'application fonctionne normalement : les notifications restent visibles dans la cloche, mais aucun e-mail ne part (réglage `null://null`).

---

## 1. Ce que vous devez demander au service informatique de Cofina

Envoyez-leur ce message (à adapter) :

> Bonjour,
>
> Nous mettons en service l'application interne **Fin'Elle** (circuit des dépenses), hébergée sur le serveur `<nom ou adresse du serveur>`. Elle doit envoyer des **e-mails de notification automatiques** aux collaborateurs (adresses `@cofinacorp.com`).
>
> Pourriez-vous nous fournir :
>
> 1. une **adresse d'expédition** dédiée, par exemple `noreply-finelle@cofinacorp.com` (une boîte partagée ou un compte de service) ;
> 2. les **paramètres SMTP** : nom du serveur, port (587 ou 465 en général, parfois 25), type de chiffrement (STARTTLS ou SSL/TLS) ;
> 3. l'**identifiant et le mot de passe** de ce compte, **ou** l'autorisation d'envoyer sans mot de passe depuis l'adresse IP du serveur Fin'Elle (« relais SMTP ») ;
> 4. si la messagerie est **Microsoft 365 / Outlook** : l'activation de « SMTP authentifié » (SMTP AUTH) pour ce compte.
>
> Merci.

Les quatre cas les plus courants :

| Messagerie de l'entreprise | Serveur | Port | Remarque |
|---|---|---|---|
| **Microsoft 365 / Outlook en ligne** | `smtp.office365.com` | 587 | Le service informatique doit activer « SMTP AUTH » pour le compte d'envoi |
| **Exchange interne** | le nom donné par l'informatique (ex. `mail.cofinacorp.com`) | 587 ou 25 | Souvent en « relais » : pas de mot de passe, le serveur Fin'Elle est autorisé par son adresse IP |
| **Google Workspace (Gmail pro)** | `smtp.gmail.com` | 587 | Utiliser un « mot de passe d'application » créé pour le compte d'envoi |
| **Hébergeur (OVH, etc.)** | `ssl0.ovh.net` (ex.) | 465 | Identifiants de la boîte d'envoi |

---

## 2. Ce que vous devez écrire dans `.env.local`

Sur le serveur, dans le dossier de l'application, ajoutez ces lignes au fichier `.env.local` (jamais dans `.env`, qui part sur GitHub) :

```dotenv
MAILER_DSN=smtp://IDENTIFIANT:MOT_DE_PASSE@SERVEUR:PORT
MAILER_FROM=noreply-finelle@cofinacorp.com
APP_URL=https://finelle.cofina.local
```

| Ligne | Rôle |
|---|---|
| `MAILER_DSN` | Comment joindre le serveur de messagerie (voir les exemples ci-dessous) |
| `MAILER_FROM` | L'adresse qui apparaît comme expéditeur |
| `APP_URL` | L'adresse du site, utilisée pour le bouton « Ouvrir dans Fin'Elle » des e-mails |

**Exemples de `MAILER_DSN`**

```dotenv
# Microsoft 365
MAILER_DSN=smtp://noreply-finelle%40cofinacorp.com:MotDePasse@smtp.office365.com:587

# Exchange interne en relais (sans mot de passe)
MAILER_DSN=smtp://mail.cofinacorp.com:25

# Hébergeur en SSL (port 465)
MAILER_DSN=smtps://noreply-finelle%40cofinacorp.com:MotDePasse@ssl0.ovh.net:465
```

**Attention aux caractères spéciaux** dans l'identifiant et le mot de passe : ils doivent être « encodés ».

| Caractère | À écrire |
|---|---|
| `@` | `%40` |
| `:` | `%3A` |
| `/` | `%2F` |
| `#` | `%23` |
| `%` | `%25` |

Exemple : l'identifiant `noreply-finelle@cofinacorp.com` s'écrit `noreply-finelle%40cofinacorp.com`.

Puis videz le cache :

```bash
php bin/console cache:clear
```

---

## 3. Tester

```bash
php bin/console mailer:test votre.adresse@cofinacorp.com
```

- **Vous recevez l'e-mail** : c'est branché, Fin'Elle enverra ses notifications.
- **Message d'erreur** :

| Erreur affichée | Cause probable |
|---|---|
| `Connection could not be established` / `timed out` | Mauvais serveur ou port, ou pare-feu qui bloque la sortie : à voir avec l'informatique |
| `Authentication failed` / `535` | Identifiant ou mot de passe faux, ou SMTP AUTH non activé (Microsoft 365) |
| `Relay access denied` / `550` | Le serveur Fin'Elle n'est pas autorisé à envoyer : demander le relais pour son adresse IP |
| `Sender address rejected` | `MAILER_FROM` n'est pas une adresse autorisée pour ce compte |

Les erreurs d'envoi sont aussi écrites dans `var/log/prod.log`. Une erreur d'envoi ne bloque jamais l'application : la notification reste dans la cloche.

---

## 4. Les rappels automatiques des 72 h

Les rappels (« il reste moins de 24 h » et « délai dépassé ») sont vérifiés **automatiquement toutes les 15 minutes** pendant que des personnes utilisent le site : rien à installer.

Pour qu'ils partent aussi la nuit ou le week-end, quand personne n'utilise le site, demandez à l'informatique de programmer cette commande **toutes les heures** :

```bash
php bin/console app:rappels-achats
```

- **Serveur Windows** : Planificateur de tâches › Créer une tâche › Déclencheur : toutes les heures › Action : `C:\wamp64\bin\php\php8.3.x\php.exe`, arguments `bin/console app:rappels-achats`, dossier de départ : le dossier de l'application.
- **Serveur Linux** : ajouter dans la crontab (`crontab -e`) :

```bash
0 * * * * cd /var/www/finelle && php bin/console app:rappels-achats --env=prod > /dev/null 2>&1
```

Un même rappel n'est jamais envoyé deux fois, même si la commande tourne souvent.

---

## 5. Sur votre Mac (développement)

Rien à faire : `MAILER_DSN=null://null` dans `.env` jette les e-mails sans erreur. Pour les voir pendant les tests, vous pouvez utiliser un service de test comme Mailtrap (`MAILER_DSN=smtp://identifiant:motdepasse@sandbox.smtp.mailtrap.io:2525` dans `.env.local`) : les e-mails arrivent dans une boîte de test en ligne, sans jamais être envoyés aux vraies personnes.
