# Changement expliqué : un remplaçant quand le N+1 est absent

> **Ancienne version.** Depuis le document 17 (`17-une-seule-connexion-et-validateur-libre.md`), la notion de remplaçant n'existe plus. Ce document est gardé pour l'historique du projet.

**Ce que vous avez demandé** : dans le formulaire de la FED, une **liste déroulante** pour choisir la personne qui validera la FED **à la place du N+1** quand celui-ci est absent. Par défaut, c'est toujours le N+1 qui valide.

---

## 1. Comment ça marche, en clair

1. Dans la FED, sous la case **« Signature Manager »**, une liste **« Validateur de la FED »** :
   - première ligne, choisie par défaut : **mon N+1** ;
   - puis, sous « En cas d'absence de mon N+1 : remplaçant », **tous les comptes actifs**, quel que soit leur rôle (demandeurs, managers, RAL/HF, CFO, DG, Comptabilité, administrateurs) : tous **sélectionnables** ;
   - enfin, sous « Non sélectionnable », le demandeur lui-même, en gris : on ne valide pas sa propre FED.
2. Si le demandeur ne touche à rien, rien ne change : la FED part chez son N+1.
3. S'il choisit un remplaçant :
   - la FED part chez le remplaçant, qui la voit dans « À traiter » ;
   - le remplaçant voit « Votre validation (en remplacement de Serge KOUADIO) » et valide (ou rejette) comme un N+1 ;
   - le **N+1 absent est prévenu** par une notification (« Pendant votre absence, la FED … est validée par … ») et peut ouvrir la FED pour la consulter, sans pouvoir la valider ;
   - la FED, l'historique et le PDF indiquent « en remplacement de … (N+1 absent) ».

**Qui peut être choisi comme remplaçant ?** **Absolument tous les comptes actifs**, peu importe le type de compte. Seules exceptions : le demandeur lui-même (on ne valide pas sa propre FED) et son N+1 habituel (déjà en première ligne). Les comptes désactivés ou en attente de validation n'apparaissent pas.

**Tout le monde peut faire une demande, même sans N+1**

