# 19. Création de compte simplifiée et fin du « N+1 du chef de département »

## Ce qui a changé, terre à terre

| Avant | Maintenant |
|---|---|
| Le formulaire « Nouveau compte » avait un champ **N+1 du chef de département** | Supprimé, partout dans l'application (formulaires, page Départements, base de données) |
| La liste des départements affichait « CREDIT (responsable : Adama SANOGO) » | Elle affiche seulement le nom : « CREDIT » |
| Un volet **Options** avec la case « Chef de département » | Le volet a disparu. Les chefs se désignent uniquement dans Administration › Départements |
| Le numéro de compte menues dépenses n'apparaissait que dans la fiche | Il est affiché sur la page des identifiants **et envoyé à la personne** (notification + e-mail) |
| Le rôle proposé par défaut était « Manager » | C'est « Demandeur » (le cas le plus courant) |

**La règle de validation :** à part les étapes réservées à un rôle (RAL/HF, CFO, DG, Comptabilité, Facilities), **tout utilisateur peut signer et valider une FED, sauf celle qu'il a lui-même établie**. Le chef du département est seulement proposé par défaut. Un chef n'a donc plus de « N+1 » : pour ses propres FED, il choisit le validateur dans la liste, comme tout le monde.

Les trois cases qui restent (Facilities, accès au répertoire, compte menues dépenses) sont rangées dans le volet « Poste et droits » : ce sont des accès réels, pas des options de hiérarchie.

---

## 1. Le N+1 d'un utilisateur

`src/Entity/Utilisateur.php` (méthode `getN1`)

```php
    public function getN1(): ?Utilisateur
    {
        if ($this->estResponsable()) {
            return null;
        }

        return $this->departement?->getResponsable();
    }
```

**Explications** : le N+1 proposé est le chef du département. Si la personne **est** elle-même le chef, il n'y a personne à proposer (`null`) : elle choisit son validateur. Avant, un chef avait un « N+1 du responsable » enregistré dans une colonne `n1_id` ; la colonne, ses méthodes `getN1DuResponsable()` / `setN1DuResponsable()` et la requête `findResponsables()` ont été supprimées.

`migrations/Version20261228013630.php`

```php
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228013630 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Suppression du « N+1 du chef de département » : tout utilisateur peut valider une FED';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur DROP FOREIGN KEY FK_1D1C63B331B7BDD7');
        $this->addSql('DROP INDEX IDX_1D1C63B331B7BDD7 ON utilisateur');
        $this->addSql('ALTER TABLE utilisateur DROP n1_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE utilisateur ADD n1_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE utilisateur ADD CONSTRAINT FK_1D1C63B331B7BDD7 FOREIGN KEY (n1_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_1D1C63B331B7BDD7 ON utilisateur (n1_id)');
    }
}
```

**Explications** : la migration supprime la colonne `n1_id` de la table `utilisateur` (d'abord la clé étrangère, puis l'index, puis la colonne).

---

## 2. Le formulaire « Nouveau compte »

`templates/utilisateur/nouveau.html.twig` (extrait)

```twig
        <div class="partie">Poste et droits</div>
        <div class="grille-2">
            <div class="champ">
                <label for="fonction">Fonction *</label>
                <input class="input" id="fonction" name="fonction" value="{{ saisie.fonction ?? '' }}" placeholder="Ex. Responsable Crédit">
                {% if erreurs.fonction is defined %}<span class="erreur">{{ erreurs.fonction }}</span>{% endif %}
            </div>
            <div class="champ">
                <label for="role">Rôle *</label>
                <select class="input" id="role" name="role">
                    {% for code, libelle in roles %}
                        <option value="{{ code }}" {{ (saisie.role ?? 'ROLE_DEMANDEUR') == code ? 'selected' }}>{{ libelle }}</option>
                    {% endfor %}
                </select>
                {% if erreurs.role is defined %}<span class="erreur">{{ erreurs.role }}</span>{% endif %}
            </div>
            <div class="champ">
                <label for="departement">Département *</label>
                <select class="input" id="departement" name="departement">
                    <option value="">Choisir…</option>
                    {% for dep in departements %}
                        <option value="{{ dep.id }}" {{ (saisie.departement ?? '') == dep.id ? 'selected' }}>{{ dep.nom }}</option>
                    {% endfor %}
                </select>
                {% if erreurs.departement is defined %}<span class="erreur">{{ erreurs.departement }}</span>{% endif %}
            </div>
        </div>

        <label class="case"><input type="checkbox" name="facilities" {{ saisie.facilities is defined ? 'checked' }}> Membre de Facilities (effectue les achats et tire la FED finale)</label>
        <label class="case"><input type="checkbox" name="accesRepertoire" {{ saisie.accesRepertoire is defined ? 'checked' }}> Accès au répertoire des fournisseurs (Communication ; déjà inclus pour Facilities)</label>
        <label class="case"><input type="checkbox" name="compteMenuesDepenses" {{ saisie.compteMenuesDepenses is defined ? 'checked' }}> Ouvrir un compte menues dépenses (le numéro est attribué automatiquement et communiqué à la personne)</label>

        <div class="partie">Mot de passe provisoire</div>
```

**Explications**

- `{{ dep.nom }}` : la liste des départements n'affiche plus que le nom.
- Le champ « N+1 du chef de département » et la case « Chef de département » ont disparu.
- Les trois cases restantes sont juste sous les champs du poste.

Côté contrôleur (`UtilisateurController::nouveau()`), à la création :

`src/Controller/UtilisateurController.php` (extrait)

```php
                if (isset($saisie['compteMenuesDepenses'])) {
                    $utilisateur->ouvrirCompteMenuesDepenses($utilisateurs->prochainNumeroCompteMd());
                }
                $em->persist($utilisateur);
                if ($utilisateur->hasCompteMenuesDepenses()) {
                    $notificateur->notifierUtilisateur($utilisateur, $this->messageCompteMd($utilisateur));
                }
                $em->flush();
                $journal->noter('Création d\'un compte par l\'administrateur', $email);
```

**Explications**

- Si la case est cochée, `prochainNumeroCompteMd()` calcule le numéro suivant (`CMD-2026-004`…).
- `notifierUtilisateur()` envoie à la personne une notification **et** un e-mail avec son numéro. Elle le verra à sa première connexion, dans « Notifications ».
- Il n'y a plus d'appel à `Responsables::designer()` ni à `setN1DuResponsable()`.

`src/Controller/UtilisateurController.php` (méthode `messageCompteMd`)

```php
    private function messageCompteMd(Utilisateur $utilisateur): string
    {
        return sprintf('Votre compte menues dépenses est ouvert. Numéro de compte : %s.', $utilisateur->getNumeroCompteMd());
    }
```

**Explications** : le texte du message, écrit une seule fois et utilisé à la création et à la modification.

`src/Service/Notificateur.php` (méthode `notifierUtilisateur`)

```php
    public function notifierUtilisateur(Utilisateur $destinataire, string $message): void
    {
        $this->em->persist(new Notification($destinataire, null, $message));
        $this->courriel->envoyer($destinataire, $message);
    }
```

**Explications** : nouvelle méthode pour une notification qui ne concerne aucune FED (`null` à la place de la demande). Elle part aussi par e-mail.

La page des identifiants (`templates/utilisateur/identifiants.html.twig`) affiche le numéro :

`templates/utilisateur/identifiants.html.twig` (extrait)

```twig
            {% if u.compteMenuesDepenses %}
                <div><span>N° de compte menues dépenses</span><b class="ref" style="font-size:16px">{{ u.numeroCompteMd }}</b></div>
            {% endif %}
```


---

## 3. La fiche d'un utilisateur (modification)