Certaines personnes n'ont pas de N+1 : la Direction Générale (en haut de la hiérarchie), un chef de département dont le N+1 n'a pas été renseigné, ou un membre d'un département qui n'a pas encore de chef. Elles peuvent quand même faire une FED : la liste commence alors par « — Choisissez le validateur de votre FED — » et le choix est **obligatoire** (« Vous n'avez pas de N+1 : choisissez la personne qui validera votre FED »). La personne choisie valide ou rejette comme un N+1 ; la fiche indique « validateur choisi par le demandeur ».

Dans le code :

- `Demande::__construct()` ne recopie le N+1 que s'il existe ; `getValidateur()` renvoie la personne choisie, ou rien tant qu'aucun choix n'est fait (sans faire planter la page).
- `DemandeController::formulaire()` exige un choix dans la liste quand `getN1()` est vide.
- `Circuit::estActeurAttendu()` accepte le validateur enregistré sur la FED quand le demandeur n'a pas de N+1 :

```php
'attente_n1' => $u === $d->n1 && ($d->estValideeParRemplacant() || $d->demandeur->getN1() === null || $u === $d->demandeur->getN1()),
```


**Corrections, retours, changement de responsable**

- Après un rejet, la FED corrigée garde le remplaçant choisi (modifiable avant de la renvoyer).
- Si le RAL/HF retourne la FED « au N+1 », elle revient chez la personne qui l'avait validée, donc le remplaçant.
- Si l'administrateur change le responsable du département pendant ce temps, une FED confiée à un remplaçant **n'est pas** réattribuée : le choix du demandeur est respecté.

---

## 2. La base de données

```php
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207125332 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'FED validée par un remplaçant : N+1 habituel absent';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande ADD n1_absent_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE demande ADD CONSTRAINT FK_2694D7A51C7DB4DB FOREIGN KEY (n1_absent_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_2694D7A51C7DB4DB ON demande (n1_absent_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande DROP FOREIGN KEY FK_2694D7A51C7DB4DB');
        $this->addSql('DROP INDEX IDX_2694D7A51C7DB4DB ON demande');
        $this->addSql('ALTER TABLE demande DROP n1_absent_id');
    }
}
```


Une colonne `n1_absent_id` dans `demande` : le N+1 habituel **absent**, vide si personne n'a été remplacé. La colonne `n1_id` contient toujours la personne qui **doit valider** (le N+1 ou son remplaçant) : le reste de l'application, qui lit `n1`, n'a donc presque pas changé.

```php
    public Utilisateur $n1;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Utilisateur $n1Absent = null;
```


```php
    public function estValideeParRemplacant(): bool
    {
        return $this->n1Absent !== null;
    }
```


---

## 3. La liste des remplaçants possibles

```php
    /** @return Utilisateur[] */
    public function findRemplacantsPossibles(Utilisateur $demandeur): array
    {
        $exclus = array_filter([$demandeur->getId(), $demandeur->getN1()?->getId()]);

        return $this->createQueryBuilder('u')
            ->where('u.actif = true')
            ->andWhere('u.id NOT IN (:exclus)')
            ->setParameter('exclus', $exclus)
            ->orderBy('u.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }
```


Une requête « QueryBuilder » qui se lit comme une phrase : les utilisateurs actifs, sauf le demandeur et son N+1, triés par nom (aucun filtre sur le rôle). `array_filter` retire une valeur vide (si le demandeur n'avait pas de N+1). C'est **cette** liste que le serveur utilise pour accepter ou refuser le choix.

```php
    /** @return Utilisateur[] */
    public function findSansDroitDeRemplacement(Utilisateur $demandeur): array
    {
        $remplacants = array_map(fn (Utilisateur $u) => $u->getId(), $this->findRemplacantsPossibles($demandeur));
        $exclus = array_filter(array_merge($remplacants, [$demandeur->getN1()?->getId()]));

        return $this->createQueryBuilder('u')
            ->where('u.actif = true')
            ->andWhere('u.id NOT IN (:exclus)')
            ->setParameter('exclus', $exclus ?: [0])
            ->orderBy('u.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }
```


La seconde requête donne les comptes actifs qui ne sont **pas** dans la première liste (en pratique : le demandeur lui-même) : ils sont seulement affichés, en gris.

---

## 4. Le formulaire

### La liste dans la FED (`templates/demande/formulaire.html.twig`, extrait)

```twig
                    <h3>Signature Manager</h3>
                    <div class="sign-box">Réservée au validateur : <span data-nom-validateur>{{ d.validateur ? d.validateur.nomComplet : (moi.n1 ? moi.n1.nomComplet : 'à choisir') }}</span></div>
                    <label for="validateur" class="petit muted">Validateur de la FED</label>
                    <input type="search" class="input" id="rechercheValidateur" placeholder="Rechercher un remplaçant : nom, fonction, département…" autocomplete="off" aria-label="Rechercher un remplaçant">
                    <span class="aide" id="resultatRecherche" aria-live="polite"></span>
                    <select class="input" id="validateur" name="validateur">
                        {% if moi.n1 %}
                            <option value="" data-nom="{{ moi.n1.nomComplet }}">{{ moi.n1.nomComplet }} – mon N+1 (par défaut)</option>
                        {% else %}
                            <option value="" data-nom="à choisir">— Choisissez le validateur de votre FED —</option>
                        {% endif %}
                        <optgroup label="{{ moi.n1 ? 'En cas d\'absence de mon N+1 : remplaçant' : 'Validateur de ma FED' }}">
                            {% for r in remplacants %}
                                <option value="{{ r.id }}" data-nom="{{ r.nomComplet }}" {{ d.validateur == r and d.validateur != moi.n1 ? 'selected' }}>{{ r.nomComplet }} – {{ r.fonction }} ({{ r.departement }})</option>
                            {% endfor %}
                        </optgroup>
                        <optgroup label="Non sélectionnable">
                            {% for a in autresUtilisateurs %}
                                <option disabled>{{ a.nomComplet }} – {{ a.roleLibelle }} ({{ a.departement }}){{ a == moi ? ' (vous : on ne valide pas sa propre FED)' }}</option>
                            {% endfor %}
                        </optgroup>
                    </select>
                    <span class="aide">{{ moi.n1 ? 'Ne changez que si votre N+1 est absent : il sera prévenu que la FED est validée par son remplaçant.' : 'Obligatoire : vous n\'avez pas de N+1 (vous êtes en haut de la hiérarchie, ou votre département n\'a pas encore de chef).' }}</span>
                    {% if erreurs.validateur is defined %}<span class="erreur">{{ erreurs.validateur }}</span>{% endif %}
```


- La première option a une valeur **vide** (`value=""`) : c'est le N+1 par défaut.
- `<optgroup>` affiche les petits titres gris au-dessus de chaque groupe.
- `<option disabled>` : l'attribut `disabled` rend la ligne **grise et impossible à choisir**. Même si quelqu'un l'activait en trafiquant la page, le serveur refuserait la valeur (elle n'est pas dans la liste des remplaçants).
- `data-nom` garde le nom de chaque personne pour le JavaScript.

### Le JavaScript (`public/js/fed.js`, extrait)

```javascript
    const validateur = document.getElementById('validateur');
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
```


Ce qu'il fait exactement : quand on change de validateur, il recopie son nom dans la case « Signature Manager » et dans la phrase en haut de page (« la fiche sera transmise à … »). C'est **seulement de l'affichage**.

### Le contrôleur (`src/Controller/DemandeController.php`, extrait de `formulaire()`)

```php
            $demande->n1Absent = null;
            if ($utilisateur->getN1() !== null) {
                $demande->n1 = $utilisateur->getN1();
            }
            if ($champ('validateur') !== '') {
                $choisi = array_filter($remplacants, fn (Utilisateur $r) => (string) $r->getId() === $champ('validateur'));
                if (!$choisi) {
                    $erreurs['validateur'] = 'Choisissez un validateur dans la liste.';
                } else {
                    $demande->n1 = reset($choisi);
                    $demande->n1Absent = $utilisateur->getN1();
                }
            } elseif ($utilisateur->getN1() === null) {
                $erreurs['validateur'] = "Vous n'avez pas de N+1 : choisissez la personne qui validera votre FED.";
            }
```


- Par défaut : `n1` = le N+1, `n1Absent` = vide. Sans N+1, un choix dans la liste est obligatoire.
- Si un remplaçant est choisi, le serveur vérifie qu'il est **dans la liste autorisée** (`array_filter` sur `$remplacants`). Une valeur trafiquée dans le navigateur (par exemple l'identifiant d'un simple demandeur) est refusée : « Choisissez un validateur dans la liste. » (testé).
- Sinon : `n1` = le remplaçant, `n1Absent` = le N+1 habituel.

---

## 5. Les règles du circuit (`src/Service/Circuit.php`)

**Qui peut valider ?**

```php
'attente_n1' => $u === $d->n1 && ($d->estValideeParRemplacant() || $d->demandeur->getN1() === null || $u === $d->demandeur->getN1()),
```


Avant, il fallait être le N+1 enregistré **et** le N+1 actuel du demandeur. Maintenant, si la FED a été confiée à un remplaçant, être le validateur enregistré suffit.

**Qui peut voir ?** Le N+1 absent est ajouté à `peutVoir()` (`$u === $d->n1Absent`) : il peut ouvrir la FED depuis sa notification.

**Envoi de la FED** (dans `soumettre()`) :

```php
        if ($d->estValideeParRemplacant()) {
            $this->noter($d, $demandeur, sprintf('Validation confiée à %s en remplacement de %s (absent)', $d->n1->getNomComplet(), $d->n1Absent->getNomComplet()));
            $this->notificateur->notifier($d->n1, $d, sprintf('%s vous a transmis la FED %s à valider, en remplacement de %s (absent).', $demandeur->getNomComplet(), $d->reference, $d->n1Absent->getNomComplet()));
            $this->notificateur->notifier($d->n1Absent, $d, sprintf('Pendant votre absence, la FED %s de %s est validée par %s.', $d->reference, $demandeur->getNomComplet(), $d->n1->getNomComplet()));
        } else {
            $this->notificateur->notifier($d->n1, $d, sprintf('%s vous a transmis la FED %s à valider.', $demandeur->getNomComplet(), $d->reference));
        }
```


Une ligne d'historique « Validation confiée à … en remplacement de … (absent) », une notification au remplaçant et une notification d'information au N+1 absent.

La validation (`validerN1()`) écrit « Validée par … en remplacement de … » dans l'historique, et `reattribuerN1()` ignore les FED confiées à un remplaçant.

---

## 6. L'affichage

- **Fiche de la demande** (`_fed.html.twig`) : sous la signature du manager, « En remplacement de … (N+1 absent) » ; pour le remplaçant, le titre « Votre validation (en remplacement de …) ».
- **Bandeau** (`detail.html.twig`) : « Transmise à Nadia CISSÉ, en remplacement de Serge KOUADIO (absent), pour validation. »
- **PDF** (`pdf/fed.html.twig`) : la même mention sous la case « Signature Manager ».

---

## 7. Données de démonstration

Nouvelle demande **FED-2026-0007** : Aïcha Traoré (CREDIT) commande des cartouches d'encre ; son N+1 Adama Sanogo est en congé, la validation est confiée à **Aminata Koné** (`aminata.kone@cofina-demo.com` / `demo2026`).

---

## 8. Ce qui a été testé

- La liste contient les 17 comptes actifs : « Serge KOUADIO – mon N+1 (par défaut) », 15 remplaçants sélectionnables (demandeurs et administrateurs compris), puis Awa elle-même en gris.
- Awa confie sa FED à Fatou (simple demandeuse) : Fatou la voit dans « À traiter » et la valide.
- Choisir Nadia met à jour la case « Signature Manager » et la phrase du haut.
- Une valeur trafiquée est refusée.
- Envoi : « transmise à Nadia CISSÉ pour validation (en remplacement de Serge KOUADIO) ».
- Serge reçoit la notification, peut ouvrir la FED mais n'a pas de bouton « Valider ».
- Nadia la voit dans « À traiter », la valide : signature et mention « En remplacement de Serge KOUADIO » dans la fiche, l'historique et le PDF.
- Aminata valide la FED de démonstration FED-2026-0007.
- Les parcours précédents fonctionnent toujours.