- Le champ « N+1 du responsable » a disparu. À sa place, une simple information : « N+1 proposé par défaut : … (chef du département) », ou « Aucun : X est le chef de son département ».
- Si l'admin coche « Compte menues dépenses » pour quelqu'un qui n'en avait pas, la personne reçoit son numéro par notification, et l'admin voit un message bleu avec le numéro :

`src/Controller/UtilisateurController.php` (extrait)

```php
                if ($request->request->has('compteMenuesDepenses') && !$utilisateur->hasCompteMenuesDepenses()) {
                    $utilisateur->ouvrirCompteMenuesDepenses($utilisateur->getNumeroCompteMd() ?? $utilisateurs->prochainNumeroCompteMd());
                    $notificateur->notifierUtilisateur($utilisateur, $this->messageCompteMd($utilisateur));
                    $this->addFlash('info', sprintf('Compte menues dépenses ouvert pour %s : n° %s (la personne est prévenue).', $utilisateur->getNomComplet(), $utilisateur->getNumeroCompteMd()));
```


---

## 4. La page Départements

La colonne « N+1 du responsable » a disparu. La colonne du chef s'appelle « Responsable (N+1 proposé par défaut) ». Le message « Indiquez maintenant le N+1 de … » après la désignation d'un chef n'existe plus (`AdministrationController`). `Responsables::designer()` ne vide plus le N+1 de l'ancien chef, puisqu'il n'existe plus.

---

## 5. Test automatique

`tests/Pages/PagesTest.php` (méthode `testLAdminCreeUnCompteAvecCompteMenuesDepensesEtLeNumeroEstCommunique`)

```php
    public function testLAdminCreeUnCompteAvecCompteMenuesDepensesEtLeNumeroEstCommunique(): void
    {
        $client = static::createClient();
        $this->connecter($client, 'mireille.gbagbo');
        $crawler = $client->request('GET', '/utilisateurs/nouveau');
        self::assertSelectorNotExists('select[name="n1"]', 'Plus de « N+1 du chef de département ».');
        self::assertSelectorNotExists('input[name="responsable"]');
        self::assertSelectorTextNotContains('#departement', 'responsable');

        $formulaire = $crawler->selectButton('Créer le compte')->form([
            'prenom' => 'Jean', 'nom' => 'Test', 'email' => 'jean.test@cofinacorp.com', 'fonction' => 'Chargé de clientèle',
            'role' => 'ROLE_DEMANDEUR', 'departement' => (string) $crawler->filter('#departement option')->eq(1)->attr('value'),
            'motDePasse' => 'Bienvenue2026',
        ]);
        $formulaire['compteMenuesDepenses']->tick();
        $client->submit($formulaire);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.kv', 'N° de compte menues dépenses');

        $jean = self::getContainer()->get(UtilisateurRepository::class)->findOneBy(['email' => 'jean.test@cofinacorp.com']);
        self::assertNotNull($jean->getNumeroCompteMd());
        $notification = self::getContainer()->get(\App\Repository\NotificationRepository::class)->findOneBy(['destinataire' => $jean]);
        self::assertStringContainsString($jean->getNumeroCompteMd(), $notification->message);
    }
```

**Explications** : on vérifie que le formulaire n'a plus le champ N+1 ni la case « chef », que la liste des départements ne cite aucun responsable, puis on crée un compte avec compte menues dépenses : le numéro apparaît sur la page des identifiants et dans la notification de la personne.

Les tests de connexion vident maintenant le compteur des essais (`cache.rate_limiter`) au début : sinon, en lançant `composer tests` plusieurs fois de suite, le blocage « 5 essais » d'une exécution précédente faisait échouer le test suivant.

Lance `composer tests` : 37 tests.

---

## Sur ton Mac

Une nouvelle migration supprime une colonne :

```bash
composer install
composer base
composer start
```

(ou `php bin/console doctrine:migrations:migrate` à la place de `composer base` pour garder tes données).
