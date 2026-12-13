# Étape 4 expliquée : le circuit complet des demandes

Cette étape rend l'application **prête à l'emploi** : un collaborateur remplit sa FED, elle passe par le N+1, le RAL/HF et le CFO, puis suit soit le chemin **menue dépense**, soit le chemin **bon de commande**, jusqu'à l'achat par Facilities et la clôture.

Comme pour les étapes précédentes, chaque fichier est donné **en entier**, puis expliqué juste en dessous.

> Mise à jour : le N+1 est désormais le **responsable du département**. Le code ci-dessous est à jour ; le détail de ce changement est expliqué dans `07-departements-et-n1-expliques.md`.

---

## 0. Vue d'ensemble

### Le circuit, en mots simples

```
Demandeur remplit et signe la FED
        │
        ▼
N+1 (responsable du département) ── valide (1 clic = signature) ──┐      ou rejette (motif) → le demandeur corrige et renvoie
        ▼                                                │
RAL/HF ── valide (réserve facultative) ou retourne au N+1
        ▼
CFO ── choisit la pro-forma, fixe le montant ── ou retourne au RAL/HF
        │
        ├── montant ≤ 250 000 et « menue dépense »
        │       RAL/HF signe la fiche → Direction Centrale signe → DG signe si ≥ 150 001
        │       → Facilities achète sous 72 h → Comptabilité vise → clôturée
        │
        └── sinon : bon de commande
                Comptabilité établit et délivre le BC → Facilities achète sous 72 h → clôturée
```

### Les statuts (colonne `statut` de la table `demande`)

| Code | Signification | Qui doit agir |
|---|---|---|
| `attente_n1` | En attente du N+1 | Le N+1 du demandeur |
| `attente_raf` | En attente du RAL/HF | Rôle RAF |
| `attente_cfo` | En attente du CFO | Rôle CFO |
| `md_raf`, `md_dc`, `md_dg` | Fiche de menues dépenses à signer | RAF, CFO (Direction Centrale), DG |
| `md_achat`, `bc_achat` | Achat à effectuer sous 72 h | Un membre de Facilities |
| `md_compta` | Fiche à viser | Comptabilité |
| `bc_compta` | Bon de commande à établir | Comptabilité |
| `cloturee` | Terminée | — |
| `rejetee` | Rejetée, à corriger | Le demandeur |

### Les fichiers ajoutés

| Rôle | Fichiers |
|---|---|
| Tables (entités) | `Demande`, `Visa`, `Historique`, `Notification`, `JournalAudit` |
| Requêtes | Les `Repository` correspondants |
| Règles métier | `Service/Circuit.php` (le cœur), `Notificateur`, `Journal`, `Fichiers`, `MontantEnLettres`, `PdfFed` |
| Pages | `DemandeController`, `NotificationController`, `AdministrationController`, `UtilisateurController` (modification), `AccueilController` |
| Affichage | `templates/demande/*`, `templates/pdf/fed.html.twig`, `templates/admin/*`, `templates/notification/*` |
| JavaScript | `public/js/fed.js`, `public/js/demande.js` |
| Divers | Commande `app:creer-admin`, `AuditConnexionSubscriber`, extension Twig `AppExtension` |

### Un choix à connaître : les propriétés publiques

Dans `Utilisateur` (étapes précédentes), chaque propriété est `private` avec un `getNom()` et un `setNom()`. La demande compte **plus de 50 champs** : écrire 100 méthodes qui ne font que lire et écrire aurait rendu le fichier illisible. Les nouvelles entités utilisent donc des **propriétés publiques** :

```php
$demande->objet = 'Achat de papier';   // au lieu de $demande->setObjet('Achat de papier')
echo $demande->objet;                  // au lieu de $demande->getObjet()
```

Doctrine les gère exactement de la même façon. Twig aussi : `{{ d.objet }}` fonctionne dans les deux cas. Les **règles** (qui a le droit de modifier quoi) ne sont pas dans l'entité : elles sont toutes dans le service `Circuit`. Personne ne modifie une demande sans passer par lui.

---

## 1. La base de données

### La migration

```php
<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201211948 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Circuit des demandes : tables demande, visa, historique, notification, journal_audit et case Facilities';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE demande (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(20) NOT NULL, type VARCHAR(10) NOT NULL, statut VARCHAR(20) NOT NULL, version SMALLINT NOT NULL, cree_le DATETIME NOT NULL, objet VARCHAR(255) NOT NULL, precisions LONGTEXT DEFAULT NULL, proforma_jointe TINYINT NOT NULL, fichier_proforma VARCHAR(255) DEFAULT NULL, montant_estime INT NOT NULL, tranche SMALLINT NOT NULL, proformas JSON NOT NULL, numero_compte_md VARCHAR(20) DEFAULT NULL, reserve_raf LONGTEXT DEFAULT NULL, date_raf DATETIME DEFAULT NULL, proforma_retenue SMALLINT DEFAULT NULL, montant_valide INT DEFAULT NULL, montant_lettres VARCHAR(255) DEFAULT NULL, reserve_cfo LONGTEXT DEFAULT NULL, date_cfo DATETIME DEFAULT NULL, compta_numero VARCHAR(10) DEFAULT NULL, budget_previsionnel INT DEFAULT NULL, realisation_mensuelle INT DEFAULT NULL, imputation VARCHAR(255) DEFAULT NULL, designation VARCHAR(255) DEFAULT NULL, pieces_justificatives JSON NOT NULL, bc_numero VARCHAR(20) DEFAULT NULL, bc_fournisseur VARCHAR(150) DEFAULT NULL, bc_adresse VARCHAR(255) DEFAULT NULL, bc_reference VARCHAR(100) DEFAULT NULL, bc_telephone VARCHAR(30) DEFAULT NULL, bc_email VARCHAR(180) DEFAULT NULL, bc_lignes JSON NOT NULL, bc_total INT DEFAULT NULL, bc_conditions VARCHAR(100) DEFAULT NULL, debut_achat DATETIME DEFAULT NULL, achat_fournisseur VARCHAR(150) DEFAULT NULL, achat_montant INT DEFAULT NULL, achat_facture VARCHAR(255) DEFAULT NULL, achat_commentaire LONGTEXT DEFAULT NULL, date_achat DATETIME DEFAULT NULL, motif_rejet LONGTEXT DEFAULT NULL, demandeur_id INT NOT NULL, n1_id INT NOT NULL, rejete_par_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_2694D7A5AEA34913 (reference), INDEX IDX_2694D7A595A6EE59 (demandeur_id), INDEX IDX_2694D7A531B7BDD7 (n1_id), INDEX IDX_2694D7A5F707178C (rejete_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE historique (id INT AUTO_INCREMENT NOT NULL, action VARCHAR(255) NOT NULL, commentaire LONGTEXT DEFAULT NULL, le DATETIME NOT NULL, demande_id INT NOT NULL, auteur_id INT NOT NULL, INDEX IDX_EDBFD5EC80E95E18 (demande_id), INDEX IDX_EDBFD5EC60BB6FE6 (auteur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE journal_audit (id INT AUTO_INCREMENT NOT NULL, utilisateur VARCHAR(180) NOT NULL, action VARCHAR(255) NOT NULL, cible VARCHAR(50) NOT NULL, ip VARCHAR(45) NOT NULL, le DATETIME NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE notification (id INT AUTO_INCREMENT NOT NULL, message VARCHAR(255) NOT NULL, lue TINYINT NOT NULL, le DATETIME NOT NULL, destinataire_id INT NOT NULL, demande_id INT DEFAULT NULL, INDEX IDX_BF5476CAA4F84F6E (destinataire_id), INDEX IDX_BF5476CA80E95E18 (demande_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE visa (id INT AUTO_INCREMENT NOT NULL, niveau VARCHAR(20) NOT NULL, signe_le DATETIME NOT NULL, reprise TINYINT NOT NULL, empreinte VARCHAR(64) NOT NULL, demande_id INT NOT NULL, signataire_id INT NOT NULL, UNIQUE INDEX UNIQ_16B1AB0880E95E184BDFF36B (demande_id, niveau), INDEX IDX_16B1AB0880E95E18 (demande_id), INDEX IDX_16B1AB087CA20CDB (signataire_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE demande ADD CONSTRAINT FK_2694D7A595A6EE59 FOREIGN KEY (demandeur_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE demande ADD CONSTRAINT FK_2694D7A531B7BDD7 FOREIGN KEY (n1_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE demande ADD CONSTRAINT FK_2694D7A5F707178C FOREIGN KEY (rejete_par_id) REFERENCES utilisateur (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE historique ADD CONSTRAINT FK_EDBFD5EC80E95E18 FOREIGN KEY (demande_id) REFERENCES demande (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE historique ADD CONSTRAINT FK_EDBFD5EC60BB6FE6 FOREIGN KEY (auteur_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CAA4F84F6E FOREIGN KEY (destinataire_id) REFERENCES utilisateur (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CA80E95E18 FOREIGN KEY (demande_id) REFERENCES demande (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE visa ADD CONSTRAINT FK_16B1AB0880E95E18 FOREIGN KEY (demande_id) REFERENCES demande (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE visa ADD CONSTRAINT FK_16B1AB087CA20CDB FOREIGN KEY (signataire_id) REFERENCES utilisateur (id)');
        $this->addSql('ALTER TABLE utilisateur ADD facilities TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE demande DROP FOREIGN KEY FK_2694D7A595A6EE59');
        $this->addSql('ALTER TABLE demande DROP FOREIGN KEY FK_2694D7A531B7BDD7');
        $this->addSql('ALTER TABLE demande DROP FOREIGN KEY FK_2694D7A5F707178C');
        $this->addSql('ALTER TABLE historique DROP FOREIGN KEY FK_EDBFD5EC80E95E18');
        $this->addSql('ALTER TABLE historique DROP FOREIGN KEY FK_EDBFD5EC60BB6FE6');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CAA4F84F6E');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CA80E95E18');
        $this->addSql('ALTER TABLE visa DROP FOREIGN KEY FK_16B1AB0880E95E18');
        $this->addSql('ALTER TABLE visa DROP FOREIGN KEY FK_16B1AB087CA20CDB');
        $this->addSql('DROP TABLE demande');
        $this->addSql('DROP TABLE historique');
        $this->addSql('DROP TABLE journal_audit');
        $this->addSql('DROP TABLE notification');
        $this->addSql('DROP TABLE visa');
        $this->addSql('ALTER TABLE utilisateur DROP facilities');
    }
}
```


**Ce qu'elle fait**

- Crée 5 tables : `demande`, `visa`, `historique`, `notification`, `journal_audit`.
- Ajoute la colonne `facilities` (0 ou 1) à `utilisateur`, avec la valeur **0 par défaut** : les utilisateurs déjà présents ne sont pas abîmés, l'administrateur coche ensuite la case pour les membres de Facilities.
- `ON DELETE CASCADE` sur `visa`, `historique`, `notification` : si une demande est supprimée, ses signatures, son historique et ses notifications partent avec elle (sinon MySQL refuserait la suppression).
- `UNIQUE INDEX (demande_id, niveau)` sur `visa` : **impossible** d'avoir deux signatures du même niveau sur une même demande. C'est la base de données elle-même qui le garantit, même en cas de bug.

### L'entité `Demande`

```php
<?php

namespace App\Entity;

use App\Repository\DemandeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DemandeRepository::class)]
class Demande
{
    public const MENUE = 'menue';
    public const BON_COMMANDE = 'bc';

    public const PLAFOND_MENUE = 250000;
    public const SEUIL_DG = 150001;
    public const DELAI_ACHAT_HEURES = 72;

    public const TRANCHES = ['<50.000', '>50.000>100.000', '>100.000>1.500.000', '<1.500.000'];

    public const STATUTS = [
        'attente_n1' => ['En attente N+1', 'b-warning'],
        'attente_raf' => ['En attente RAL/HF', 'b-info'],
        'attente_cfo' => ['En attente CFO', 'b-info'],
        'md_raf' => ['Menue dépense · RAL/HF', 'b-warning'],
        'md_dc' => ['Menue dépense · Direction Centrale', 'b-warning'],
        'md_dg' => ['Menue dépense · DG', 'b-warning'],
        'md_achat' => ['Achat · Facilities', 'b-info'],
        'md_compta' => ['Menue dépense · Comptabilité', 'b-info'],
        'bc_compta' => ['Bon de commande · Comptabilité', 'b-info'],
        'bc_achat' => ['Achat · Facilities', 'b-info'],
        'cloturee' => ['Clôturée', 'b-success'],
        'rejetee' => ['Rejetée', 'b-danger'],
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    public string $reference;

    #[ORM\Column(length: 10)]
    public string $type = self::BON_COMMANDE;

    #[ORM\Column(length: 20)]
    public string $statut = 'attente_n1';

    #[ORM\Column(type: Types::SMALLINT)]
    public int $version = 1;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Utilisateur $demandeur;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Utilisateur $n1;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Utilisateur $n1Absent = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $creeLe;

    #[ORM\Column(length: 255)]
    public string $objet = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $precisions = null;

    #[ORM\Column]
    public bool $proformaJointe = false;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $fichierProforma = null;

    #[ORM\Column]
    public int $montantEstime = 0;

    #[ORM\Column(type: Types::SMALLINT)]
    public int $tranche = 0;

    #[ORM\Column(type: Types::JSON)]
    public array $proformas = [];

    #[ORM\Column(length: 20, nullable: true)]
    public ?string $numeroCompteMd = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $reserveRaf = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $dateRaf = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public ?int $proformaRetenue = null;

    #[ORM\Column(nullable: true)]
    public ?int $montantValide = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $montantLettres = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $reserveCfo = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $dateCfo = null;

    #[ORM\Column(length: 10, nullable: true)]
    public ?string $comptaNumero = null;

    #[ORM\Column(nullable: true)]
    public ?int $budgetPrevisionnel = null;

    #[ORM\Column(nullable: true)]
    public ?int $realisationMensuelle = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $imputation = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $designation = null;

    #[ORM\Column(type: Types::JSON)]
    public array $piecesJustificatives = [];

    #[ORM\Column(length: 20, nullable: true)]
    public ?string $bcNumero = null;

    #[ORM\Column(length: 150, nullable: true)]
    public ?string $bcFournisseur = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $bcAdresse = null;

    #[ORM\Column(length: 100, nullable: true)]
    public ?string $bcReference = null;

    #[ORM\Column(length: 30, nullable: true)]
    public ?string $bcTelephone = null;

    #[ORM\Column(length: 180, nullable: true)]
    public ?string $bcEmail = null;

    #[ORM\Column(type: Types::JSON)]
    public array $bcLignes = [];

    #[ORM\Column(nullable: true)]
    public ?int $bcTotal = null;

    #[ORM\Column(length: 100, nullable: true)]
    public ?string $bcConditions = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $bcDelivreLe = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Utilisateur $bcDelivrePar = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $debutAchat = null;

    #[ORM\Column(options: ['default' => false])]
    public bool $rappelAchatEnvoye = false;

    #[ORM\Column(options: ['default' => false])]
    public bool $retardAchatSignale = false;

    #[ORM\Column(length: 150, nullable: true)]
    public ?string $achatFournisseur = null;

    #[ORM\Column(nullable: true)]
    public ?int $achatMontant = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $achatFacture = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $achatCommentaire = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $dateAchat = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $motifRejet = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Utilisateur $rejetePar = null;

    public function __construct(string $reference, Utilisateur $demandeur)
    {
        $this->reference = $reference;
        $this->demandeur = $demandeur;
        if ($demandeur->getN1() !== null) {
            $this->n1 = $demandeur->getN1();
        }
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getValidateur(): ?Utilisateur
    {
        return $this->n1 ?? null;
    }

    public function estValideeParRemplacant(): bool
    {
        return $this->n1Absent !== null;
    }

    public function estMenue(): bool
    {
        return $this->type === self::MENUE;
    }

    public function getStatutLibelle(): string
    {
        return self::STATUTS[$this->statut][0];
    }

    public function getStatutClasse(): string
    {
        return self::STATUTS[$this->statut][1];
    }

    public function getTypeLibelle(): string
    {
        return $this->estMenue() ? 'Menue dépense' : 'Bon de commande';
    }

    public function getMontant(): int
    {
        return $this->montantValide ?? $this->montantEstime;
    }

    public function exigeSignatureDg(): bool
    {
        return $this->getMontant() >= self::SEUIL_DG;
    }

    public function indexMoinsDisante(): int
    {
        $meilleur = 0;
        foreach ($this->proformas as $i => $proforma) {
            if ($proforma['montant'] > 0 && $proforma['montant'] < $this->proformas[$meilleur]['montant']) {
                $meilleur = $i;
            }
        }

        return $meilleur;
    }

    public function estFinale(): bool
    {
        return $this->debutAchat !== null;
    }

    public function getEcheanceAchat(): ?\DateTimeImmutable
    {
        return $this->debutAchat?->modify('+'.self::DELAI_ACHAT_HEURES.' hours');
    }

    public function estEnRetard(): bool
    {
        $echeance = $this->getEcheanceAchat();
        if ($echeance === null) {
            return false;
        }

        return ($this->dateAchat ?? new \DateTimeImmutable()) > $echeance;
    }

    public static function trancheDe(int $montant): int
    {
        return match (true) {
            $montant < 50000 => 0,
            $montant <= 100000 => 1,
            $montant <= 1500000 => 2,
            default => 3,
        };
    }
}
```


**Explications**

- Les **constantes** en haut regroupent les règles chiffrées : plafond des menues dépenses (250 000), seuil de signature DG (150 001), délai d'achat (72 h). Pour changer une règle, on change **une seule ligne**.
- `STATUTS` associe chaque code à un libellé et une couleur de pastille (`b-warning` = orange, `b-info` = bleu…). Les pages appellent `getStatutLibelle()` et `getStatutClasse()`.
- `proformas` est une colonne **JSON** : les 3 pro-formas (`fournisseur`, `reference`, `montant`) sont rangées dans une seule colonne, sous forme de liste. C'est plus simple qu'une table à part pour 3 lignes fixes. Même chose pour `bcLignes` (lignes du bon de commande) et `piecesJustificatives`.
- Le constructeur reçoit la référence et le demandeur, et recopie le **N+1 du moment** : si le N+1 change plus tard, la demande garde celui qui était responsable.
- `getMontant()` : le montant validé par le CFO s'il existe, sinon le montant estimé.
- `indexMoinsDisante()` : parcourt les pro-formas et renvoie la position de la moins chère (0, 1 ou 2).
- `estFinale()` : la FED est « finale » dès que l'achat peut commencer (`debutAchat` rempli). C'est ce qui réserve le PDF final à Facilities.
- `getEcheanceAchat()` / `estEnRetard()` : début + 72 h, comparé à maintenant (ou à la date d'achat si l'achat est fait).
- `trancheDe()` : la case cochée dans « Montant achat » de la FED.

### L'entité `Visa` : une signature

```php
<?php

namespace App\Entity;

use App\Repository\VisaRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: VisaRepository::class)]
#[ORM\UniqueConstraint(columns: ['demande_id', 'niveau'])]
class Visa
{
    public const NIVEAUX = [
        'demandeur' => 'FED · partie Demandeur',
        'n1' => 'FED · validation N+1',
        'raf' => 'FED · validation (1) RAL/HF',
        'cfo' => 'FED · validation (2) CFO',
        'md_raf' => 'Menue dépense · RAL/HF',
        'md_dc' => 'Menue dépense · Direction Centrale',
        'md_dg' => 'Menue dépense · Direction Générale',
        'achat' => 'Achat · Facilities',
        'compta' => 'Menue dépense · visa Comptabilité',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Demande $demande;

    #[ORM\Column(length: 20)]
    public string $niveau;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Utilisateur $signataire;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $signeLe;

    #[ORM\Column]
    public bool $reprise = false;

    #[ORM\Column(length: 64)]
    public string $empreinte = '';

    public function __construct(Demande $demande, string $niveau, Utilisateur $signataire, bool $reprise = false)
    {
        $this->demande = $demande;
        $this->niveau = $niveau;
        $this->signataire = $signataire;
        $this->reprise = $reprise;
        $this->signeLe = new \DateTimeImmutable();
    }

    public function getNiveauLibelle(): string
    {
        return self::NIVEAUX[$this->niveau];
    }
}
```


Un **visa** = « telle personne a signé tel niveau de telle demande, à telle date ». La signature dessinée n'est pas recopiée : on affiche l'image de **référence** de la personne (enregistrée et chiffrée à l'étape 3).

- `reprise` vaut `true` quand la signature a été apposée **automatiquement** (voir « reprise des signatures » plus bas).
- `empreinte` : un code SHA-256 de 64 caractères calculé au moment de la signature à partir de ce qui a été signé. S'il ne correspond plus, la page affiche « Modifié après signature ! ».

### Les entités `Historique`, `Notification`, `JournalAudit`

```php
<?php

namespace App\Entity;

use App\Repository\HistoriqueRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: HistoriqueRepository::class)]
class Historique
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Demande $demande;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public Utilisateur $auteur;

    #[ORM\Column(length: 255)]
    public string $action;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $commentaire;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $le;

    public function __construct(Demande $demande, Utilisateur $auteur, string $action, ?string $commentaire = null)
    {
        $this->demande = $demande;
        $this->auteur = $auteur;
        $this->action = $action;
        $this->commentaire = $commentaire;
        $this->le = new \DateTimeImmutable();
    }
}
```

```php
<?php

namespace App\Entity;

use App\Repository\NotificationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: NotificationRepository::class)]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Utilisateur $destinataire;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public ?Demande $demande;

    #[ORM\Column(length: 255)]
    public string $message;

    #[ORM\Column]
    public bool $lue = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $le;

    public function __construct(Utilisateur $destinataire, ?Demande $demande, string $message)
    {
        $this->destinataire = $destinataire;
        $this->demande = $demande;
        $this->message = $message;
        $this->le = new \DateTimeImmutable();
    }
}
```

```php
<?php

namespace App\Entity;

use App\Repository\JournalAuditRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: JournalAuditRepository::class)]
class JournalAudit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 180)]
    public string $utilisateur;

    #[ORM\Column(length: 255)]
    public string $action;

    #[ORM\Column(length: 50)]
    public string $cible;

    #[ORM\Column(length: 45)]
    public string $ip;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $le;

    public function __construct(string $utilisateur, string $action, string $cible, string $ip)
    {
        $this->utilisateur = $utilisateur;
        $this->action = $action;
        $this->cible = $cible;
        $this->ip = $ip;
        $this->le = new \DateTimeImmutable();
    }
}
```


- **Historique** : la frise affichée à droite d'une demande (« Validée par le N+1 », « Retournée au RAL/HF » + motif…).
- **Notification** : un message pour une personne, lu ou non lu. Le compteur rouge de la barre du haut compte les non lues.
- **JournalAudit** : le registre de sécurité réservé à l'administrateur (connexions, échecs, validations, téléchargements de PDF…). L'utilisateur y est stocké **en texte** (son e-mail) : même si le compte est supprimé un jour, la trace reste lisible.

### Les repositories (requêtes)

```php
<?php

namespace App\Repository;

use App\Entity\Demande;
use App\Entity\Utilisateur;
use App\Service\Circuit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Demande> */
class DemandeRepository extends ServiceEntityRepository
{
    public const PAR_PAGE = 25;

    private const STATUTS_PAR_ROLE = [
        'ROLE_RAF' => ['attente_raf', 'md_raf'],
        'ROLE_CFO' => ['attente_cfo', 'md_dc'],
        'ROLE_DG' => ['md_dg'],
        'ROLE_COMPTA' => ['md_compta', 'bc_compta'],
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Demande::class);
    }

    public function prochaineReference(): string
    {
        return sprintf('FED-%s-%04d', date('Y'), $this->compterCommencantPar('reference', 'FED-'.date('Y').'-') + 1);
    }

    public function prochainNumeroBc(): string
    {
        return sprintf('BC-%s-%04d', date('Y'), $this->compterCommencantPar('bcNumero', 'BC-'.date('Y').'-') + 1);
    }

    public function prochainNumeroCompta(): string
    {
        $nombre = (int) $this->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->where('d.comptaNumero IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();

        return sprintf('%04d', $nombre + 1);
    }

    public function requeteVisibles(Utilisateur $moi, array $filtres = []): QueryBuilder
    {
        $requete = $this->createQueryBuilder('d')
            ->innerJoin('d.demandeur', 'dem')->addSelect('dem')
            ->innerJoin('dem.departement', 'dep')
            ->orderBy('d.creeLe', 'DESC')->addOrderBy('d.id', 'DESC');

        if (!in_array($moi->getRole(), Circuit::ROLES_QUI_VOIENT_TOUT, true)) {
            $condition = 'd.demandeur = :moi OR d.n1 = :moi OR d.n1Absent = :moi'
                .' OR EXISTS (SELECT v.id FROM App\\Entity\\Visa v WHERE v.demande = d AND v.signataire = :moi)';
            if ($moi->isFacilities()) {
                $condition .= ' OR d.debutAchat IS NOT NULL';
            }
            $requete->andWhere($condition)->setParameter('moi', $moi);
        }

        if (($filtres['q'] ?? '') !== '') {
            $requete->andWhere('d.reference LIKE :q OR d.objet LIKE :q OR dem.nom LIKE :q OR dem.prenom LIKE :q')
                ->setParameter('q', '%'.$filtres['q'].'%');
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
        if (preg_match('/^\\d{4}-\\d{2}$/', $filtres['mois'] ?? '')) {
            $debut = new \DateTimeImmutable($filtres['mois'].'-01 00:00:00');
            $requete->andWhere('d.creeLe >= :debut AND d.creeLe < :fin')
                ->setParameter('debut', $debut)
                ->setParameter('fin', $debut->modify('+1 month'));
        }

        return $requete;
    }

    public function pageVisibles(Utilisateur $moi, array $filtres, int $page): Paginator
    {
        $requete = $this->requeteVisibles($moi, $filtres)
            ->setFirstResult((max(1, $page) - 1) * self::PAR_PAGE)
            ->setMaxResults(self::PAR_PAGE);

        return new Paginator($requete, false);
    }

    public function compter(QueryBuilder $requete): int
    {
        return (int) (clone $requete)->select('COUNT(d.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
    }

    public function sommeMontantValide(QueryBuilder $requete): int
    {
        return (int) (clone $requete)->select('COALESCE(SUM(d.montantValide), 0)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
    }

    /** @return Demande[] les demandes qui pourraient attendre cette personne (à confirmer avec Circuit::estActeurAttendu) */
    public function findCandidatesATraiter(Utilisateur $moi): array
    {
        $statuts = self::STATUTS_PAR_ROLE[$moi->getRole()] ?? [];
        if ($moi->isFacilities()) {
            $statuts = array_merge($statuts, ['md_achat', 'bc_achat']);
        }

        $requete = $this->createQueryBuilder('d')
            ->innerJoin('d.demandeur', 'dem')->addSelect('dem')
            ->where("d.statut = 'attente_n1' AND d.n1 = :moi")
            ->setParameter('moi', $moi)
            ->orderBy('d.creeLe', 'DESC');
        if ($statuts) {
            $requete->orWhere('d.statut IN (:statuts)')->setParameter('statuts', $statuts);
        }

        return $requete->getQuery()->getResult();
    }

    private function compterCommencantPar(string $champ, string $debut): int
    {
        return (int) $this->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->where("d.$champ LIKE :debut")
            ->setParameter('debut', $debut.'%')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
```


- `prochaineReference()` compte les demandes dont la référence commence par `FED-2026-` et ajoute 1 → `FED-2026-0007`. `%04d` complète avec des zéros.
- `prochainNumeroBc()` fait la même chose pour `BC-2026-0001`, et `prochainNumeroCompta()` pour le numéro d'ordre de la Comptabilité (`0001`, `0002`…).

```php
<?php

namespace App\Repository;

use App\Entity\Demande;
use App\Entity\Notification;
use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Notification> */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    public function compterNonLues(Utilisateur $utilisateur): int
    {
        return $this->count(['destinataire' => $utilisateur, 'lue' => false]);
    }

    public function marquerLues(Utilisateur $utilisateur, ?Demande $demande = null): void
    {
        $requete = $this->createQueryBuilder('n')
            ->update()
            ->set('n.lue', 'true')
            ->where('n.destinataire = :utilisateur')
            ->setParameter('utilisateur', $utilisateur);
        if ($demande !== null) {
            $requete->andWhere('n.demande = :demande')->setParameter('demande', $demande);
        }
        $requete->getQuery()->execute();
    }
}
```


`marquerLues()` exécute **une seule** requête SQL `UPDATE … SET lue = 1` au lieu de charger les notifications une par une. Si on lui passe une demande, seules les notifications de cette demande sont marquées (c'est ce qui se passe quand on ouvre la demande).

```php
    public function findUnParRole(string $role): ?Utilisateur
    {
        return $this->findOneBy(['role' => $role, 'actif' => true], ['nom' => 'ASC']);
    }
```


Renvoie le premier utilisateur actif ayant un rôle donné : sert à afficher le nom du RAL/HF, du CFO et du DG dans les cases « Nom-Prénom » de la FED.

---

## 2. Le cœur : le service `Circuit`

```php
<?php

namespace App\Service;

use App\Entity\Demande;
use App\Entity\Historique;
use App\Entity\Utilisateur;
use App\Entity\Visa;
use App\Repository\DemandeRepository;
use App\Repository\VisaRepository;
use Doctrine\ORM\EntityManagerInterface;

class Circuit
{
    public const ROLES_QUI_VOIENT_TOUT = ['ROLE_ADMIN', 'ROLE_RAF', 'ROLE_CFO', 'ROLE_DG', 'ROLE_COMPTA'];
    private const ETAPES_SANS_SAISIE = ['attente_raf', 'attente_cfo', 'md_raf', 'md_dc', 'md_dg'];

    public function __construct(
        private EntityManagerInterface $em,
        private VisaRepository $visas,
        private DemandeRepository $demandes,
        private Notificateur $notificateur,
        private MontantEnLettres $lettres,
    ) {
    }

    public function estActeurAttendu(Demande $d, Utilisateur $u): bool
    {
        if ($u === $d->demandeur || !$u->isActif()) {
            return false;
        }

        return match ($d->statut) {
            'attente_n1' => $u === $d->n1 && ($d->estValideeParRemplacant() || $d->demandeur->getN1() === null || $u === $d->demandeur->getN1()),
            'attente_raf', 'md_raf' => $u->getRole() === 'ROLE_RAF',
            'attente_cfo', 'md_dc' => $u->getRole() === 'ROLE_CFO',
            'md_dg' => $u->getRole() === 'ROLE_DG',
            'md_compta', 'bc_compta' => $u->getRole() === 'ROLE_COMPTA',
            'md_achat', 'bc_achat' => $u->isFacilities(),
            default => false,
        };
    }

    public function peutVoir(Demande $d, Utilisateur $u): bool
    {
        if (in_array($u->getRole(), self::ROLES_QUI_VOIENT_TOUT, true) || $u === $d->demandeur || $u === $d->n1 || $u === $d->n1Absent) {
            return true;
        }
        if ($u->isFacilities() && $d->estFinale()) {
            return true;
        }

        return $this->visas->count(['demande' => $d, 'signataire' => $u]) > 0;
    }

    public function peutTirerPdf(Demande $d, Utilisateur $u): bool
    {
        if (!$d->estFinale()) {
            return $this->peutVoir($d, $u);
        }

        return $u->isFacilities() && $u !== $d->demandeur;
    }

    public function soumettre(Demande $d, Utilisateur $demandeur): void
    {
        $correction = $d->id !== null;
        if ($correction) {
            foreach ($this->visas->findBy(['demande' => $d]) as $visa) {
                $this->em->remove($visa);
            }
            $this->em->flush();
            $d->version++;
        }

        $d->statut = 'attente_n1';
        $d->tranche = Demande::trancheDe($d->montantEstime);
        $d->reserveRaf = $d->reserveCfo = $d->montantLettres = $d->motifRejet = null;
        $d->proformaRetenue = $d->montantValide = null;
        $d->dateRaf = $d->dateCfo = null;
        $d->rejetePar = null;

        $this->em->persist($d);
        $this->signer($d, 'demandeur', $demandeur);
        $this->noter($d, $demandeur, $correction ? sprintf('FED corrigée (version %d), signée et renvoyée au N+1', $d->version) : 'FED remplie, signée et transmise au N+1');
        if ($d->estValideeParRemplacant()) {
            $this->noter($d, $demandeur, sprintf('Validation confiée à %s en remplacement de %s (absent)', $d->n1->getNomComplet(), $d->n1Absent->getNomComplet()));
            $this->notificateur->notifier($d->n1, $d, sprintf('%s vous a transmis la FED %s à valider, en remplacement de %s (absent).', $demandeur->getNomComplet(), $d->reference, $d->n1Absent->getNomComplet()));
            $this->notificateur->notifier($d->n1Absent, $d, sprintf('Pendant votre absence, la FED %s de %s est validée par %s.', $d->reference, $demandeur->getNomComplet(), $d->n1->getNomComplet()));
        } else {
            $this->notificateur->notifier($d->n1, $d, sprintf('%s vous a transmis la FED %s à valider.', $demandeur->getNomComplet(), $d->reference));
        }
        $this->em->flush();
    }

    public function validerN1(Demande $d, Utilisateur $n1): void
    {
        $this->verifierActeur($d, $n1, 'attente_n1');
        $this->signer($d, 'n1', $n1);
        $d->statut = 'attente_raf';
        $this->noter($d, $n1, $d->estValideeParRemplacant()
            ? sprintf('Validée par %s en remplacement de %s : signature enregistrée apposée', $n1->getNomComplet(), $d->n1Absent->getNomComplet())
            : 'Validée par le N+1 : signature enregistrée apposée');
        $this->notificateur->notifier($d->demandeur, $d, sprintf('Votre FED %s a été validée par votre N+1.', $d->reference));
        $this->notificateur->notifierRole('ROLE_RAF', $d, sprintf('La FED %s attend votre validation (1).', $d->reference));
        $this->em->flush();
        $this->repriseDesSignatures($d);
    }

    public function rejeter(Demande $d, Utilisateur $u, string $motif): void
    {
        if (!in_array($d->statut, ['attente_n1', 'md_raf', 'md_dc', 'md_dg', 'md_compta'], true)) {
            throw new \LogicException('Cette demande ne peut pas être rejetée à cette étape.');
        }
        $this->verifierActeur($d, $u, $d->statut);
        $d->statut = 'rejetee';
        $d->motifRejet = $motif;
        $d->rejetePar = $u;
        $this->noter($d, $u, 'Demande rejetée', $motif);
        $this->notificateur->notifier($d->demandeur, $d, sprintf('Votre FED %s a été rejetée par %s.', $d->reference, $u->getNomComplet()));
        $this->em->flush();
    }

    public function validerRaf(Demande $d, Utilisateur $raf, ?string $reserve, bool $reprise = false): void
    {
        $this->verifierActeur($d, $raf, 'attente_raf');
        $d->reserveRaf = $reserve ?: null;
        $d->dateRaf = new \DateTimeImmutable();
        $this->signer($d, 'raf', $raf, $reprise);
        $d->statut = 'attente_cfo';
        $this->noter($d, $raf, $reprise ? 'Validation (1) RAL/HF : signature reprise automatiquement' : 'Validation (1) par le RAL/HF', $d->reserveRaf);
        $this->notificateur->notifierRole('ROLE_CFO', $d, sprintf('La FED %s attend votre validation (2).', $d->reference));
        $this->em->flush();
        $this->repriseDesSignatures($d);
    }

    public function retournerAuN1(Demande $d, Utilisateur $raf, string $motif): void
    {
        $this->verifierActeur($d, $raf, 'attente_raf');
        $this->supprimerVisa($d, 'n1');
        $d->statut = 'attente_n1';
        $this->noter($d, $raf, 'Retournée au N+1 par le RAL/HF', $motif);
        $this->notificateur->notifier($d->n1, $d, sprintf('Le RAL/HF vous a retourné la FED %s.', $d->reference));
        $this->em->flush();
    }

    public function validerCfo(Demande $d, Utilisateur $cfo, int $proforma, int $montant, ?string $reserve, bool $reprise = false): void
    {
        $this->verifierActeur($d, $cfo, 'attente_cfo');
        $d->proformaRetenue = $proforma;
        $d->montantValide = $montant;
        $d->montantLettres = $this->lettres->convertir($montant);
        $d->reserveCfo = $reserve ?: null;
        $d->dateCfo = new \DateTimeImmutable();
        $this->signer($d, 'cfo', $cfo, $reprise);
        $this->noter($d, $cfo, $reprise ? 'Validation (2) CFO : signature reprise automatiquement' : 'Validation (2) par le CFO', $d->reserveCfo);

        if ($d->estMenue() && $montant > Demande::PLAFOND_MENUE) {
            $d->type = Demande::BON_COMMANDE;
            $this->noter($d, $cfo, sprintf('Montant supérieur à %s FCFA : la demande passe en bon de commande', number_format(Demande::PLAFOND_MENUE, 0, ',', ' ')));
        }

        if ($d->estMenue()) {
            $d->statut = 'md_raf';
            $this->notificateur->notifierRole('ROLE_RAF', $d, sprintf('La fiche de menues dépenses %s attend votre signature.', $d->reference));
        } else {
            $d->statut = 'bc_compta';
            $this->notificateur->notifierRole('ROLE_COMPTA', $d, sprintf('La FED %s est validée : bon de commande à établir.', $d->reference));
        }
        $this->notificateur->notifier($d->demandeur, $d, sprintf('Votre FED %s a été validée par le CFO.', $d->reference));
        $this->em->flush();
        $this->repriseDesSignatures($d);
    }

    public function retournerAuRaf(Demande $d, Utilisateur $cfo, string $motif): void
    {
        $this->verifierActeur($d, $cfo, 'attente_cfo');
        $this->supprimerVisa($d, 'raf');
        $d->reserveRaf = null;
        $d->dateRaf = null;
        $d->statut = 'attente_raf';
        $this->noter($d, $cfo, 'Retournée au RAL/HF par le CFO', $motif);
        $this->notificateur->notifierRole('ROLE_RAF', $d, sprintf('Le CFO vous a retourné la FED %s.', $d->reference));
        $this->em->flush();
    }

    public function signerFicheMenue(Demande $d, Utilisateur $u, bool $reprise = false): void
    {
        $etape = $d->statut;
        $this->verifierActeur($d, $u, $etape);
        $this->signer($d, $etape, $u, $reprise);
        $role = ['md_raf' => 'RAL/HF', 'md_dc' => 'Direction Centrale', 'md_dg' => 'Direction Générale'][$etape];
        $this->noter($d, $u, sprintf('Fiche de menues dépenses signée (%s)%s', $role, $reprise ? ' : signature reprise automatiquement' : ''));

        if ($etape === 'md_raf') {
            $d->statut = 'md_dc';
            $this->notificateur->notifierRole('ROLE_CFO', $d, sprintf('La fiche de menues dépenses %s attend votre signature.', $d->reference));
        } elseif ($etape === 'md_dc' && $d->exigeSignatureDg()) {
            $d->statut = 'md_dg';
            $this->notificateur->notifierRole('ROLE_DG', $d, sprintf('La fiche de menues dépenses %s attend votre signature.', $d->reference));
        } else {
            $d->statut = 'md_achat';
            $d->debutAchat = new \DateTimeImmutable();
            $this->notificateur->notifierFacilities($d, sprintf('Menue dépense %s signée : achat à effectuer sous 72 h.', $d->reference));
        }
        $this->em->flush();
        $this->repriseDesSignatures($d);
    }

    public function delivrerBonDeCommande(Demande $d, Utilisateur $compta, array $donnees): void
    {
        $this->verifierActeur($d, $compta, 'bc_compta');
        $d->bcNumero = $this->demandes->prochainNumeroBc();
        $d->bcFournisseur = $donnees['fournisseur'];
        $d->bcAdresse = $donnees['adresse'];
        $d->bcReference = $donnees['reference'];
        $d->bcTelephone = $donnees['telephone'];
        $d->bcEmail = $donnees['email'];
        $d->bcLignes = $donnees['lignes'];
        $d->bcTotal = array_sum(array_map(fn (array $l) => $l['quantite'] * $l['prixUnitaire'], $donnees['lignes']));
        $d->bcConditions = $donnees['conditions'];
        $d->bcDelivreLe = new \DateTimeImmutable();
        $d->bcDelivrePar = $compta;
        $d->statut = 'bc_achat';
        $d->debutAchat = new \DateTimeImmutable();
        $this->noter($d, $compta, sprintf('Bon de commande %s établi et délivré à Facilities', $d->bcNumero));
        $this->notificateur->notifierFacilities($d, sprintf('Bon de commande %s délivré : achat à effectuer sous 72 h.', $d->bcNumero));
        $this->em->flush();
    }

    public function confirmerAchat(Demande $d, Utilisateur $facilities, string $fournisseur, int $montant, string $facture, ?string $commentaire): void
    {
        $this->verifierActeur($d, $facilities, $d->statut);
        $d->achatFournisseur = $fournisseur;
        $d->achatMontant = $montant;
        $d->achatFacture = $facture;
        $d->achatCommentaire = $commentaire ?: null;
        $d->dateAchat = new \DateTimeImmutable();
        $this->signer($d, 'achat', $facilities);
        $this->noter($d, $facilities, sprintf('Achat effectué par Facilities (%s)', $fournisseur), $d->achatCommentaire);

        if ($d->statut === 'md_achat') {
            $d->statut = 'md_compta';
            $this->notificateur->notifierRole('ROLE_COMPTA', $d, sprintf('La menue dépense %s attend votre visa.', $d->reference));
        } else {
            $d->statut = 'cloturee';
        }
        $this->notificateur->notifier($d->demandeur, $d, sprintf("L'achat de votre demande %s a été effectué.", $d->reference));
        $this->em->flush();
    }

    public function viserCompta(Demande $d, Utilisateur $compta, array $donnees): void
    {
        $this->verifierActeur($d, $compta, 'md_compta');
        $d->comptaNumero = $this->demandes->prochainNumeroCompta();
        $d->budgetPrevisionnel = $donnees['budgetPrevisionnel'];
        $d->realisationMensuelle = $donnees['realisationMensuelle'];
        $d->imputation = $donnees['imputation'];
        $d->designation = $donnees['designation'];
        $d->piecesJustificatives = array_merge($d->piecesJustificatives, $donnees['pieces']);
        $this->signer($d, 'compta', $compta);
        $d->statut = 'cloturee';
        $this->noter($d, $compta, sprintf('Fiche de menues dépenses visée par la Comptabilité (N° %s), demande clôturée', $d->comptaNumero));
        $this->notificateur->notifier($d->demandeur, $d, sprintf('Votre menue dépense %s est clôturée.', $d->reference));
        $this->em->flush();
    }

    public function reattribuerN1(array $demandeurs, Utilisateur $administrateur): int
    {
        $nombre = 0;
        foreach ($this->demandes->findBy(['statut' => 'attente_n1', 'demandeur' => $demandeurs]) as $d) {
            $nouveau = $d->demandeur->getN1();
            if ($nouveau === null || $nouveau === $d->n1 || $d->estValideeParRemplacant()) {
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

    public function estIntegre(Visa $visa): bool
    {
        return hash_equals($visa->empreinte, $this->empreinte($visa));
    }

    private function repriseDesSignatures(Demande $d): void
    {
        if (!in_array($d->statut, self::ETAPES_SANS_SAISIE, true)) {
            return;
        }

        foreach ($this->visas->findBy(['demande' => $d]) as $visa) {
            if ($visa->niveau === 'demandeur' || !$this->estActeurAttendu($d, $visa->signataire)) {
                continue;
            }

            match ($d->statut) {
                'attente_raf' => $this->validerRaf($d, $visa->signataire, null, true),
                'attente_cfo' => $this->validerCfo($d, $visa->signataire, $d->indexMoinsDisante(), $d->montantEstime, null, true),
                default => $this->signerFicheMenue($d, $visa->signataire, true),
            };

            return;
        }
    }

    private function signer(Demande $d, string $niveau, Utilisateur $signataire, bool $reprise = false): void
    {
        $visa = new Visa($d, $niveau, $signataire, $reprise);
        $visa->empreinte = $this->empreinte($visa);
        $this->em->persist($visa);
        $this->em->flush();
    }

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

    private function supprimerVisa(Demande $d, string $niveau): void
    {
        $visa = $this->visas->findOneBy(['demande' => $d, 'niveau' => $niveau]);
        if ($visa) {
            $this->em->remove($visa);
            $this->em->flush();
        }
    }

    private function verifierActeur(Demande $d, Utilisateur $u, string $statutAttendu): void
    {
        if ($d->statut !== $statutAttendu || !$this->estActeurAttendu($d, $u)) {
            throw new \LogicException("Vous n'êtes pas autorisé à effectuer cette action sur cette demande.");
        }
    }

    private function noter(Demande $d, Utilisateur $auteur, string $action, ?string $commentaire = null): void
    {
        $this->em->persist(new Historique($d, $auteur, $action, $commentaire));
    }
}
```


C'est **le seul endroit** où une demande change d'étape. Chaque méthode suit le même schéma :

1. `verifierActeur()` : la demande est-elle bien à cette étape, et la personne connectée est-elle bien celle qui doit agir ? Sinon : erreur, rien n'est modifié.
2. On remplit les champs de l'étape (réserve, montant…).
3. `signer()` : on crée le visa avec son empreinte.
4. On change le `statut`.
5. `noter()` : une ligne d'historique.
6. Le `Notificateur` prévient la personne suivante.
7. `flush()` : tout est enregistré en base.

### `estActeurAttendu()` : qui doit agir ?

Le `match` lit le statut et répond oui ou non. Deux règles générales avant : **le demandeur ne valide jamais sa propre demande**, et un compte désactivé ne fait rien. Pour le N+1, on vérifie en plus qu'il est **toujours** le N+1 actuel du demandeur (voir `07-departements-et-n1-expliques.md`).

### `peutVoir()` et `peutTirerPdf()`

- Voient toutes les demandes : administrateur, RAF, CFO, DG, Comptabilité.
- Voient une demande : son demandeur, son N+1, toute personne qui l'a signée, et Facilities dès qu'elle est finale.
- PDF : tant que la FED n'est pas finale, quiconque la voit peut télécharger un **document de travail** (avec filigrane). Une fois finale, **seul Facilities** peut la tirer, et jamais le demandeur lui-même, même s'il fait partie de Facilities.

### `soumettre()` : envoi et correction

S'il s'agit d'une **correction** (la demande a déjà un `id`), toutes les anciennes signatures sont supprimées et la `version` passe à 2, 3… Les champs remplis par le RAL/HF et le CFO sont remis à zéro : la demande repart du début.

### Les retours

- `retournerAuN1()` supprime **uniquement** le visa du N+1 : le demandeur n'a rien à refaire, le N+1 revalide.
- `retournerAuRaf()` supprime uniquement le visa du RAL/HF.
- Le motif est obligatoire (contrôlé dans le contrôleur : 10 caractères minimum).

### La bascule en bon de commande

Dans `validerCfo()` : si la demande est une menue dépense et que le montant validé dépasse 250 000 FCFA, `type` devient `bc` et une ligne d'historique l'explique. La suite du `if` envoie alors la demande à la Comptabilité pour le bon de commande.

### La reprise des signatures (une seule validation par personne et par dossier)

Exemple réel des données de démonstration : Carine Toro (RAL/HF) valide la FED. Plus tard, la fiche de menues dépenses demande la signature… du RAL/HF, donc encore Carine. Lui redemander de cliquer n'apporterait rien.

`repriseDesSignatures()` est appelée après chaque validation :

1. Elle ne s'applique qu'aux étapes **sans saisie** (`ETAPES_SANS_SAISIE`) : pas de reprise pour un bon de commande ou un visa comptable, qui demandent de remplir un formulaire.
2. Elle parcourt les visas déjà posés. Si l'un des signataires est la personne attendue à l'étape actuelle, elle appelle la méthode de validation à sa place avec `reprise = true`.
3. Cette méthode rappelle `repriseDesSignatures()` : si l'étape suivante est encore pour quelqu'un qui a déjà signé, ça continue. Dans la démo, RAF (fiche) puis Direction Centrale (= CFO) sont signés automatiquement.

Dans l'historique, ces lignes portent la mention « signature reprise automatiquement », et le visa porte `reprise = 1`.

### L'empreinte (« Signé et verrouillé »)

`empreinte()` assemble : la référence, la version, le niveau, l'identifiant du signataire, la date à la seconde, et **le contenu signé à ce niveau** (pour le CFO : pro-forma retenue, montant, réserve). Le tout passe dans `hash('sha256', …)`.

`estIntegre()` recalcule l'empreinte avec les données **actuelles** et la compare à celle enregistrée. Si quelqu'un modifie le montant directement dans phpMyAdmin, les deux ne correspondent plus et la page affiche en rouge « Modifié après signature ! ». (Testé : en changeant `montant_valide` en base, la case du CFO passe au rouge.)

`hash_equals()` compare deux textes en un temps constant : c'est la bonne pratique pour comparer des empreintes.

---

## 3. Les services d'appoint

### `Notificateur`

```php
<?php

namespace App\Service;

use App\Entity\Demande;
use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;

class Notificateur
{
    public function __construct(
        private EntityManagerInterface $em,
        private UtilisateurRepository $utilisateurs,
        private Courriel $courriel,
    ) {
    }

    public function notifier(Utilisateur $destinataire, Demande $demande, string $message): void
    {
        $this->em->persist(new Notification($destinataire, $demande, $message));
        $this->courriel->envoyer($destinataire, $message, $demande);
    }

    public function notifierRole(string $role, Demande $demande, string $message): void
    {
        foreach ($this->utilisateurs->findBy(['role' => $role, 'actif' => true]) as $utilisateur) {
            $this->notifier($utilisateur, $demande, $message);
        }
    }

    public function notifierAdministrateurs(string $message): void
    {
        foreach ($this->utilisateurs->findBy(['role' => 'ROLE_ADMIN', 'actif' => true]) as $administrateur) {
            $this->em->persist(new Notification($administrateur, null, $message));
            $this->courriel->envoyer($administrateur, $message);
        }
    }

    public function notifierFacilities(Demande $demande, string $message): void
    {
        foreach ($this->utilisateurs->findBy(['facilities' => true, 'actif' => true]) as $utilisateur) {
            if ($utilisateur !== $demande->demandeur) {
                $this->notifier($utilisateur, $demande, $message);
            }
        }
    }
}
```


`notifier()` prépare un message pour une personne ; `notifierRole()` pour tous les comptes actifs d'un rôle ; `notifierFacilities()` pour tous les membres de Facilities sauf le demandeur. Il ne fait que `persist()` : c'est `Circuit` qui enregistre tout d'un coup avec `flush()`.

### `Journal`

```php
<?php

namespace App\Service;

use App\Entity\JournalAudit;
use App\Entity\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

class Journal
{
    public function __construct(
        private EntityManagerInterface $em,
        private Security $security,
        private RequestStack $requetes,
    ) {
    }

    public function noter(string $action, string $cible = '—', ?string $utilisateur = null): void
    {
        $connecte = $this->security->getUser();
        $qui = $utilisateur ?? ($connecte instanceof Utilisateur ? $connecte->getEmail() : 'système');
        $ip = $this->requetes->getCurrentRequest()?->getClientIp() ?? '—';

        $this->em->persist(new JournalAudit($qui, $action, mb_substr($cible, 0, 50), $ip));
        $this->em->flush();
    }
}
```


Écrit une ligne dans le journal d'audit avec l'e-mail de la personne connectée et son adresse IP. `mb_substr(…, 0, 50)` coupe la cible si elle est trop longue pour la colonne.

### `Fichiers`

```php
<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class Fichiers
{
    private const TYPES_ACCEPTES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
    private const TAILLE_MAX = 5 * 1024 * 1024;

    public function __construct(#[Autowire('%kernel.project_dir%/var/fichiers')] private string $dossier)
    {
    }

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

    public function enregistrer(UploadedFile $fichier, string $prefixe): string
    {
        $nom = sprintf('%s_%s.%s', $prefixe, bin2hex(random_bytes(6)), self::TYPES_ACCEPTES[$fichier->getMimeType()]);
        $fichier->move($this->dossier, $nom);

        return $nom;
    }

    public function chemin(string $nom): ?string
    {
        $chemin = $this->dossier.'/'.basename($nom);

        return is_file($chemin) ? $chemin : null;
    }
}
```


- `verifier()` refuse ce qui n'est pas PDF, JPG ou PNG, et ce qui dépasse 5 Mo. Le type est lu **dans le contenu du fichier** (`getMimeType()`), pas dans son nom : renommer `virus.exe` en `facture.pdf` ne suffit pas.
- `enregistrer()` range le fichier dans `var/fichiers/` sous un nom **neuf** (`FED-2026-0007_proforma_9f3a1c2b4d5e.pdf`). Le nom d'origine n'est jamais réutilisé, donc impossible d'écraser un autre fichier.
- `var/fichiers/` n'est **pas** dans `public/` : un fichier ne peut pas être ouvert en tapant son adresse. Il faut passer par la route `demande_fichier`, qui vérifie les droits.

### `MontantEnLettres`

```php
<?php

namespace App\Service;

class MontantEnLettres
{
    private const UNITES = ['zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix',
        'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf'];
    private const DIZAINES = ['', 'dix', 'vingt', 'trente', 'quarante', 'cinquante', 'soixante', 'soixante', 'quatre-vingt', 'quatre-vingt'];

    public function convertir(int $montant): string
    {
        if ($montant <= 0) {
            return 'Zéro franc CFA';
        }

        $milliards = intdiv($montant, 1000000000);
        $millions = intdiv($montant, 1000000) % 1000;
        $milliers = intdiv($montant, 1000) % 1000;
        $reste = $montant % 1000;

        $morceaux = [];
        if ($milliards) {
            $morceaux[] = $this->moinsDeMille($milliards, true).' milliard'.($milliards > 1 ? 's' : '');
        }
        if ($millions) {
            $morceaux[] = $this->moinsDeMille($millions, true).' million'.($millions > 1 ? 's' : '');
        }
        if ($milliers) {
            $morceaux[] = $milliers === 1 ? 'mille' : $this->moinsDeMille($milliers, false).' mille';
        }
        if ($reste) {
            $morceaux[] = $this->moinsDeMille($reste, true);
        }

        $texte = implode(' ', $morceaux).(!$milliers && !$reste ? ' de' : '').' francs CFA';

        return mb_strtoupper(mb_substr($texte, 0, 1)).mb_substr($texte, 1);
    }

    private function moinsDeCent(int $n): string
    {
        if ($n < 20) {
            return self::UNITES[$n];
        }
        $dizaine = intdiv($n, 10);
        $unite = $n % 10;

        if ($dizaine === 7 || $dizaine === 9) {
            return self::DIZAINES[$dizaine].($dizaine === 7 && $unite === 1 ? ' et ' : '-').self::UNITES[10 + $unite];
        }
        if ($unite === 0) {
            return $dizaine === 8 ? 'quatre-vingts' : self::DIZAINES[$dizaine];
        }
        if ($unite === 1 && $dizaine !== 8) {
            return self::DIZAINES[$dizaine].' et un';
        }

        return self::DIZAINES[$dizaine].'-'.self::UNITES[$unite];
    }

    private function moinsDeMille(int $n, bool $enFin): string
    {
        $centaines = intdiv($n, 100);
        $reste = $n % 100;

        $texte = '';
        if ($centaines) {
            $texte = $centaines === 1 ? 'cent' : self::UNITES[$centaines].' cent'.($reste === 0 && $enFin ? 's' : '');
        }
        if ($reste) {
            $fin = $this->moinsDeCent($reste);
            if (!$enFin && $fin === 'quatre-vingts') {
                $fin = 'quatre-vingt';
            }
            $texte .= ($texte ? ' ' : '').$fin;
        }

        return $texte;
    }
}
```


Traduction en PHP de la fonction de la maquette : `85000` → « Quatre-vingt-cinq mille francs CFA ». Elle découpe le nombre en milliards, millions, milliers et centaines, et applique les règles du français (vingt et un, quatre-vingts, cent/cents, « mille » invariable).

### `PdfFed`

```php
<?php

namespace App\Service;

use App\Entity\Demande;
use App\Repository\HistoriqueRepository;
use App\Repository\UtilisateurRepository;
use App\Repository\VisaRepository;
use Dompdf\Dompdf;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

class PdfFed
{
    public function __construct(
        private Environment $twig,
        private VisaRepository $visas,
        private HistoriqueRepository $historiques,
        private UtilisateurRepository $utilisateurs,
        #[Autowire('%kernel.project_dir%/public/images/logo-finelle.png')] private string $logo,
    ) {
    }

    public function generer(Demande $demande): string
    {
        $visas = [];
        foreach ($this->visas->findBy(['demande' => $demande]) as $visa) {
            $visas[$visa->niveau] = $visa;
        }

        $html = $this->twig->render('pdf/fed.html.twig', [
            'd' => $demande,
            'visas' => $visas,
            'raf' => isset($visas['raf']) ? $visas['raf']->signataire : $this->utilisateurs->findUnParRole('ROLE_RAF'),
            'cfo' => isset($visas['cfo']) ? $visas['cfo']->signataire : $this->utilisateurs->findUnParRole('ROLE_CFO'),
            'historique' => $this->historiques->findBy(['demande' => $demande], ['le' => 'ASC', 'id' => 'ASC']),
            'logo' => 'data:image/png;base64,'.base64_encode(file_get_contents($this->logo)),
        ]);

        $dompdf = new Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4');
        $dompdf->render();

        return $dompdf->output();
    }
}
```


Dompdf transforme une page HTML en PDF. On lui donne le gabarit `pdf/fed.html.twig` rempli avec la demande, ses visas et le logo. Le logo est transformé en `data:image/png;base64,…` pour être inclus directement dans le PDF.

### L'extension Twig

```php
<?php

namespace App\Twig;

use App\Entity\Utilisateur;
use App\Repository\NotificationRepository;
use App\Service\ChiffrementSignature;
use App\Service\MontantEnLettres;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

class AppExtension extends AbstractExtension
{
    private array $images = [];

    public function __construct(
        private ChiffrementSignature $chiffrement,
        private NotificationRepository $notifications,
        private MontantEnLettres $lettres,
    ) {
    }

    public function getFilters(): array
    {
        return [
            new TwigFilter('fcfa', [$this, 'fcfa']),
            new TwigFilter('en_lettres', [$this, 'enLettres']),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('image_signature', [$this, 'imageSignature']),
            new TwigFunction('notifications_non_lues', [$this, 'notificationsNonLues']),
        ];
    }

    public function fcfa(?int $montant): string
    {
        return $montant === null ? '—' : number_format($montant, 0, ',', ' ').' FCFA';
    }

    public function enLettres(?int $montant): string
    {
        return $montant === null ? '—' : $this->lettres->convertir($montant);
    }

    public function imageSignature(Utilisateur $utilisateur): ?string
    {
        $id = $utilisateur->getId();
        if (!array_key_exists($id, $this->images)) {
            $signature = $utilisateur->getSignature();
            $this->images[$id] = $signature ? $this->chiffrement->dechiffrer($signature->getImageChiffree(), $utilisateur) : null;
        }

        return $this->images[$id];
    }

    public function notificationsNonLues(Utilisateur $utilisateur): int
    {
        return $this->notifications->compterNonLues($utilisateur);
    }
}
```


Ajoute à Twig :

- le filtre `fcfa` : `{{ 85000|fcfa }}` → `85 000 FCFA` ;
- le filtre `en_lettres` : montant en lettres (bon de commande) ;
- `image_signature(utilisateur)` : déchiffre l'image de signature de référence. Le tableau `$images` garde le résultat en mémoire : la même signature affichée 4 fois sur une page n'est déchiffrée qu'une fois ;
- `notifications_non_lues(utilisateur)` : le compteur rouge.

---

## 4. Les pages (contrôleurs)

### `DemandeController`

```php
<?php

namespace App\Controller;

use App\Entity\Demande;
use App\Entity\Utilisateur;
use App\Repository\DemandeRepository;
use App\Repository\FournisseurRepository;
use App\Repository\HistoriqueRepository;
use App\Repository\NotificationRepository;
use App\Repository\UtilisateurRepository;
use App\Repository\VisaRepository;
use App\Service\Circuit;
use App\Service\Fichiers;
use App\Service\Journal;
use App\Service\PdfFed;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

class DemandeController extends AbstractController
{
    public function __construct(
        private Circuit $circuit,
        private DemandeRepository $demandes,
        private Fichiers $fichiers,
        private Journal $journal,
        private UtilisateurRepository $utilisateurs,
        private FournisseurRepository $fournisseurs,
    ) {
    }

    #[Route('/demandes', name: 'demandes')]
    public function liste(Request $request): Response
    {
        $filtres = ['q' => trim((string) $request->query->get('q', ''))];
        $page = max(1, $request->query->getInt('page', 1));
        $resultats = $this->demandes->pageVisibles($this->utilisateur(), $filtres, $page);

        return $this->render('demande/liste.html.twig', [
            'titre' => 'Demandes',
            'description' => 'Toutes les demandes que vous pouvez consulter, les plus récentes en premier.',
            'demandes' => $resultats,
            'recherche' => $filtres['q'],
            'page' => $page,
            'pages' => max(1, (int) ceil(count($resultats) / DemandeRepository::PAR_PAGE)),
            'total' => count($resultats),
        ]);
    }

    #[Route('/a-valider', name: 'a_valider')]
    public function aValider(): Response
    {
        $utilisateur = $this->utilisateur();
        $aTraiter = array_filter($this->demandes->findCandidatesATraiter($utilisateur), fn (Demande $d) => $this->circuit->estActeurAttendu($d, $utilisateur));

        return $this->render('demande/liste.html.twig', [
            'titre' => 'À traiter',
            'description' => 'Les demandes qui attendent votre validation ou votre action.',
            'demandes' => $aTraiter,
        ]);
    }

    #[Route('/achats', name: 'achats')]
    public function achats(): Response
    {
        $utilisateur = $this->utilisateur();
        if (!$utilisateur->isFacilities()) {
            throw $this->createAccessDeniedException();
        }
        $enCours = $this->demandes->findBy(['statut' => ['md_achat', 'bc_achat']], ['debutAchat' => 'ASC']);

        return $this->render('demande/liste.html.twig', [
            'titre' => 'Achats à traiter',
            'description' => 'Fiches de menues dépenses signées et bons de commande délivrés : achat à effectuer sous 72 h, les plus anciens en premier.',
            'demandes' => $enCours,
        ]);
    }

    #[Route('/demandes/nouvelle', name: 'demande_nouvelle')]
    public function nouvelle(Request $request): Response
    {
        $utilisateur = $this->utilisateur();
        $demande = new Demande($this->demandes->prochaineReference(), $utilisateur);

        return $this->formulaire($request, $demande);
    }

    #[Route('/demandes/{id}/corriger', name: 'demande_corriger')]
    public function corriger(Request $request, Demande $demande): Response
    {
        if ($demande->demandeur !== $this->utilisateur() || $demande->statut !== 'rejetee') {
            throw $this->createAccessDeniedException();
        }

        return $this->formulaire($request, $demande);
    }

    #[Route('/demandes/{id}', name: 'demande', requirements: ['id' => '\d+'])]
    public function detail(Demande $demande, VisaRepository $visas, HistoriqueRepository $historiques, NotificationRepository $notifications): Response
    {
        $utilisateur = $this->utilisateur();
        if (!$this->circuit->peutVoir($demande, $utilisateur)) {
            throw $this->createAccessDeniedException();
        }
        $notifications->marquerLues($utilisateur, $demande);

        $visasParNiveau = [];
        $integrite = [];
        foreach ($visas->findBy(['demande' => $demande]) as $visa) {
            $visasParNiveau[$visa->niveau] = $visa;
            $integrite[$visa->niveau] = $this->circuit->estIntegre($visa);
        }

        return $this->render('demande/detail.html.twig', [
            'd' => $demande,
            'visas' => $visasParNiveau,
            'integrite' => $integrite,
            'historique' => $historiques->findBy(['demande' => $demande], ['le' => 'DESC', 'id' => 'DESC']),
            'acteur' => $this->circuit->estActeurAttendu($demande, $utilisateur),
            'peutTirerPdf' => $this->circuit->peutTirerPdf($demande, $utilisateur),
            'responsables' => $this->responsables(),
            'repertoire' => $this->fournisseurs->findActifs(),
        ]);
    }

    #[Route('/demandes/{id}/action/{action}', name: 'demande_action', methods: ['POST'])]
    public function action(Request $request, Demande $demande, string $action): Response
    {
        $utilisateur = $this->utilisateur();
        if (!$this->isCsrfTokenValid('action'.$demande->id, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Recommencez.');

            return $this->redirectToRoute('demande', ['id' => $demande->id]);
        }

        $champ = fn (string $nom): string => trim((string) $request->request->get($nom, ''));
        $nombre = fn (string $nom): int => (int) preg_replace('/\D/', '', $champ($nom));

        try {
            $message = match ($action) {
                'valider-n1' => $this->executer(fn () => $this->circuit->validerN1($demande, $utilisateur), 'FED validée : votre signature a été apposée.'),
                'rejeter' => $this->executerAvecMotif($champ('motif'), fn () => $this->circuit->rejeter($demande, $utilisateur, $champ('motif')), 'Demande rejetée : le demandeur est prévenu.'),
                'valider-raf' => $this->executer(fn () => $this->circuit->validerRaf($demande, $utilisateur, $champ('reserve')), 'Validation (1) enregistrée et signée.'),
                'retourner-n1' => $this->executerAvecMotif($champ('motif'), fn () => $this->circuit->retournerAuN1($demande, $utilisateur, $champ('motif')), 'FED retournée au N+1.'),
                'valider-cfo' => $this->validerCfo($request, $demande, $utilisateur, $nombre('montant'), $champ('reserve')),
                'retourner-raf' => $this->executerAvecMotif($champ('motif'), fn () => $this->circuit->retournerAuRaf($demande, $utilisateur, $champ('motif')), 'FED retournée au RAL/HF.'),
                'signer-menue' => $this->executer(fn () => $this->circuit->signerFicheMenue($demande, $utilisateur), 'Fiche de menues dépenses signée.'),
                'delivrer-bc' => $this->delivrerBc($request, $demande, $utilisateur),
                'confirmer-achat' => $this->confirmerAchat($request, $demande, $utilisateur),
                'viser-compta' => $this->viserCompta($request, $demande, $utilisateur),
                default => throw $this->createNotFoundException(),
            };
            $this->journal->noter($message, $demande->reference);
            $this->addFlash('success', $message);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (\LogicException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('demande', ['id' => $demande->id]);
    }

    #[Route('/demandes/{id}/pdf', name: 'demande_pdf')]
    public function pdf(Demande $demande, PdfFed $pdf): Response
    {
        if (!$this->circuit->peutTirerPdf($demande, $this->utilisateur())) {
            $this->journal->noter('Téléchargement du PDF refusé', $demande->reference);
            throw $this->createAccessDeniedException();
        }
        $this->journal->noter('Téléchargement du PDF de la FED', $demande->reference);

        return new Response($pdf->generer($demande), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="%s.pdf"', $demande->reference),
        ]);
    }

    #[Route('/demandes/{id}/piece', name: 'demande_fichier')]
    public function fichier(Request $request, Demande $demande): Response
    {
        $nom = (string) $request->query->get('nom');
        $fichiersDeLaDemande = array_merge([$demande->fichierProforma, $demande->achatFacture], $demande->piecesJustificatives);
        $chemin = in_array($nom, $fichiersDeLaDemande, true) ? $this->fichiers->chemin($nom) : null;
        if (!$this->circuit->peutVoir($demande, $this->utilisateur()) || $chemin === null) {
            throw $this->createNotFoundException();
        }

        return (new BinaryFileResponse($chemin))->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $nom);
    }

    private function formulaire(Request $request, Demande $demande): Response
    {
        $utilisateur = $this->utilisateur();
        $remplacants = $this->utilisateurs->findRemplacantsPossibles($utilisateur);
        $erreurs = [];

        if ($request->isMethod('POST')) {
            $champ = fn (string $nom): string => trim((string) $request->request->get($nom, ''));
            $lignes = $request->request->all('proformas');
            $proformas = [];
            foreach ([0, 1, 2] as $i) {
                $fournisseur = trim((string) ($lignes[$i]['fournisseur'] ?? ''));
                $montant = (int) preg_replace('/\D/', '', (string) ($lignes[$i]['montant'] ?? ''));
                $proformas[] = [
                    'fournisseur' => $fournisseur,
                    'reference' => $fournisseur !== '' ? sprintf('%s-PF%d', $demande->reference, $i + 1) : '',
                    'montant' => $fournisseur !== '' ? $montant : 0,
                ];
                if (($fournisseur === '') !== ($montant === 0)) {
                    $erreurs['proformas'] = sprintf('Complétez la pro-forma %d (fournisseur et montant) ou videz-la.', $i + 1);
                }
            }
            if ($proformas[0]['fournisseur'] === '') {
                $erreurs['proformas'] = 'Renseignez au moins la pro-forma 1 (fournisseur et montant).';
            }

            $demande->objet = $champ('objet');
            $demande->precisions = $champ('precisions') ?: null;
            $demande->type = $champ('type') === Demande::MENUE ? Demande::MENUE : Demande::BON_COMMANDE;
            $demande->proformaJointe = $champ('proformaJointe') === 'oui';
            $demande->proformas = $proformas;
            $demande->montantEstime = $proformas[$demande->indexMoinsDisante()]['montant'];
            $demande->numeroCompteMd = $demande->estMenue() ? $utilisateur->getNumeroCompteMd() : null;
            $fichier = $request->files->get('fichierProforma');

            if (!$this->isCsrfTokenValid('fed', $champ('_token'))) {
                $erreurs['formulaire'] = 'Le formulaire a expiré. Recommencez.';
            }
            if (mb_strlen($demande->objet) < 5) {
                $erreurs['objet'] = "Décrivez l'objet de la dépense (5 caractères minimum).";
            }
            if ($demande->estMenue() && !$utilisateur->hasCompteMenuesDepenses()) {
                $erreurs['type'] = 'Une menue dépense nécessite un compte menues dépenses.';
            } elseif ($demande->estMenue() && $demande->montantEstime > Demande::PLAFOND_MENUE) {
                $erreurs['type'] = 'Au-delà de 250 000 FCFA, la demande doit passer en bon de commande.';
            }
            if ($demande->proformaJointe && $demande->fichierProforma === null) {
                $erreurFichier = $this->fichiers->verifier($fichier, true);
                if ($erreurFichier) {
                    $erreurs['fichierProforma'] = $erreurFichier;
                }
            }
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

            if (!$erreurs) {
                if ($demande->proformaJointe && $fichier) {
                    $demande->fichierProforma = $this->fichiers->enregistrer($fichier, $demande->reference.'_proforma');
                }
                if (!$demande->proformaJointe) {
                    $demande->fichierProforma = null;
                }
                $correction = $demande->id !== null;
                $this->circuit->soumettre($demande, $utilisateur);
                $this->journal->noter($correction ? 'FED corrigée et renvoyée au N+1' : 'FED créée et transmise au N+1', $demande->reference);
                $this->addFlash('success', sprintf('FED %s transmise à %s pour validation%s.', $demande->reference, $demande->n1->getNomComplet(),
                    $demande->estValideeParRemplacant() ? sprintf(' (en remplacement de %s)', $demande->n1Absent->getNomComplet()) : ''));

                return $this->redirectToRoute('demande', ['id' => $demande->id]);
            }
        }

        return $this->render('demande/formulaire.html.twig', [
            'd' => $demande,
            'erreurs' => $erreurs,
            'correction' => $demande->id !== null,
            'raf' => $this->responsables()['raf'],
            'cfo' => $this->responsables()['cfo'],
            'remplacants' => $remplacants,
            'repertoire' => $this->fournisseurs->findActifs(),
            'autresUtilisateurs' => $this->utilisateurs->findSansDroitDeRemplacement($utilisateur),
        ]);
    }

    private function executer(callable $action, string $message): string
    {
        $action();

        return $message;
    }

    private function executerAvecMotif(string $motif, callable $action, string $message): string
    {
        if (mb_strlen($motif) < 10) {
            throw new \InvalidArgumentException('Le motif est obligatoire (10 caractères minimum).');
        }

        return $this->executer($action, $message);
    }

    private function validerCfo(Request $request, Demande $d, Utilisateur $cfo, int $montant, string $reserve): string
    {
        $proforma = (int) $request->request->get('proforma', -1);
        if (!isset($d->proformas[$proforma]) || $d->proformas[$proforma]['fournisseur'] === '') {
            throw new \InvalidArgumentException('Choisissez la pro-forma retenue.');
        }
        if ($montant <= 0) {
            throw new \InvalidArgumentException('Saisissez le montant validé.');
        }
        $this->circuit->validerCfo($d, $cfo, $proforma, $montant, $reserve);

        return $d->estMenue() ? 'FED validée : la fiche de menues dépenses est transmise au RAL/HF.' : 'FED validée : le bon de commande est à établir par la Comptabilité.';
    }

    private function delivrerBc(Request $request, Demande $d, Utilisateur $compta): string
    {
        $lignes = [];
        foreach ($request->request->all('lignes') as $ligne) {
            $designation = trim((string) ($ligne['designation'] ?? ''));
            $quantite = (int) ($ligne['quantite'] ?? 0);
            $prix = (int) preg_replace('/\D/', '', (string) ($ligne['prixUnitaire'] ?? ''));
            if ($designation !== '' && $quantite > 0 && $prix > 0) {
                $lignes[] = ['designation' => $designation, 'quantite' => $quantite, 'prixUnitaire' => $prix];
            }
        }
        $fournisseur = trim((string) $request->request->get('fournisseur'));
        if ($fournisseur === '' || !$lignes) {
            throw new \InvalidArgumentException('Renseignez le fournisseur et au moins une ligne complète (désignation, quantité, prix).');
        }

        $this->circuit->delivrerBonDeCommande($d, $compta, [
            'fournisseur' => $fournisseur,
            'adresse' => trim((string) $request->request->get('adresse')) ?: null,
            'reference' => trim((string) $request->request->get('reference')) ?: null,
            'telephone' => trim((string) $request->request->get('telephone')) ?: null,
            'email' => trim((string) $request->request->get('email')) ?: null,
            'lignes' => $lignes,
            'conditions' => trim((string) $request->request->get('conditions')) ?: 'à la livraison',
        ]);

        return sprintf('Bon de commande %s délivré à Facilities.', $d->bcNumero);
    }

    private function confirmerAchat(Request $request, Demande $d, Utilisateur $facilities): string
    {
        $fournisseur = trim((string) $request->request->get('fournisseur'));
        $montant = (int) preg_replace('/\D/', '', (string) $request->request->get('montant'));
        $facture = $request->files->get('facture');
        $erreur = $this->fichiers->verifier($facture, true);
        if ($fournisseur === '' || $montant <= 0) {
            throw new \InvalidArgumentException('Renseignez le fournisseur et le montant payé.');
        }
        if ($erreur) {
            throw new \InvalidArgumentException('Facture ou reçu : '.$erreur);
        }
        $nom = $this->fichiers->enregistrer($facture, $d->reference.'_facture');
        $this->circuit->confirmerAchat($d, $facilities, $fournisseur, $montant, $nom, trim((string) $request->request->get('commentaire')));

        return 'Achat confirmé.';
    }

    private function viserCompta(Request $request, Demande $d, Utilisateur $compta): string
    {
        $nombre = fn (string $nom): int => (int) preg_replace('/\D/', '', (string) $request->request->get($nom));
        $imputation = trim((string) $request->request->get('imputation'));
        $designation = trim((string) $request->request->get('designation'));
        if ($imputation === '' || $designation === '' || $nombre('budgetPrevisionnel') <= 0) {
            throw new \InvalidArgumentException("Renseignez le budget prévisionnel, l'imputation et la désignation.");
        }
        $pieces = [];
        foreach ($request->files->all('pieces') as $piece) {
            if ($piece === null) {
                continue;
            }
            $erreur = $this->fichiers->verifier($piece, true);
            if ($erreur) {
                throw new \InvalidArgumentException('Pièce justificative : '.$erreur);
            }
            $pieces[] = $this->fichiers->enregistrer($piece, $d->reference.'_piece');
        }

        $this->circuit->viserCompta($d, $compta, [
            'budgetPrevisionnel' => $nombre('budgetPrevisionnel'),
            'realisationMensuelle' => $nombre('realisationMensuelle'),
            'imputation' => $imputation,
            'designation' => $designation,
            'pieces' => $pieces,
        ]);

        return sprintf('Fiche visée (N° %s) : la demande est clôturée.', $d->comptaNumero);
    }

    private function responsables(): array
    {
        return [
            'raf' => $this->utilisateurs->findUnParRole('ROLE_RAF'),
            'cfo' => $this->utilisateurs->findUnParRole('ROLE_CFO'),
            'dg' => $this->utilisateurs->findUnParRole('ROLE_DG'),
        ];
    }

    private function utilisateur(): Utilisateur
    {
        $utilisateur = $this->getUser();
        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }

        return $utilisateur;
    }
}
```


**Les routes**

| Adresse | Nom | Rôle |
|---|---|---|
| `/demandes` | `demandes` | Liste des demandes visibles |
| `/a-valider` | `a_valider` | Celles qui attendent **mon** action |
| `/achats` | `achats` | Achats en cours (Facilities uniquement), les plus anciens d'abord |
| `/demandes/nouvelle` | `demande_nouvelle` | Nouvelle FED |
| `/demandes/{id}/corriger` | `demande_corriger` | Corriger une demande rejetée (son demandeur uniquement) |
| `/demandes/{id}` | `demande` | La fiche complète |
| `/demandes/{id}/action/{action}` | `demande_action` | Tous les boutons (valider, rejeter, retourner…) en POST |
| `/demandes/{id}/pdf` | `demande_pdf` | Le PDF |
| `/demandes/{id}/piece?nom=…` | `demande_fichier` | Ouvrir une pièce jointe |

**`formulaire()` : nouvelle FED et correction**

- Les 3 lignes de pro-formas arrivent sous la forme `proformas[0][fournisseur]`, `proformas[0][montant]`… PHP les range automatiquement dans un tableau, lu avec `$request->request->all('proformas')`.
- La **référence de chaque pro-forma** est fabriquée par le serveur (`FED-2026-0007-PF1`) : le demandeur ne la saisit pas.
- Le **montant estimé** est recalculé par le serveur (pro-forma la moins chère) : même si quelqu'un trafique la page, c'est le calcul du serveur qui compte.
- `preg_replace('/\D/', '', …)` enlève tout ce qui n'est pas un chiffre : « 85 000 » devient « 85000 ».
- Contrôles : objet de 5 caractères minimum, pro-forma 1 obligatoire, une ligne entamée doit être complète, menue dépense seulement avec un compte menues dépenses et sous le plafond, fichier valide si « Pro-forma : Oui », département doté d'un responsable (N+1).
- En cas d'erreur, la page est réaffichée avec les valeurs saisies et les messages en rouge sous chaque champ.

**`action()` : un seul point d'entrée pour tous les boutons**

1. Vérifie le jeton CSRF (protection contre les formulaires envoyés depuis un autre site).
2. Le `match ($action)` appelle la bonne méthode de `Circuit`.
3. Si `Circuit` refuse (`LogicException`) ou si une saisie manque (`InvalidArgumentException`), le message s'affiche en rouge et **rien n'est enregistré**.
4. Sinon : ligne dans le journal d'audit + message vert.

**`detail()`** charge les visas, vérifie l'empreinte de chacun (`$integrite`) et marque comme lues les notifications de cette demande.

**`fichier()`** n'ouvre que les fichiers **rattachés à cette demande** (pro-forma, facture, pièces) et seulement pour quelqu'un qui peut voir la demande. Le nom du fichier passe en paramètre (`?nom=`) et non dans le chemin : le petit serveur de `composer start` croirait sinon qu'une adresse terminée par `.pdf` est un fichier du dossier `public/`.

### `NotificationController`

```php
<?php

namespace App\Controller;

use App\Repository\NotificationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class NotificationController extends AbstractController
{
    #[Route('/notifications', name: 'notifications')]
    public function index(NotificationRepository $notifications): Response
    {
        return $this->render('notification/index.html.twig', [
            'notifications' => $notifications->findBy(['destinataire' => $this->getUser()], ['le' => 'DESC'], 100),
        ]);
    }

    #[Route('/notifications/tout-lire', name: 'notifications_lues', methods: ['POST'])]
    public function toutLire(Request $request, NotificationRepository $notifications): Response
    {
        if ($this->isCsrfTokenValid('notifications', (string) $request->request->get('_token'))) {
            $notifications->marquerLues($this->getUser());
        }

        return $this->redirectToRoute('notifications');
    }
}
```


La liste des 100 dernières notifications et le bouton « Tout marquer comme lu ».

### `UtilisateurController` : modifier un compte (administrateur)

```php
<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\DepartementRepository;
use App\Repository\UtilisateurRepository;
use App\Service\Circuit;
use App\Service\Journal;
use App\Service\Responsables;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class UtilisateurController extends AbstractController
{
    #[Route('/utilisateurs', name: 'utilisateurs')]
    public function index(UtilisateurRepository $utilisateurs, #[Autowire('%env(APP_CLE_RESPONSABLES)%')] string $cle): Response
    {
        return $this->render('utilisateur/index.html.twig', [
            'utilisateurs' => $utilisateurs->findBy(['enAttenteValidation' => false], ['nom' => 'ASC']),
            'enAttente' => $utilisateurs->findBy(['enAttenteValidation' => true], ['creeLe' => 'ASC']),
            'cle' => $cle,
        ]);
    }

    #[Route('/utilisateurs/{id}/valider', name: 'utilisateur_valider', methods: ['POST'])]
    public function valider(Request $request, Utilisateur $utilisateur, EntityManagerInterface $em, Responsables $responsables, Journal $journal): Response
    {
        if ($this->isCsrfTokenValid('demande'.$utilisateur->getId(), (string) $request->request->get('_token')) && $utilisateur->isEnAttenteValidation()) {
            $utilisateur->setEnAttenteValidation(false)->setActif(true);
            $em->flush();
            $message = sprintf('Compte de %s validé : la personne peut se connecter.', $utilisateur->getNomComplet());
            if ($utilisateur->isChefDemande()) {
                $responsables->designer($utilisateur->getDepartement(), $utilisateur, $this->getUser());
                $utilisateur->setChefDemande(false);
                $em->flush();
                $message .= sprintf(' Elle est maintenant chef (N+1) du département %s.', $utilisateur->getDepartement());
            }
            $journal->noter('Validation d\'une demande de compte responsable', $utilisateur->getEmail());
            $this->addFlash('success', $message);
        }

        return $this->redirectToRoute('utilisateurs');
    }

    #[Route('/utilisateurs/{id}/refuser', name: 'utilisateur_refuser', methods: ['POST'])]
    public function refuser(Request $request, Utilisateur $utilisateur, EntityManagerInterface $em, Journal $journal): Response
    {
        if ($this->isCsrfTokenValid('demande'.$utilisateur->getId(), (string) $request->request->get('_token')) && $utilisateur->isEnAttenteValidation()) {
            $email = $utilisateur->getEmail();
            $em->remove($utilisateur);
            $em->flush();
            $journal->noter('Refus d\'une demande de compte responsable', $email);
            $this->addFlash('success', sprintf('Demande de %s refusée et supprimée.', $email));
        }

        return $this->redirectToRoute('utilisateurs');
    }

    #[Route('/utilisateurs/nouveau', name: 'utilisateur_nouveau')]
    public function nouveau(
        Request $request,
        UtilisateurRepository $utilisateurs,
        DepartementRepository $departements,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $em,
        Responsables $responsables,
        Journal $journal,
        #[Autowire('%env(APP_DOMAINE_EMAIL)%')] string $domaine,
    ): Response {
        $saisie = $request->request->all();
        $erreurs = [];

        if ($request->isMethod('POST')) {
            $champ = fn (string $nom): string => trim((string) ($saisie[$nom] ?? ''));
            $email = mb_strtolower($champ('email'));
            $departement = $departements->find((int) $champ('departement'));
            $estResponsable = isset($saisie['responsable']);
            $n1 = $champ('n1') !== '' ? $utilisateurs->find((int) $champ('n1')) : null;

            if (!$this->isCsrfTokenValid('utilisateur_nouveau', $champ('_token'))) {
                $erreurs['formulaire'] = 'Le formulaire a expiré. Recommencez.';
            }
            foreach (['prenom' => 'Saisissez le prénom.', 'nom' => 'Saisissez le nom.', 'fonction' => 'Saisissez la fonction.'] as $nom => $message) {
                if ($champ($nom) === '') {
                    $erreurs[$nom] = $message;
                }
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, '@'.$domaine)) {
                $erreurs['email'] = 'Saisissez une adresse @'.$domaine.'.';
            } elseif ($utilisateurs->findOneBy(['email' => $email])) {
                $erreurs['email'] = 'Un compte existe déjà avec cette adresse.';
            }
            if (!isset(Utilisateur::ROLES[$champ('role')])) {
                $erreurs['role'] = 'Choisissez un rôle.';
            }
            if ($departement === null) {
                $erreurs['departement'] = 'Choisissez un département.';
            }
            $motDePasse = $champ('motDePasse');
            if (!preg_match('/^(?=.*\d).{8,}$/', $motDePasse)) {
                $erreurs['motDePasse'] = '8 caractères minimum, dont au moins 1 chiffre.';
            }

            if (!$erreurs) {
                $utilisateur = (new Utilisateur())
                    ->setPrenom($champ('prenom'))
                    ->setNom($champ('nom'))
                    ->setEmail($email)
                    ->setTelephone($champ('telephone') ?: null)
                    ->setFonction($champ('fonction'))
                    ->setRole($champ('role'))
                    ->setDepartement($departement)
                    ->setFacilities(isset($saisie['facilities']))
                    ->setAccesRepertoire(isset($saisie['accesRepertoire']))
                    ->setMotDePasseProvisoire(true);
                $utilisateur->setMotDePasse($hasher->hashPassword($utilisateur, $motDePasse));
                if (isset($saisie['compteMenuesDepenses'])) {
                    $utilisateur->ouvrirCompteMenuesDepenses($utilisateurs->prochainNumeroCompteMd());
                }
                $em->persist($utilisateur);
                $em->flush();

                if ($estResponsable) {
                    $responsables->designer($departement, $utilisateur, $this->getUser());
                    $utilisateur->setN1DuResponsable($n1);
                    $em->flush();
                }
                $journal->noter('Création d\'un compte par l\'administrateur', $email);

                return $this->render('utilisateur/identifiants.html.twig', ['u' => $utilisateur, 'motDePasse' => $motDePasse, 'nouveau' => true]);
            }
        }

        return $this->render('utilisateur/nouveau.html.twig', [
            'saisie' => $saisie,
            'erreurs' => $erreurs,
            'roles' => Utilisateur::ROLES,
            'departements' => $departements->findBy([], ['nom' => 'ASC']),
            'responsables' => $utilisateurs->findResponsables(),
            'domaine' => $domaine,
            'motDePasseSuggere' => $saisie['motDePasse'] ?? $this->motDePasseProvisoire(),
        ]);
    }

    #[Route('/utilisateurs/{id}/reinitialiser', name: 'utilisateur_reinitialiser', methods: ['POST'])]
    public function reinitialiser(Request $request, Utilisateur $utilisateur, UserPasswordHasherInterface $hasher, EntityManagerInterface $em, Journal $journal): Response
    {
        $motDePasse = trim((string) $request->request->get('motDePasse'));
        if (!$this->isCsrfTokenValid('reinitialiser'.$utilisateur->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Recommencez.');

            return $this->redirectToRoute('utilisateur_modifier', ['id' => $utilisateur->getId()]);
        }
        if (!preg_match('/^(?=.*\d).{8,}$/', $motDePasse)) {
            $this->addFlash('error', 'Le mot de passe provisoire doit faire 8 caractères minimum, dont au moins 1 chiffre.');

            return $this->redirectToRoute('utilisateur_modifier', ['id' => $utilisateur->getId()]);
        }

        $utilisateur->setMotDePasse($hasher->hashPassword($utilisateur, $motDePasse))->setMotDePasseProvisoire(true);
        $em->flush();
        $journal->noter('Réinitialisation du mot de passe', $utilisateur->getEmail());

        return $this->render('utilisateur/identifiants.html.twig', ['u' => $utilisateur, 'motDePasse' => $motDePasse, 'nouveau' => false]);
    }

    #[Route('/utilisateurs/{id}', name: 'utilisateur_modifier', requirements: ['id' => '\d+'])]
    public function modifier(
        Request $request,
        Utilisateur $utilisateur,
        UtilisateurRepository $utilisateurs,
        DepartementRepository $departements,
        EntityManagerInterface $em,
        Journal $journal,
        Circuit $circuit,
    ): Response {
        $erreurs = [];

        if ($request->isMethod('POST')) {
            $champ = fn (string $nom): string => trim((string) $request->request->get($nom, ''));
            $departement = $departements->find((int) $champ('departement'));
            $n1 = $champ('n1') !== '' ? $utilisateurs->find((int) $champ('n1')) : null;
            $resteResponsable = $utilisateur->estResponsable() && $departement === $utilisateur->getDepartement();

            if (!$this->isCsrfTokenValid('utilisateur'.$utilisateur->getId(), $champ('_token'))) {
                $erreurs['formulaire'] = 'Le formulaire a expiré. Recommencez.';
            }
            if ($champ('fonction') === '') {
                $erreurs['fonction'] = 'Saisissez la fonction.';
            }
            if (!isset(Utilisateur::ROLES[$champ('role')])) {
                $erreurs['role'] = 'Choisissez un rôle.';
            } elseif ($resteResponsable && $champ('role') === 'ROLE_DEMANDEUR') {
                $erreurs['role'] = 'Cette personne est responsable de son département : désignez d\'abord un autre responsable.';
            }
            if ($departement === null) {
                $erreurs['departement'] = 'Choisissez un département.';
            }
            if ($resteResponsable && $n1 === $utilisateur) {
                $erreurs['n1'] = 'Un responsable ne peut pas être son propre N+1.';
            }
            if ($utilisateur === $this->getUser() && ($champ('role') !== 'ROLE_ADMIN' || !$request->request->has('actif'))) {
                $erreurs['role'] = 'Vous ne pouvez pas retirer vos propres droits d\'administrateur ni désactiver votre compte.';
            }

            if (!$erreurs) {
                if ($utilisateur->estResponsable() && !$resteResponsable) {
                    $utilisateur->getDepartement()->setResponsable(null);
                }
                $utilisateur->setFonction($champ('fonction'))
                    ->setRole($champ('role'))
                    ->setDepartement($departement)
                    ->setN1DuResponsable($resteResponsable ? $n1 : null)
                    ->setActif($request->request->has('actif'))
                    ->setFacilities($request->request->has('facilities'))
                    ->setAccesRepertoire($request->request->has('accesRepertoire'));

                if ($request->request->has('compteMenuesDepenses') && !$utilisateur->hasCompteMenuesDepenses()) {
                    $utilisateur->ouvrirCompteMenuesDepenses($utilisateur->getNumeroCompteMd() ?? $utilisateurs->prochainNumeroCompteMd());
                } elseif (!$request->request->has('compteMenuesDepenses') && $utilisateur->hasCompteMenuesDepenses()) {
                    $utilisateur->fermerCompteMenuesDepenses();
                }

                $em->flush();
                $journal->noter('Modification du compte utilisateur', $utilisateur->getEmail());
                $circuit->reattribuerN1([$utilisateur], $this->getUser());
                $this->addFlash('success', sprintf('Le compte de %s a été mis à jour.', $utilisateur->getNomComplet()));

                return $this->redirectToRoute('utilisateurs');
            }
        }

        return $this->render('utilisateur/modifier.html.twig', [
            'u' => $utilisateur,
            'departements' => $departements->findBy([], ['nom' => 'ASC']),
            'responsables' => $utilisateurs->findResponsables(),
            'roles' => Utilisateur::ROLES,
            'erreurs' => $erreurs,
            'motDePasseSuggere' => $this->motDePasseProvisoire(),
        ]);
    }

    private function motDePasseProvisoire(): string
    {
        $lettres = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        $motDePasse = 'Fin-';
        for ($i = 0; $i < 6; ++$i) {
            $motDePasse .= $lettres[random_int(0, strlen($lettres) - 1)];
        }

        return $motDePasse.random_int(10, 99);
    }
}
```


L'administrateur modifie la fonction, le rôle, le département (et, pour un responsable, son propre N+1), et coche :

- **Compte actif** : décoché = la personne ne peut plus se connecter (ses anciennes signatures restent valables) ;
- **Membre de Facilities** : la personne voit « Achats à traiter », confirme les achats et tire la FED finale ;
- **Compte menues dépenses** : un numéro `CMD-2026-00X` est attribué à la première ouverture et conservé si on le ferme puis le rouvre.

Règles vérifiées : le N+1 d'un responsable n'est pas lui-même, un responsable ne redevient pas simple demandeur, et l'administrateur ne peut pas se retirer ses propres droits (sinon plus personne ne pourrait administrer).

### `AdministrationController` : départements et journal

```php
<?php

namespace App\Controller;

use App\Entity\Departement;
use App\Repository\DepartementRepository;
use App\Repository\JournalAuditRepository;
use App\Repository\UtilisateurRepository;
use App\Service\Journal;
use App\Service\Responsables;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class AdministrationController extends AbstractController
{
    #[Route('/departements', name: 'departements')]
    public function departements(
        Request $request,
        DepartementRepository $departements,
        UtilisateurRepository $utilisateurs,
        EntityManagerInterface $em,
        Journal $journal,
    ): Response {
        $erreur = null;

        if ($request->isMethod('POST')) {
            $nom = trim((string) $request->request->get('nom'));
            if (!$this->isCsrfTokenValid('departement', (string) $request->request->get('_token'))) {
                $erreur = 'Le formulaire a expiré. Recommencez.';
            } elseif (mb_strlen($nom) < 2) {
                $erreur = 'Saisissez le nom du département.';
            } elseif ($departements->findOneBy(['nom' => $nom])) {
                $erreur = 'Ce département existe déjà.';
            } else {
                $em->persist(new Departement($nom));
                $em->flush();
                $journal->noter('Création du département', $nom);
                $this->addFlash('success', sprintf('Département « %s » ajouté.', $nom));

                return $this->redirectToRoute('departements');
            }
        }

        $membres = [];
        foreach ($departements->findAll() as $departement) {
            $membres[$departement->getId()] = $utilisateurs->findBy(['departement' => $departement, 'actif' => true], ['nom' => 'ASC']);
        }

        return $this->render('admin/departements.html.twig', [
            'departements' => $departements->findBy([], ['nom' => 'ASC']),
            'membres' => $membres,
            'erreur' => $erreur,
        ]);
    }

    #[Route('/departements/{id}', name: 'departement_modifier', methods: ['POST'])]
    public function modifierDepartement(
        Request $request,
        Departement $departement,
        DepartementRepository $departements,
        UtilisateurRepository $utilisateurs,
        Journal $journal,
        Responsables $responsables,
    ): Response {
        $nom = trim((string) $request->request->get('nom'));
        $idResponsable = (string) $request->request->get('responsable');
        $responsable = $idResponsable !== '' ? $utilisateurs->find((int) $idResponsable) : null;
        $homonyme = $departements->findOneBy(['nom' => $nom]);

        if (!$this->isCsrfTokenValid('departement'.$departement->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Recommencez.');
        } elseif (mb_strlen($nom) < 2 || ($homonyme && $homonyme !== $departement)) {
            $this->addFlash('error', 'Nom de département vide ou déjà utilisé.');
        } elseif ($responsable && ($responsable->getDepartement() !== $departement || !$responsable->isActif())) {
            $this->addFlash('error', 'Le responsable doit être un membre actif de ce département.');
        } else {
            $departement->setNom($nom);
            $reattribuees = $responsables->designer($departement, $responsable, $this->getUser());
            $journal->noter('Modification du département', $nom);

            $message = sprintf('Département « %s » enregistré.', $nom);
            if ($reattribuees > 0) {
                $message .= sprintf(' %d FED en attente transmise(s) au nouveau N+1.', $reattribuees);
            }
            if ($responsable && $responsable->getN1() === null) {
                $message .= sprintf(' Indiquez maintenant le N+1 de %s (par exemple la Direction Générale) dans sa fiche utilisateur.', $responsable->getNomComplet());
            }
            $this->addFlash('success', $message);
        }

        return $this->redirectToRoute('departements');
    }

    #[Route('/journal', name: 'journal')]
    public function journal(JournalAuditRepository $journal): Response
    {
        return $this->render('admin/journal.html.twig', [
            'entrees' => $journal->findBy([], ['le' => 'DESC'], 500),
        ]);
    }
}
```


### `AccueilController` : le tableau de bord

```php
<?php

namespace App\Controller;

use App\Entity\Demande;
use App\Entity\Utilisateur;
use App\Repository\DemandeRepository;
use App\Service\Circuit;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class AccueilController extends AbstractController
{
    #[Route('/', name: 'accueil')]
    public function index(DemandeRepository $demandes, Circuit $circuit): Response
    {
        /** @var Utilisateur $moi */
        $moi = $this->getUser();

        $enCours = $demandes->createQueryBuilder('d')
            ->where('d.demandeur = :moi')->andWhere("d.statut NOT IN ('cloturee', 'rejetee')")
            ->setParameter('moi', $moi);
        $achats = $demandes->requeteVisibles($moi)->andWhere("d.statut IN ('md_achat', 'bc_achat')");
        $engagees = $demandes->requeteVisibles($moi)->andWhere("d.statut != 'rejetee'");
        $aTraiter = array_filter($demandes->findCandidatesATraiter($moi), fn (Demande $d) => $circuit->estActeurAttendu($d, $moi));

        return $this->render('accueil/index.html.twig', [
            'nbEnCours' => $demandes->compter($enCours),
            'nbATraiter' => count($aTraiter),
            'nbAchats' => $demandes->compter($achats),
            'montantEngage' => $demandes->sommeMontantValide($engagees),
            'recentes' => $demandes->requeteVisibles($moi)->setMaxResults(8)->getQuery()->getResult(),
        ]);
    }
}
```


Quatre indicateurs (mes demandes en cours, à traiter par moi, achats en cours, montant validé) et les 8 dernières demandes visibles.

### Les droits d'accès (`security.yaml`)

```yaml
    access_control:
        - { path: ^/(connexion|inscription|deconnexion|espace-responsables), roles: PUBLIC_ACCESS }
        - { path: ^/(utilisateurs|departements|journal), roles: ROLE_ADMIN }
        - { path: ^/, roles: ROLE_USER }
```


`/utilisateurs`, `/departements` et `/journal` sont réservés à l'administrateur. `/deconnexion` est public pour éviter un piège : sans cela, un visiteur non connecté qui ouvrait `/deconnexion` était renvoyé vers la connexion, puis **déconnecté juste après s'être connecté**.

---

## 5. L'affichage (Twig)

### Les macros : `templates/demande/_macros.html.twig`

```twig
{% macro signature(visa, attente, integre) %}
    {% if visa %}
        {% set image = image_signature(visa.signataire) %}
        <div class="sign-box">
            {% if image %}<img src="{{ image }}" alt="Signature de {{ visa.signataire.nomComplet }}">{% else %}Signature illisible{% endif %}
        </div>
        <div class="sign-meta">{{ visa.signataire.nomComplet }} · {{ visa.signeLe|date('d/m/Y à H:i') }}{% if visa.reprise %} · signature reprise{% endif %}</div>
        {% if integre %}
            <div class="verrou" title="Empreinte SHA-256 : {{ visa.empreinte }}">Signé et verrouillé</div>
        {% else %}
            <div class="verrou casse" title="Empreinte SHA-256 : {{ visa.empreinte }}">Modifié après signature !</div>
        {% endif %}
    {% else %}
        <div class="sign-box">{{ attente }}</div>
        <div class="sign-meta">&nbsp;</div>
    {% endif %}
{% endmacro %}

{% macro motif(d, action, bouton, titre, exemple) %}
    <details class="refus-form">
        <summary>{{ titre }}</summary>
        <form method="post" action="{{ path('demande_action', {id: d.id, action: action}) }}" class="refus-form">
            <input type="hidden" name="_token" value="{{ csrf_token('action' ~ d.id) }}">
            <label for="motif-{{ action }}" class="petit muted">Motif (obligatoire, transmis par notification) *</label>
            <textarea class="input" id="motif-{{ action }}" name="motif" rows="3" minlength="10" required placeholder="{{ exemple }}"></textarea>
            <div><button class="btn btn-danger btn-petit">{{ bouton }}</button></div>
        </form>
    </details>
{% endmacro %}

{% macro tableau(demandes, vide) %}
    <div class="table-wrap">
        <table id="tableDemandes">
            <thead>
            <tr>
                <th>Référence</th>
                <th>Objet</th>
                <th>Demandeur</th>
                <th>Type</th>
                <th class="num">Montant</th>
                <th>Statut</th>
                <th>Date</th>
            </tr>
            </thead>
            <tbody>
            {% for d in demandes %}
                <tr>
                    <td><a href="{{ path('demande', {id: d.id}) }}" class="ref">{{ d.reference }}</a></td>
                    <td><a href="{{ path('demande', {id: d.id}) }}">{{ d.objet }}</a></td>
                    <td>{{ d.demandeur.nomComplet }}</td>
                    <td>{{ d.typeLibelle }}</td>
                    <td class="num">{{ d.montant|fcfa }}</td>
                    <td>
                        <span class="badge {{ d.statutClasse }}">{{ d.statutLibelle }}</span>
                        {% if d.estFinale and d.statut in ['md_achat', 'bc_achat'] and d.estEnRetard %}<span class="badge b-danger">En retard</span>{% endif %}
                    </td>
                    <td>{{ d.creeLe|date('d/m/Y') }}</td>
                </tr>
            {% else %}
                <tr><td colspan="7" class="vide">{{ vide }}</td></tr>
            {% endfor %}
            </tbody>
        </table>
    </div>
{% endmacro %}
```


Une **macro** est une petite fonction Twig réutilisable :

- `signature(visa, attente, integre)` : la case de signature. Si le visa existe → l'image, le nom, la date et « Signé et verrouillé » (ou en rouge « Modifié après signature ! »). Sinon → le texte d'attente.
- `motif(...)` : le bouton « Rejeter » ou « Retourner ». La balise HTML `<details>` ouvre et ferme la zone du motif **sans JavaScript**.
- `tableau(...)` : le tableau des demandes, utilisé par la liste, « À traiter », « Achats » et le tableau de bord.

### La FED à remplir : `templates/demande/formulaire.html.twig`

```twig
{% extends 'base.html.twig' %}

{% block title %}{{ correction ? 'Corriger la demande' : 'Nouvelle demande' }}{% endblock %}

{% block javascripts %}
    <script src="{{ asset('js/fed.js') }}" defer></script>
{% endblock %}

{% block body %}
    {% set moi = app.user %}
    <div class="page-head">
        <div>
            <h1>{{ correction ? 'Corriger la demande' : 'Nouvelle demande' }}</h1>
            {% if moi.n1 or d.validateur %}
                <p class="muted">Une fois signée, la fiche sera transmise à <b data-nom-validateur>{{ (d.validateur ?? moi.n1).nomComplet }}</b> pour validation.</p>
            {% else %}
                <p class="muted">Vous n'avez pas de N+1 : choisissez dans la case « Signature Manager » la personne qui validera votre FED (<b data-nom-validateur>à choisir</b>).</p>
            {% endif %}
        </div>
    </div>

    {% if correction and d.motifRejet %}
        <div class="alert alert-error">
            <b>Motif du rejet{{ d.rejetePar ? ' par ' ~ d.rejetePar.nomComplet }}</b>
            <p>« {{ d.motifRejet }} »</p>
        </div>
    {% endif %}
    {% if erreurs.formulaire is defined %}<div class="alert alert-error">{{ erreurs.formulaire }}</div>{% endif %}

    <form method="post" enctype="multipart/form-data" class="pile" id="formulaireFed" novalidate>
        <input type="hidden" name="_token" value="{{ csrf_token('fed') }}">

        <div class="card type-card sans-survol">
            <b>Type de demande *</b>
            <div class="tranches">
                <label class="tranche">
                    <input type="radio" name="type" value="menue" {{ d.type == 'menue' ? 'checked' }} {{ moi.compteMenuesDepenses ? '' : 'disabled' }}> Menue dépense
                </label>
                <label class="tranche">
                    <input type="radio" name="type" value="bc" {{ d.type == 'bc' ? 'checked' }}> Bon de commande
                </label>
            </div>
            <p class="hint">Dans tous les cas, la FED ci-dessous est obligatoire. Plafond des menues dépenses : {{ constant('App\\Entity\\Demande::PLAFOND_MENUE')|fcfa }} ; au-delà, bon de commande.</p>
            {% if moi.compteMenuesDepenses %}
                <p class="hint">Compte menues dépenses n° <b>{{ moi.numeroCompteMd }}</b></p>
            {% else %}
                <p class="hint">Vous n'avez pas de compte menues dépenses : demandez son ouverture à l'administrateur pour effectuer une menue dépense.</p>
            {% endif %}
            <p class="hint hint-warn" id="alertePlafond" data-plafond="{{ constant('App\\Entity\\Demande::PLAFOND_MENUE') }}"></p>
            {% if erreurs.type is defined %}<p class="erreur">{{ erreurs.type }}</p>{% endif %}
        </div>

        <div class="fiche">
            <div class="fiche-head">
                <span class="fiche-code">05SUP02V03</span>
                <span class="fiche-title">Fiche d'engagement de dépenses</span>
                <span class="ref">{{ d.reference }}</span>
            </div>
            <div class="fiche-section">Demandeur</div>
            <div class="fiche-grid">
                <div class="fiche-cell"><span>Date</span><b>{{ 'now'|date('d/m/Y') }}</b></div>
                <div class="fiche-cell">
                    <label for="objet">Objet *</label>
                    <input class="input" id="objet" name="objet" value="{{ d.objet }}" maxlength="255" placeholder="Ex. Remplacement des néons du hall">
                    {% if erreurs.objet is defined %}<span class="erreur">{{ erreurs.objet }}</span>{% endif %}
                </div>
                <div class="fiche-cell"><span>Demandeur</span><b>{{ moi.nomComplet }}</b></div>
                <div class="fiche-cell"><span>Département</span><b>{{ moi.departement }}</b></div>
                <div class="fiche-cell"><span>Fonction</span><b>{{ moi.fonction }}</b></div>
                <div class="fiche-cell"><span>Référence N°</span><b>{{ d.reference }}</b></div>
                <div class="fiche-cell">
                    <span>Pro-forma *</span>
                    <div class="radio-row">
                        <label><input type="radio" name="proformaJointe" value="oui" {{ d.proformaJointe ? 'checked' }}> Oui</label>
                        <label><input type="radio" name="proformaJointe" value="non" {{ not d.proformaJointe ? 'checked' }}> Non</label>
                    </div>
                    <div id="zoneProforma" {{ d.proformaJointe ? '' : 'hidden' }}>
                        {% if d.fichierProforma %}
                            <p class="hint">Fichier déjà joint : {{ d.fichierProforma }} (choisissez un fichier pour le remplacer)</p>
                        {% endif %}
                        <input class="input" type="file" name="fichierProforma" accept=".pdf,.jpg,.jpeg,.png">
                        <span class="aide">PDF, JPG ou PNG · 5 Mo maximum</span>
                    </div>
                    {% if erreurs.fichierProforma is defined %}<span class="erreur">{{ erreurs.fichierProforma }}</span>{% endif %}
                </div>
                <div class="fiche-cell">
                    <label for="montantEstime">Montant estimé</label>
                    <input class="input" id="montantEstime" readonly tabindex="-1" value="{{ d.montantEstime ? d.montantEstime|fcfa : '' }}" placeholder="Calculé à partir des pro-formas">
                </div>
                <div class="fiche-cell full">
                    <label for="precisions">Précisions (facultatif)</label>
                    <textarea class="input" id="precisions" name="precisions" rows="2" placeholder="Urgence, lieu de livraison…">{{ d.precisions }}</textarea>
                </div>
            </div>
            <div class="fiche-signs">
                <div class="fiche-sign">
                    <h3>Signature Demandeur *</h3>
                    <div class="sign-box">Votre signature enregistrée sera apposée ici à l'envoi</div>
                </div>
                <div class="fiche-sign">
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
                </div>
            </div>

            <div class="fiche-section trait">Validation (1) de la demande par RAL/HF</div>
            <div class="fiche-grid">
                <div class="fiche-cell"><span>Fonction</span><b>{{ raf ? raf.fonction|upper : '—' }}</b></div>
                <div class="fiche-cell"><span>Nom-Prénom</span><b>{{ raf ? raf.nomComplet|upper : '—' }}</b></div>
                <div class="fiche-cell full">
                    <span>Montant achat</span>
                    <div class="tranches" id="tranches">
                        {% for i, libelle in constant('App\\Entity\\Demande::TRANCHES') %}
                            <span class="tranche {{ d.montantEstime and i == d.tranche ? 'on' }}" data-tranche="{{ i }}">{{ libelle }}</span>
                        {% endfor %}
                    </div>
                </div>
                {% for i in 0..2 %}
                    {% set pf = d.proformas[i] ?? {fournisseur: '', reference: '', montant: 0} %}
                    <div class="fiche-cell full">
                        <div class="pf-row" data-proforma="{{ i }}">
                            <div>
                                <label for="pf{{ i }}f">Proforma {{ i + 1 }}{{ i == 0 ? ' *' }}</label>
                                <input class="input" id="pf{{ i }}f" list="listeFournisseurs" name="proformas[{{ i }}][fournisseur]" value="{{ pf.fournisseur }}" placeholder="Fournisseur">
                            </div>
                            <div>
                                <label for="pf{{ i }}r">Réf N°</label>
                                <input class="input" id="pf{{ i }}r" readonly tabindex="-1" value="{{ pf.reference }}" data-reference="{{ d.reference }}-PF{{ i + 1 }}" placeholder="Attribuée automatiquement">
                            </div>
                            <div>
                                <label for="pf{{ i }}m">Montant (FCFA){{ i == 0 ? ' *' }}</label>
                                <input class="input" id="pf{{ i }}m" name="proformas[{{ i }}][montant]" inputmode="numeric" value="{{ pf.montant ? pf.montant|number_format(0, ',', ' ') : '' }}" placeholder="0" data-montant>
                            </div>
                        </div>
                        {% if i == 0 and erreurs.proformas is defined %}<span class="erreur">{{ erreurs.proformas }}</span>{% endif %}
                    </div>
                {% endfor %}
                <div class="fiche-cell full"><span>Réserve</span><b class="muted">Réservée au RAL/HF</b></div>
                <div class="fiche-cell full"><span>Date</span><b>—</b></div>
            </div>
            <div class="fiche-signs single">
                <div class="fiche-sign"><h3>Signature</h3><div class="sign-box">Réservée au RAL/HF</div></div>
            </div>

            <div class="fiche-section trait">Validation (2) de la demande par CFO</div>
            <div class="fiche-grid">
                <div class="fiche-cell"><span>Fonction</span><b>{{ cfo ? cfo.fonction|upper : '—' }}</b></div>
                <div class="fiche-cell"><span>Nom-Prénom</span><b>{{ cfo ? cfo.nomComplet|upper : '—' }}</b></div>
                <div class="fiche-cell full"><span>Proforma retenue · Montant en chiffre · Montant en lettre · Réserve · Date</span><b class="muted">Réservés au CFO</b></div>
            </div>
            <div class="fiche-signs single">
                <div class="fiche-sign"><h3>Signature</h3><div class="sign-box">Réservée au CFO</div></div>
            </div>
        </div>

        <datalist id="listeFournisseurs">
            {% for f in repertoire %}<option value="{{ f.nom }}">{{ f.domaine }}</option>{% endfor %}
        </datalist>

        <div class="form-actions actions">
            <a class="btn btn-ghost" href="{{ correction ? path('demande', {id: d.id}) : path('demandes') }}">Annuler</a>
            <button class="btn btn-primary">Signer et transmettre au N+1 →</button>
        </div>
    </form>
{% endblock %}
```


La mise en page reprend la FED Word (05SUP02V03) comme la maquette : partie Demandeur, cases de signature, puis les blocs RAL/HF et CFO. Les pro-formas sont saisies **par le demandeur** dans le bloc RAL/HF, comme décidé pour la maquette ; les cases réservées aux autres sont grisées. La case « Signature Demandeur » n'a pas de zone de dessin : la signature enregistrée est apposée au clic sur « Signer et transmettre ».

### La fiche d'une demande : `templates/demande/detail.html.twig`

```twig
{% extends 'base.html.twig' %}
{% import 'demande/_macros.html.twig' as m %}

{% block title %}{{ d.reference }}{% endblock %}

{% block javascripts %}
    <script src="{{ asset('js/demande.js') }}" defer></script>
{% endblock %}

{% block body %}
    {% set moi = app.user %}
    {% set jeton = csrf_token('action' ~ d.id) %}
    {% set enRetard = d.statut in ['md_achat', 'bc_achat'] and d.estEnRetard %}

    <div class="page-head">
        <div>
            <h1>{{ d.objet }}</h1>
            <p>
                <span class="badge {{ d.statutClasse }}">{{ d.statutLibelle }}</span>
                <span class="badge b-neutral">{{ d.typeLibelle }}</span>
                <span class="ref">{{ d.reference }}{{ d.version > 1 ? ' · version ' ~ d.version }}</span>
            </p>
        </div>
        <div class="groupe-boutons">
            {% if peutTirerPdf %}
                <a class="btn btn-ghost" href="{{ path('demande_pdf', {id: d.id}) }}">{{ d.estFinale ? 'Tirer la FED (PDF)' : 'PDF' }}</a>
            {% elseif d.estFinale %}
                <span class="badge b-neutral" title="Toutes les validations sont franchies : la FED finale est réservée au service Facilities">FED finale réservée à Facilities</span>
            {% endif %}
            {% if d.statut == 'rejetee' and d.demandeur == moi %}
                <a class="btn btn-primary" href="{{ path('demande_corriger', {id: d.id}) }}">Corriger et renvoyer</a>
            {% endif %}
        </div>
    </div>

    {% if d.statut == 'rejetee' %}
        <div class="alert alert-error">
            <b>Demande rejetée{{ d.rejetePar ? ' par ' ~ d.rejetePar.nomComplet }}</b>
            <p>« {{ d.motifRejet }} »</p>
        </div>
    {% elseif d.statut == 'cloturee' %}
        <div class="alert alert-success">
            <b>Demande clôturée{{ d.comptaNumero ? ' · fiche de menues dépenses visée (référence N° ' ~ d.comptaNumero ~ ')' }}</b>
            <p>FED validée pour {{ d.montant|fcfa }} · achat effectué {{ d.dateAchat ? 'le ' ~ d.dateAchat|date('d/m/Y à H:i') }}.</p>
        </div>
    {% elseif acteur %}
        <div class="alert alert-warning">
            <b>Cette demande attend votre action</b>
            <p>
                {% if d.statut == 'attente_n1' %}Cliquez sur « Valider » : votre signature enregistrée est apposée automatiquement dans la case « Signature Manager ». Ou rejetez-la en indiquant le motif.
                {% elseif d.statut == 'attente_raf' %}Les parties Demandeur et Manager sont en lecture seule. Ajoutez une réserve si besoin et signez, ou retournez la fiche au N+1.
                {% elseif d.statut == 'attente_cfo' %}Choisissez la pro-forma retenue, confirmez le montant et signez, ou retournez la fiche au RAL/HF.
                {% elseif d.statut in ['md_raf', 'md_dc', 'md_dg'] %}La FED est validée. Signez la fiche de menues dépenses, ou rejetez-la avec un motif.
                {% elseif d.statut == 'md_compta' %}Renseignez l'évolution budgétaire, l'imputation et les justificatifs en bas de la fiche, puis visez.
                {% elseif d.statut == 'bc_compta' %}Complétez le bon de commande en bas de page, puis délivrez-le à Facilities. Le délai d'achat de 72 h démarre à la délivrance.
                {% else %}Tirez la FED (PDF), effectuez l'achat avant le {{ d.echeanceAchat|date('d/m/Y à H:i') }}, puis confirmez-le dans le cadre « Traitement de l'achat ».
                {% endif %}
            </p>
        </div>
    {% else %}
        <div class="alert alert-info">
            <b>{{ d.statutLibelle }}</b>
            <p>
                {% if d.statut == 'attente_n1' %}Transmise à {{ d.n1.nomComplet }}{{ d.estValideeParRemplacant ? ', en remplacement de ' ~ d.n1Absent.nomComplet ~ ' (absent),' : (d.demandeur.n1 == d.n1 ? ' (N+1)' : ' (validateur choisi par le demandeur)') }} pour validation.
                {% elseif d.statut in ['md_achat', 'bc_achat'] %}Achat en cours chez Facilities · échéance le {{ d.echeanceAchat|date('d/m/Y à H:i') }}.
                {% else %}La demande suit son circuit de validation.{% endif %}
            </p>
        </div>
    {% endif %}

    {% set etapes = [['attente_n1', 'demandeur', 'FED signée'], ['attente_n1', 'n1', 'FED · N+1'], ['attente_raf', 'raf', 'FED · RAL/HF'], ['attente_cfo', 'cfo', 'FED · CFO']] %}
    {% if d.estMenue %}
        {% set etapes = etapes|merge([['md_raf', 'md_raf', 'MD · RAL/HF'], ['md_dc', 'md_dc', 'MD · Dir. Centrale']]) %}
        {% if d.exigeSignatureDg %}{% set etapes = etapes|merge([['md_dg', 'md_dg', 'MD · Dir. Générale']]) %}{% endif %}
        {% set etapes = etapes|merge([['md_achat', 'achat', 'Achat · Facilities'], ['md_compta', 'compta', 'MD · Comptabilité']]) %}
    {% else %}
        {% set etapes = etapes|merge([['bc_compta', 'bc', 'BC · Comptabilité'], ['bc_achat', 'achat', 'Achat · Facilities']]) %}
    {% endif %}
    <div class="card sans-survol">
        <div class="circuit">
            {% set rejetAffiche = false %}
            {% for etape in etapes %}
                {% set faite = visas[etape[1]] is defined or (etape[1] == 'bc' and d.bcDelivreLe) %}
                {% set rejet = not faite and d.statut == 'rejetee' and not rejetAffiche %}
                {% if rejet %}{% set rejetAffiche = true %}{% endif %}
                <div class="etape {{ faite ? 'faite' : (rejet ? 'rejet' : (d.statut == etape[0] ? 'en-cours')) }}">
                    <span class="numero">{{ faite ? '✓' : (rejet ? '✕' : loop.index) }}</span>
                    {{ rejet ? 'Rejetée' : etape[2] }}
                </div>
            {% endfor %}
        </div>
        {% if d.estMenue %}
            <p class="hint" style="text-align:center">
                {{ d.exigeSignatureDg ? 'Montant ≥ 150 001 FCFA : la signature de la Direction Générale est obligatoire.' : 'Montant inférieur à 150 001 FCFA : la signature de la Direction Générale n\'est pas nécessaire.' }}
            </p>
        {% endif %}
    </div>

    <div class="colonnes">
        <div class="pile">
            {% if d.estFinale %}{% include 'demande/_achat.html.twig' %}{% endif %}
            {% include 'demande/_fed.html.twig' %}
            {% if d.estMenue and (visas.md_raf is defined or d.statut starts with 'md_' or (d.statut == 'cloturee')) %}
                {% include 'demande/_menue.html.twig' %}
            {% endif %}
            {% if not d.estMenue and visas.cfo is defined and d.statut != 'rejetee' %}
                {% include 'demande/_bon_commande.html.twig' %}
            {% endif %}
        </div>

        <div class="pile">
            <div class="card sans-survol">
                <div class="card-head"><h2>Formulaires signés</h2><span class="badge b-success">{{ visas|length }}</span></div>
                <div class="sig-list">
                    {% for niveau, libelle in constant('App\\Entity\\Visa::NIVEAUX') %}
                        {% if visas[niveau] is defined %}
                            {% set visa = visas[niveau] %}
                            <div class="sig-item {{ integrite[niveau] ? '' : 'casse' }}" title="Empreinte SHA-256 : {{ visa.empreinte }}">
                                <b>{{ libelle }}</b>
                                <small>{{ visa.signataire.nomComplet }} · {{ visa.signeLe|date('d/m/Y H:i') }}{{ visa.reprise ? ' · reprise' }}</small>
                                {% if not integrite[niveau] %}<small class="erreur">Modifié après signature</small>{% endif %}
                            </div>
                        {% endif %}
                    {% else %}
                        <p class="muted">Aucune signature.</p>
                    {% endfor %}
                </div>
            </div>

            <div class="card sans-survol">
                <div class="card-head"><h2>Historique</h2></div>
                <div class="timeline">
                    {% for h in historique %}
                        <div class="tl">
                            <b>{{ h.action }}</b>
                            <small>{{ h.auteur.nomComplet }} · {{ h.le|date('d/m/Y à H:i') }}</small>
                            {% if h.commentaire %}<q>{{ h.commentaire }}</q>{% endif %}
                        </div>
                    {% endfor %}
                </div>
            </div>
        </div>
    </div>
{% endblock %}
```


- Le **bandeau** en haut dit en une phrase où en est la demande, et ce que **vous** devez faire si c'est votre tour.
- La **frise des étapes** est construite à partir de la liste `etapes` : chaque élément = `[statut, niveau du visa, libellé]`. Une étape est cochée si son visa existe. Pour une menue dépense, l'étape DG n'apparaît que si le montant l'exige.
- Les blocs sont dans des fichiers séparés (`include`) pour rester lisibles.

### La FED affichée : `templates/demande/_fed.html.twig`

```twig
{% import 'demande/_macros.html.twig' as m %}
<div class="fiche">
    <div class="fiche-head">
        <span class="fiche-code">05SUP02V03</span>
        <span class="fiche-title">Fiche d'engagement de dépenses</span>
        <span class="ref">{{ d.reference }}</span>
    </div>

    <div class="fiche-section">Demandeur</div>
    <div class="fiche-grid">
        <div class="fiche-cell"><span>Date</span><b>{{ d.creeLe|date('d/m/Y') }}</b></div>
        <div class="fiche-cell"><span>Objet</span><b>{{ d.objet }}</b></div>
        <div class="fiche-cell"><span>Demandeur</span><b>{{ d.demandeur.nomComplet }}</b></div>
        <div class="fiche-cell"><span>Département</span><b>{{ d.demandeur.departement }}</b></div>
        <div class="fiche-cell"><span>Fonction</span><b>{{ d.demandeur.fonction }}</b></div>
        <div class="fiche-cell"><span>Référence N°</span><b>{{ d.reference }}</b></div>
        <div class="fiche-cell">
            <span>Pro-forma</span>
            <b>
                {{ d.proformaJointe ? 'Oui' : 'Non' }}
                {% if d.fichierProforma %} · <a href="{{ path('demande_fichier', {id: d.id, nom: d.fichierProforma}) }}" target="_blank">voir la pièce</a>{% endif %}
            </b>
        </div>
        <div class="fiche-cell"><span>Montant estimé</span><b>{{ d.montantEstime|fcfa }}</b></div>
        {% if d.precisions %}<div class="fiche-cell full"><span>Précisions</span><b>{{ d.precisions }}</b></div>{% endif %}
    </div>
    <div class="fiche-signs">
        <div class="fiche-sign">
            <h3>Signature Demandeur</h3>
            {{ m.signature(visas.demandeur ?? null, 'Non signée', integrite.demandeur ?? false) }}
        </div>
        <div class="fiche-sign">
            {% if acteur and d.statut == 'attente_n1' %}
                <h3>Votre validation ({{ d.estValideeParRemplacant ? 'en remplacement de ' ~ d.n1Absent.nomComplet : 'N+1' }}) *</h3>
                <div class="level-form">
                    <div class="sign-box">Votre signature enregistrée sera apposée ici</div>
                    <form method="post" action="{{ path('demande_action', {id: d.id, action: 'valider-n1'}) }}">
                        <input type="hidden" name="_token" value="{{ jeton }}">
                        <button class="btn btn-success">Valider</button>
                    </form>
                    {{ m.motif(d, 'rejeter', 'Rejeter et notifier le demandeur', 'Rejeter', 'Ex. Le montant estimé ne correspond pas à la pro-forma jointe.') }}
                </div>
            {% else %}
                <h3>Signature Manager</h3>
                {% if d.statut == 'rejetee' and visas.n1 is not defined %}
                    <div class="sign-box refus">Rejetée par {{ d.rejetePar ? d.rejetePar.nomComplet : d.n1.nomComplet }}</div>
                {% else %}
                    {{ m.signature(visas.n1 ?? null, 'En attente de ' ~ d.n1.nomComplet, integrite.n1 ?? false) }}
                {% endif %}
                {% if d.estValideeParRemplacant %}
                    <div class="sign-meta">En remplacement de {{ d.n1Absent.nomComplet }} (N+1 absent)</div>
                {% endif %}
            {% endif %}
        </div>
    </div>

    <div class="fiche-section trait">Validation (1) de la demande par RAL/HF</div>
    <div class="fiche-grid">
        <div class="fiche-cell"><span>Fonction</span><b>{{ responsables.raf ? responsables.raf.fonction|upper : '—' }}</b></div>
        <div class="fiche-cell"><span>Nom-Prénom</span><b>{{ responsables.raf ? responsables.raf.nomComplet|upper : '—' }}</b></div>
        <div class="fiche-cell full">
            <span>Montant achat</span>
            <div class="tranches">
                {% for i, libelle in constant('App\\Entity\\Demande::TRANCHES') %}
                    <span class="tranche {{ i == d.tranche ? 'on' }}">{{ i == d.tranche ? '✓ ' }}{{ libelle }}</span>
                {% endfor %}
            </div>
        </div>
        {% for i, pf in d.proformas %}
            <div class="fiche-cell full">
                <div class="pf-row">
                    <div><span>Proforma {{ i + 1 }}</span><b>{{ pf.fournisseur ?: '—' }}</b></div>
                    <div><span>Réf N°</span><b>{{ pf.reference ?: '—' }}</b></div>
                    <div><span>Montant</span><b>{{ pf.montant ? pf.montant|fcfa : '— FCFA' }}</b></div>
                </div>
            </div>
        {% endfor %}
        {% if acteur and d.statut == 'attente_raf' %}
            <div class="fiche-cell full">
                <label for="reserveRaf">Réserve</label>
                <textarea class="input" id="reserveRaf" name="reserve" form="formulaireRaf" rows="2" placeholder="Observations éventuelles (facultatif)"></textarea>
            </div>
            <div class="fiche-cell full"><span>Date</span><b>{{ 'now'|date('d/m/Y') }}</b></div>
        {% else %}
            <div class="fiche-cell full"><span>Réserve</span><b>{{ d.reserveRaf ?: '—' }}</b></div>
            <div class="fiche-cell full"><span>Date</span><b>{{ d.dateRaf ? d.dateRaf|date('d/m/Y') : '—' }}</b></div>
        {% endif %}
    </div>
    <div class="fiche-signs single">
        <div class="fiche-sign">
            <h3>Signature</h3>
            {% if acteur and d.statut == 'attente_raf' %}
                <div class="level-form">
                    <div class="sign-box">Votre signature enregistrée sera apposée ici</div>
                    <form method="post" id="formulaireRaf" action="{{ path('demande_action', {id: d.id, action: 'valider-raf'}) }}">
                        <input type="hidden" name="_token" value="{{ jeton }}">
                        <button class="btn btn-success">Valider et signer</button>
                    </form>
                    {{ m.motif(d, 'retourner-n1', 'Retourner au N+1', 'Retourner au N+1', 'Ex. La pro-forma 2 est illisible, merci de vérifier avec le demandeur.') }}
                </div>
            {% else %}
                {{ m.signature(visas.raf ?? null, d.statut == 'attente_raf' ? 'En attente du RAL/HF' : '—', integrite.raf ?? false) }}
            {% endif %}
        </div>
    </div>

    <div class="fiche-section trait">Validation (2) de la demande par CFO</div>
    <div class="fiche-grid">
        <div class="fiche-cell"><span>Fonction</span><b>{{ responsables.cfo ? responsables.cfo.fonction|upper : '—' }}</b></div>
        <div class="fiche-cell"><span>Nom-Prénom</span><b>{{ responsables.cfo ? responsables.cfo.nomComplet|upper : '—' }}</b></div>
        {% if acteur and d.statut == 'attente_cfo' %}
            <div class="fiche-cell full">
                <label for="proforma">Proforma retenue *</label>
                <select class="input" id="proforma" name="proforma" form="formulaireCfo" data-remplit="#montantCfo">
                    {% for i, pf in d.proformas %}
                        {% if pf.fournisseur %}
                            <option value="{{ i }}" data-montant="{{ pf.montant }}" {{ i == d.indexMoinsDisante ? 'selected' }}>Proforma {{ i + 1 }} – {{ pf.fournisseur }} (Réf. {{ pf.reference }}) – {{ pf.montant|fcfa }}</option>
                        {% endif %}
                    {% endfor %}
                </select>
            </div>
            <div class="fiche-cell full">
                <label for="montantCfo">Montant en chiffre (FCFA) *</label>
                <input class="input" id="montantCfo" name="montant" form="formulaireCfo" inputmode="numeric" data-montant value="{{ d.proformas[d.indexMoinsDisante].montant|number_format(0, ',', ' ') }}">
            </div>
            <div class="fiche-cell full">
                <span>Montant en lettre</span>
                <b id="lettresCfo" class="muted">Rempli automatiquement à la validation, à partir du montant en chiffre</b>
            </div>
            <div class="fiche-cell full">
                <label for="reserveCfo">Réserve</label>
                <textarea class="input" id="reserveCfo" name="reserve" form="formulaireCfo" rows="2" placeholder="Observations éventuelles (facultatif)"></textarea>
            </div>
            <div class="fiche-cell full"><span>Date</span><b>{{ 'now'|date('d/m/Y') }}</b></div>
        {% else %}
            {% set retenue = d.proformaRetenue is not null ? d.proformas[d.proformaRetenue] : null %}
            <div class="fiche-cell full"><span>Proforma retenue</span><b>{{ retenue ? 'Proforma ' ~ (d.proformaRetenue + 1) ~ ' – ' ~ retenue.fournisseur ~ ' (Réf. ' ~ retenue.reference ~ ')' : '—' }}</b></div>
            <div class="fiche-cell full"><span>Montant en chiffre</span><b>{{ d.montantValide ? d.montantValide|fcfa : '—' }}</b></div>
            <div class="fiche-cell full"><span>Montant en lettre</span><b>{{ d.montantLettres ?: '—' }}</b></div>
            <div class="fiche-cell full"><span>Réserve</span><b>{{ d.reserveCfo ?: '—' }}</b></div>
            <div class="fiche-cell full"><span>Date</span><b>{{ d.dateCfo ? d.dateCfo|date('d/m/Y') : '—' }}</b></div>
        {% endif %}
    </div>
    <div class="fiche-signs single">
        <div class="fiche-sign">
            <h3>Signature</h3>
            {% if acteur and d.statut == 'attente_cfo' %}
                <div class="level-form">
                    <div class="sign-box">Votre signature enregistrée sera apposée ici</div>
                    <form method="post" id="formulaireCfo" action="{{ path('demande_action', {id: d.id, action: 'valider-cfo'}) }}">
                        <input type="hidden" name="_token" value="{{ jeton }}">
                        <button class="btn btn-success">Valider et signer</button>
                    </form>
                    {{ m.motif(d, 'retourner-raf', 'Retourner au RAL/HF', 'Retourner au RAL/HF', 'Ex. Merci de joindre une troisième pro-forma.') }}
                </div>
            {% else %}
                {{ m.signature(visas.cfo ?? null, d.statut == 'attente_cfo' ? 'En attente du CFO' : '—', integrite.cfo ?? false) }}
            {% endif %}
        </div>
    </div>
</div>
```


L'attribut HTML `form="formulaireRaf"` permet à un champ (la réserve) d'appartenir à un formulaire placé **ailleurs** dans la page (près du bouton de signature). Cela garde la mise en page de la FED intacte sans imbriquer de formulaire dans la grille.

### La fiche de menues dépenses : `templates/demande/_menue.html.twig`

```twig
{% import 'demande/_macros.html.twig' as m %}
{% set saisieCompta = acteur and d.statut == 'md_compta' %}
<div class="fiche">
    <div class="fiche-head">
        <span class="fiche-code">Version 01</span>
        <span class="fiche-title">Fiche de menues dépenses</span>
        <span class="ref">{{ d.reference }}</span>
    </div>
    <div class="fiche-cell full">
        <span>Référence de la demande N° <i>(renseignée par la Comptabilité, numéro d'ordre suivant la chronologie des dépenses)</i></span>
        <b>{{ d.comptaNumero ?: '—' }}</b>
    </div>

    <div class="fiche-section">1. Identification de la demande <i>(à renseigner par le demandeur)</i></div>
    <div class="fiche-grid">
        <div class="fiche-cell"><span>Département</span><b>{{ d.demandeur.departement }}</b></div>
        <div class="fiche-cell"><span>Date</span><b>{{ d.creeLe|date('d/m/Y') }}</b></div>
        <div class="fiche-cell"><span>Auteur</span><b>{{ d.demandeur.nomComplet }}</b></div>
        <div class="fiche-cell"><span>Numéro de compte de dépenses</span><b>{{ d.numeroCompteMd ?: '—' }}</b></div>
        <div class="fiche-cell"><span>Montant <i>(validé par le CFO sur la FED)</i></span><b>{{ d.montant|fcfa }}</b></div>
        <div class="fiche-cell"><span>Objet</span><b>{{ d.objet }}</b></div>
    </div>
    <div class="fiche-signs single">
        <div class="fiche-sign">
            <h3>Signature du demandeur</h3>
            {{ m.signature(visas.demandeur ?? null, 'Non signée', integrite.demandeur ?? false) }}
        </div>
    </div>

    <div class="fiche-section">2. Validation de la hiérarchie</div>
    <div class="table-wrap">
        <table>
            <thead><tr><th></th><th>Nom et Prénoms</th><th>Date</th><th>Signature</th></tr></thead>
            <tbody>
            {% for ligne in [['md_raf', 'Responsable Achats et Moyens Généraux', responsables.raf], ['md_dc', 'Direction Centrale', responsables.cfo], ['md_dg', 'Direction Générale', responsables.dg]] %}
                {% set visa = visas[ligne[0]] ?? null %}
                <tr>
                    <td><b>{{ ligne[1] }}</b></td>
                    <td>{{ visa ? visa.signataire.nomComplet|upper : (ligne[2] ? ligne[2].nomComplet|upper : '—') }}</td>
                    <td>{{ visa ? visa.signeLe|date('d/m/Y H:i') }}</td>
                    <td>
                        {% if visa %}
                            {% set image = image_signature(visa.signataire) %}
                            {% if image %}<img class="sig-mini" src="{{ image }}" alt="Signature de {{ visa.signataire.nomComplet }}">{% endif %}
                            <span class="verrou {{ integrite[ligne[0]] ? '' : 'casse' }}">{{ integrite[ligne[0]] ? 'Signé et verrouillé' : 'Modifié après signature !' }}</span>
                        {% elseif ligne[0] == 'md_dg' and not d.exigeSignatureDg %}
                            <span class="muted">Non requise (&lt; 150 001 FCFA)</span>
                        {% elseif d.statut == ligne[0] %}
                            <span class="badge b-warning">En attente</span>
                        {% else %}
                            <span class="muted">—</span>
                        {% endif %}
                    </td>
                </tr>
            {% endfor %}
            </tbody>
        </table>
    </div>
    {% if acteur and d.statut in ['md_raf', 'md_dc', 'md_dg'] %}
        <div class="level-form marge">
            <h3>Votre validation *</h3>
            <form method="post" action="{{ path('demande_action', {id: d.id, action: 'signer-menue'}) }}">
                <input type="hidden" name="_token" value="{{ jeton }}">
                <button class="btn btn-success">Signer et valider</button>
                <span class="aide">Votre signature enregistrée est apposée dans le tableau ci-dessus.</span>
            </form>
            {{ m.motif(d, 'rejeter', 'Rejeter et notifier le demandeur', 'Rejeter', 'Ex. Dépense non prévue au budget de ce mois.') }}
        </div>
    {% endif %}
    <p class="fiche-note">La copie de cette fiche doit être jointe au bordereau de retrait et archivée à la caisse.</p>

    <div class="fiche-section">3. Évolution budgétaire</div>
    <div class="fiche-grid">
        {% if saisieCompta %}
            <div class="fiche-cell">
                <label for="budgetPrevisionnel">Budget prévisionnel mensuel (FCFA) *</label>
                <input class="input" id="budgetPrevisionnel" name="budgetPrevisionnel" form="formulaireCompta" inputmode="numeric" data-montant required>
            </div>
            <div class="fiche-cell">
                <label for="realisationMensuelle">Réalisation mensuelle (FCFA) *</label>
                <input class="input" id="realisationMensuelle" name="realisationMensuelle" form="formulaireCompta" inputmode="numeric" data-montant required>
            </div>
        {% else %}
            <div class="fiche-cell"><span>Budget prévisionnel mensuel</span><b>{{ d.budgetPrevisionnel|fcfa }}</b></div>
            <div class="fiche-cell"><span>Réalisation mensuelle</span><b>{{ d.realisationMensuelle|fcfa }}</b></div>
        {% endif %}
    </div>

    <div class="fiche-section">4. Justificatif(s) de la dépense</div>
    <div class="fiche-grid">
        {% if saisieCompta %}
            <div class="fiche-cell">
                <label for="imputation">Imputation budgétaire *</label>
                <input class="input" id="imputation" name="imputation" form="formulaireCompta" placeholder="Ex. 6155 – Entretien et réparations" required>
            </div>
            <div class="fiche-cell">
                <label for="designation">Désignation du type d'opération / Libellé *</label>
                <input class="input" id="designation" name="designation" form="formulaireCompta" value="{{ d.objet }}" required>
            </div>
            <div class="fiche-cell full">
                <span>Pièce(s) justificative(s)</span>
                <b>
                    {% if d.achatFacture %}<a href="{{ path('demande_fichier', {id: d.id, nom: d.achatFacture}) }}" target="_blank">Facture déposée par Facilities</a>{% endif %}
                </b>
                <label for="pieces">Ajouter d'autres factures ou reçus (facultatif)</label>
                <input class="input" type="file" id="pieces" name="pieces[]" form="formulaireCompta" accept=".pdf,.jpg,.jpeg,.png" multiple>
            </div>
        {% else %}
            <div class="fiche-cell"><span>Imputation budgétaire</span><b>{{ d.imputation ?: '—' }}</b></div>
            <div class="fiche-cell"><span>Désignation du type d'opération / Libellé</span><b>{{ d.designation ?: '—' }}</b></div>
            <div class="fiche-cell full">
                <span>Pièce(s) justificative(s)</span>
                <b>
                    {% for piece in [d.achatFacture]|merge(d.piecesJustificatives)|filter(p => p) %}
                        <a href="{{ path('demande_fichier', {id: d.id, nom: piece}) }}" target="_blank">Pièce {{ loop.index }}</a>{{ not loop.last ? ' · ' }}
                    {% else %}—{% endfor %}
                </b>
            </div>
        {% endif %}
    </div>
    <div class="fiche-signs single">
        <div class="fiche-sign">
            <h3>Visa Comptabilité</h3>
            {% if saisieCompta %}
                <div class="level-form">
                    <div class="sign-box">Votre signature enregistrée sera apposée ici</div>
                    <form method="post" id="formulaireCompta" enctype="multipart/form-data" action="{{ path('demande_action', {id: d.id, action: 'viser-compta'}) }}">
                        <input type="hidden" name="_token" value="{{ jeton }}">
                        <button class="btn btn-success">Viser et clôturer</button>
                    </form>
                    {{ m.motif(d, 'rejeter', 'Rejeter et notifier le demandeur', 'Rejeter', 'Ex. La facture ne correspond pas au montant validé.') }}
                </div>
            {% else %}
                {{ m.signature(visas.compta ?? null, d.statut == 'md_compta' ? 'À viser par la Comptabilité' : '—', integrite.compta ?? false) }}
            {% endif %}
        </div>
    </div>
    <p class="fiche-note">Après décaissement des fonds, la fiche et les justificatifs de la dépense (factures, reçus) devront être transmis au service Comptabilité.</p>
</div>
```


Fidèle à la fiche « Version 01 » : identification, tableau « Validation de la hiérarchie » (RAL/HF, Direction Centrale, Direction Générale), évolution budgétaire, justificatifs et visa de la Comptabilité. La facture déposée par Facilities apparaît automatiquement dans les justificatifs.

### Le bon de commande : `templates/demande/_bon_commande.html.twig`

```twig
{% set saisieBc = acteur and d.statut == 'bc_compta' %}
{% set retenue = d.proformaRetenue is not null ? d.proformas[d.proformaRetenue] : null %}
<div class="fiche" id="bonDeCommande">
    <div class="fiche-head">
        <span class="fiche-code">05SUP03V03</span>
        <span class="fiche-title">Bon de commande</span>
        <span class="ref">{{ d.bcNumero ?: 'N° attribué à la délivrance' }}</span>
    </div>

    {% if saisieBc %}
        <form method="post" action="{{ path('demande_action', {id: d.id, action: 'delivrer-bc'}) }}" data-bon-commande>
            <input type="hidden" name="_token" value="{{ jeton }}">
            <div class="fiche-grid">
                <div class="fiche-cell"><span>Date</span><b>{{ 'now'|date('d/m/Y') }}</b></div>
                <div class="fiche-cell"><span>N°</span><b>Attribué automatiquement</b></div>
                {% if repertoire %}
                    <div class="fiche-cell full">
                        <label for="choixRepertoire">Choisir dans le répertoire des fournisseurs</label>
                        <select class="input" id="choixRepertoire" data-repertoire>
                            <option value="">— Saisie libre —</option>
                            {% for f in repertoire %}
                                <option value="{{ f.nom }}" data-adresse="{{ f.adresse }}" data-telephone="{{ f.telephone }}" data-email="{{ f.email }}">{{ f.nom }}{{ f.domaine ? ' – ' ~ f.domaine }}</option>
                            {% endfor %}
                        </select>
                    </div>
                {% endif %}
                <div class="fiche-cell full">
                    <label for="fournisseur">Nom fournisseur *</label>
                    <input class="input" id="fournisseur" name="fournisseur" value="{{ retenue ? retenue.fournisseur }}" required>
                </div>
                <div class="fiche-cell full"><label for="adresse">Adresse</label><input class="input" id="adresse" name="adresse" value="ABIDJAN"></div>
                <div class="fiche-cell full"><label for="reference">Référence</label><input class="input" id="reference" name="reference" value="{{ retenue ? retenue.reference }}" placeholder="Réf. de la proforma ou du devis"></div>
                <div class="fiche-cell"><label for="telephone">Téléphone</label><input class="input" id="telephone" name="telephone" placeholder="+225 00 00 00 00 00"></div>
                <div class="fiche-cell"><label for="email">Email</label><input class="input" id="email" name="email" type="email" placeholder="contact@fournisseur.ci"></div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>N°</th><th>Désignation</th><th class="num">Quantité</th><th class="num">Prix unitaire</th><th class="num">Montant</th></tr></thead>
                    <tbody data-lignes>
                    {% for i in 0..1 %}
                        <tr data-ligne>
                            <td>{{ i + 1 }}</td>
                            <td><input class="input" name="lignes[{{ i }}][designation]" value="{{ i == 0 ? d.objet }}"></td>
                            <td><input class="input" name="lignes[{{ i }}][quantite]" type="number" min="0" value="{{ i == 0 ? 1 : '' }}" data-quantite></td>
                            <td><input class="input" name="lignes[{{ i }}][prixUnitaire]" inputmode="numeric" value="{{ i == 0 ? d.montant|number_format(0, ',', ' ') }}" data-montant data-prix></td>
                            <td class="num" data-total-ligne></td>
                        </tr>
                    {% endfor %}
                    </tbody>
                    <tfoot><tr class="bc-total"><td colspan="4">Montant à payer</td><td class="num" data-total data-montant-fed="{{ d.montant }}"></td></tr></tfoot>
                </table>
            </div>
            <div class="fiche-cell full">
                <button type="button" class="lien-bouton" data-ajouter-ligne>+ Ajouter une ligne</button>
                <p class="hint hint-warn" data-avertissement></p>
            </div>
            <div class="fiche-cell full">
                <label for="conditions">Conditions</label>
                <div class="bc-cond">– Paiement de <input class="input bc-pay" id="conditions" name="conditions" value="à la livraison"> 100 %</div>
                <div class="bc-cond">– Mode de paiement : par chèque (APSFD-CI)</div>
            </div>
            <p class="fiche-note">(*) Dépôt de la facture en 3 exemplaires (1 originale + 2 copies) + BL + BC signé par le fournisseur lui-même.</p>
            <div class="fiche-cell full">
                <div><button class="btn btn-success">Délivrer le bon de commande à Facilities</button></div>
            </div>
        </form>
    {% elseif d.bcNumero %}
        <div class="fiche-grid">
            <div class="fiche-cell"><span>Date</span><b>{{ d.bcDelivreLe ? d.bcDelivreLe|date('d/m/Y') }}</b></div>
            <div class="fiche-cell"><span>N°</span><b>{{ d.bcNumero }}</b></div>
            <div class="fiche-cell full"><span>Nom fournisseur</span><b>{{ d.bcFournisseur }}</b></div>
            <div class="fiche-cell full"><span>Adresse</span><b>{{ d.bcAdresse ?: '—' }}</b></div>
            <div class="fiche-cell full"><span>Référence</span><b>{{ d.bcReference ?: '—' }}</b></div>
            <div class="fiche-cell"><span>Téléphone</span><b>{{ d.bcTelephone ?: '—' }}</b></div>
            <div class="fiche-cell"><span>Email</span><b>{{ d.bcEmail ?: '—' }}</b></div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>N°</th><th>Désignation</th><th class="num">Quantité</th><th class="num">Prix unitaire</th><th class="num">Montant</th></tr></thead>
                <tbody>
                {% for l in d.bcLignes %}
                    <tr><td>{{ loop.index }}</td><td>{{ l.designation }}</td><td class="num">{{ l.quantite }}</td><td class="num">{{ l.prixUnitaire|fcfa }}</td><td class="num">{{ (l.quantite * l.prixUnitaire)|fcfa }}</td></tr>
                {% endfor %}
                <tr class="bc-total"><td colspan="4">Montant à payer</td><td class="num">{{ d.bcTotal|fcfa }}</td></tr>
                </tbody>
            </table>
        </div>
        <div class="fiche-cell full"><span>Montant HT en lettres</span><b>{{ d.bcTotal|en_lettres }}</b></div>
        <div class="fiche-cell full">
            <span>Conditions</span>
            <div class="bc-cond">– Paiement de {{ d.bcConditions }} 100 %</div>
            <div class="bc-cond">– Mode de paiement : par chèque (APSFD-CI)</div>
        </div>
        <p class="fiche-note">(*) Dépôt de la facture en 3 exemplaires (1 originale + 2 copies) + BL + BC signé par le fournisseur lui-même.</p>
        {% if d.bcDelivreLe %}
            <div class="fiche-cell full">
                <span>Délivré à Facilities</span>
                <b>{{ d.bcDelivreLe|date('d/m/Y à H:i') }}{{ d.bcDelivrePar ? ' par ' ~ d.bcDelivrePar.nomComplet }} (Comptabilité)</b>
            </div>
        {% endif %}
    {% else %}
        <div class="fiche-cell full"><span>Statut</span><b>À établir par la Comptabilité, puis à délivrer à Facilities</b></div>
    {% endif %}

    <div class="fiche-signs three">
        {% for titre in ['RAMG', 'CFO', 'Fournisseur'] %}
            <div class="fiche-sign"><h3>{{ titre }}</h3><div class="sign-box">À signer sur le bon imprimé</div></div>
        {% endfor %}
    </div>
</div>
```


Pré-rempli avec le fournisseur et la référence de la pro-forma retenue par le CFO, et une première ligne (objet, quantité 1, montant validé). Les cases RAMG / CFO / Fournisseur sont à signer **sur le bon imprimé**, comme sur le formulaire papier 05SUP03V03.

### L'achat : `templates/demande/_achat.html.twig`

```twig
{% set debut = d.debutAchat|date('U') %}
{% set fin = (d.dateAchat ?? date())|date('U') %}
{% set pourcentage = min(100, max(0, (fin - debut) / (constant('App\\Entity\\Demande::DELAI_ACHAT_HEURES') * 36))) %}
<div class="card sans-survol">
    <div class="card-head">
        <h2>Traitement de l'achat · Facilities</h2>
        {% if d.dateAchat %}
            <span class="badge {{ d.estEnRetard ? 'b-danger' : 'b-success' }}">{{ d.estEnRetard ? 'Effectué hors délai' : 'Effectué dans les délais' }}</span>
        {% else %}
            <span class="badge {{ d.estEnRetard ? 'b-danger' : 'b-info' }}">{{ d.estEnRetard ? 'Délai dépassé' : 'À effectuer sous 72 h' }}</span>
        {% endif %}
    </div>
    <div class="delai"><span class="{{ d.dateAchat ? 'fait' : (d.estEnRetard ? 'retard' : (pourcentage > 66 ? 'alerte')) }}" style="width: {{ pourcentage|round(1) }}%"></span></div>
    <div class="kv">
        <div><span>{{ d.estMenue ? 'Fiche de menues dépenses signée le' : 'Bon de commande délivré le' }}</span><b>{{ d.debutAchat|date('d/m/Y à H:i') }}</b></div>
        <div><span>Échéance (72 h)</span><b>{{ d.echeanceAchat|date('d/m/Y à H:i') }}</b></div>
        {% if d.dateAchat %}
            <div><span>Achat effectué le</span><b>{{ d.dateAchat|date('d/m/Y à H:i') }}{{ visas.achat is defined ? ' · ' ~ visas.achat.signataire.nomComplet }}</b></div>
            <div><span>Fournisseur · montant</span><b>{{ d.achatFournisseur }} · {{ d.achatMontant|fcfa }}</b></div>
            <div><span>Facture</span><b><a href="{{ path('demande_fichier', {id: d.id, nom: d.achatFacture}) }}" target="_blank">Voir la facture</a></b></div>
            {% if d.achatCommentaire %}<div><span>Commentaire</span><b>{{ d.achatCommentaire }}</b></div>{% endif %}
        {% endif %}
    </div>

    {% if acteur and d.statut in ['md_achat', 'bc_achat'] %}
        <form method="post" enctype="multipart/form-data" action="{{ path('demande_action', {id: d.id, action: 'confirmer-achat'}) }}" class="level-form" style="margin-top:16px">
            <input type="hidden" name="_token" value="{{ jeton }}">
            <h3>Confirmer l'achat effectué *</h3>
            <div class="grille-2">
                <div class="champ"><label for="achatFournisseur">Fournisseur *</label><input class="input" id="achatFournisseur" name="fournisseur" value="{{ d.bcFournisseur ?? (d.proformas[d.indexMoinsDisante].fournisseur ?? '') }}" required></div>
                <div class="champ"><label for="achatMontant">Montant payé (FCFA) *</label><input class="input" id="achatMontant" name="montant" inputmode="numeric" data-montant value="{{ (d.bcTotal ?? d.montant)|number_format(0, ',', ' ') }}" required></div>
                <div class="champ"><label for="facture">Facture ou reçu *</label><input class="input" type="file" id="facture" name="facture" accept=".pdf,.jpg,.jpeg,.png" required></div>
                <div class="champ"><label for="commentaire">Commentaire</label><input class="input" id="commentaire" name="commentaire" placeholder="Facultatif"></div>
            </div>
            <div><button class="btn btn-success">Confirmer l'achat (signature apposée)</button></div>
        </form>
    {% endif %}
</div>
```


La barre de progression : `(maintenant − début) ÷ 72 h`, en pourcentage. Bleue, orange après 48 h, rouge en retard, verte quand l'achat est fait. `|date('U')` donne une date en secondes, ce qui permet de faire la soustraction.

### Le PDF : `templates/pdf/fed.html.twig`

```twig
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 28px 34px; }
    body { font-family: "DejaVu Serif", serif; font-size: 10.5px; color: #000; }
    .filigrane-logo { position: fixed; top: 330px; left: 60px; width: 600px; opacity: .06; }
    .filigrane-travail { position: fixed; top: 45%; left: 0; right: 0; text-align: center; font-family: "DejaVu Sans", sans-serif; font-size: 46px; color: #DC092F; opacity: .12; transform: rotate(-30deg); }
    .saut { page-break-before: always; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 0; }

    /* Mise en page commune des formulaires Word (FED 05SUP02V03, fiche Version 01, BC 05SUP03V03) */
    .w-entete td { padding: 0 0 4px; vertical-align: bottom; }
    .w-code { width: 22%; font-weight: bold; font-style: italic; font-size: 12px; }
    .w-titre { text-align: center; font-weight: bold; font-size: 16px; }
    .w-rouge { height: 5px; background: #DC092F; margin-bottom: 14px; }
    .w-section { border-top: 4px double #000; border-bottom: 2px solid #000; text-align: center; font-weight: bold; font-size: 11.5px; padding: 4px 0; margin: 10px 0 0; }
    .w-section i { font-weight: normal; }
    .w-cadre { border: 1px solid #000; border-top: 0; }
    .w-cadre td { padding: 5px 7px; border-bottom: 1px dashed #000; vertical-align: top; }
    .w-cadre tr:last-child td { border-bottom: 0; }
    .w-cadre td.sep { border-left: 1px dashed #000; }
    .w-cadre.ouvert { border-bottom: 0; }
    .w-cadre.ouvert tr:last-child td { border-bottom: 1px dashed #000; }
    .w-sig { border: 2px solid #000; }
    .w-sig th { font-weight: bold; text-align: center; padding: 5px; font-size: 11px; }
    .w-sig th + th, .w-sig td + td { border-left: 2px solid #000; }
    .w-sig td { height: 66px; text-align: center; vertical-align: middle; padding: 4px; }
    .w-sig img { max-height: 48px; max-width: 200px; }
    .w-sig-bloc { border: 2px solid #000; border-bottom-width: 3px; margin-top: 18px; padding: 5px 7px 4px; min-height: 60px; }
    .w-sig-bloc img { max-height: 50px; max-width: 220px; }
    .w-grille { border: 1px solid #000; margin-top: 8px; }
    .w-grille th, .w-grille td { border: 1px solid #000; padding: 5px 6px; vertical-align: middle; }
    .w-grille th { font-weight: bold; text-align: center; }
    .w-grille img { max-height: 32px; max-width: 150px; }
    .w-num { text-align: right; }
    .w-total td { font-weight: bold; }
    .w-note { color: #C00000; font-style: italic; font-weight: bold; font-size: 9.5px; margin: 8px 0; }
    .w-meta { font-family: "DejaVu Sans", sans-serif; font-size: 8px; color: #444; }
    .w-case { font-family: "DejaVu Sans", sans-serif; }
</style>
</head>
<body>
{% macro signature(visa, attente) %}
    {% if visa %}
        {% set image = image_signature(visa.signataire) %}
        {% if image %}<img src="{{ image }}" alt="">{% endif %}
        <div class="w-meta">{{ visa.signataire.nomComplet }} · {{ visa.signeLe|date('d/m/Y H:i') }}</div>
    {% else %}
        <span class="w-meta">{{ attente }}</span>
    {% endif %}
{% endmacro %}
{% macro entete(code, titre) %}
    <table class="w-entete">
        <tr>
            <td class="w-code">{{ code }}</td>
            <td class="w-titre">{{ titre }}</td>
            <td style="width:22%"></td>
        </tr>
    </table>
    <div class="w-rouge"></div>
{% endmacro %}
{% import _self as m %}

<img class="filigrane-logo" src="{{ logo }}" alt="">
{% if not d.estFinale %}<div class="filigrane-travail">DOCUMENT DE TRAVAIL</div>{% endif %}

<div>
    {{ m.entete('05SUP02V03', 'FICHE D’ENGAGEMENT DE DEPENSES') }}

    <div class="w-section">DEMANDEUR</div>
    <table class="w-cadre">
        <tr><td colspan="2">Date : {{ d.creeLe|date('d/m/Y') }}</td></tr>
        <tr>
            <td style="width:50%">Demandeur : {{ d.demandeur.nomComplet }}</td>
            <td class="sep">Objet : {{ d.objet }}</td>
        </tr>
        <tr>
            <td>Fonction : {{ d.demandeur.fonction }}</td>
            <td class="sep">Service : {{ d.demandeur.departement }}</td>
        </tr>
        <tr>
            <td>Pro-forma : <span class="w-case">{{ d.proformaJointe ? '☒' : '☐' }}</span> oui &nbsp;&nbsp;&nbsp;&nbsp; <span class="w-case">{{ d.proformaJointe ? '☐' : '☒' }}</span> non</td>
            <td class="sep">Référence N° : {{ d.reference }}</td>
        </tr>
    </table>
    <table class="w-sig">
        <tr><th style="width:50%">Signature Demandeur</th><th>Signature Manager</th></tr>
        <tr>
            <td>{{ m.signature(visas.demandeur ?? null, '') }}</td>
            <td>
                {{ m.signature(visas.n1 ?? null, '') }}
                {% if d.estValideeParRemplacant %}<div class="w-meta">En remplacement de {{ d.n1Absent.nomComplet }} (N+1 absent)</div>{% endif %}
            </td>
        </tr>
    </table>

    <div class="w-section" style="margin-top:18px">VALIDATION (1) DE LA DEMANDE PAR RAL/HF</div>
    <table class="w-cadre">
        <tr><td colspan="3">Fonction : {{ raf ? raf.fonction|upper }}</td></tr>
        <tr><td colspan="3">Nom-Prénom : {{ raf ? raf.nomComplet|upper }}</td></tr>
        <tr>
            <td colspan="3">Montant Achat :
                {% for i, libelle in constant('App\\Entity\\Demande::TRANCHES') %}
                    &nbsp;&nbsp;<span class="w-case">{{ visas.demandeur is defined and i == d.tranche ? '☒' : '☐' }}</span>{{ libelle }}
                {% endfor %}
            </td>
        </tr>
        {% for i in 0..2 %}
            {% set pf = d.proformas[i] ?? {fournisseur: '', reference: '', montant: 0} %}
            <tr>
                <td style="width:42%">Proforma {{ i + 1 }} : {{ pf.fournisseur }}</td>
                <td class="sep" style="width:30%">Réf N° : {{ pf.reference }}</td>
                <td class="sep">Montant : {{ pf.montant ? pf.montant|number_format(0, ',', ' ') }} FCFA</td>
            </tr>
        {% endfor %}
        <tr><td colspan="3">Réserve<sup>1</sup> : {{ d.reserveRaf }}</td></tr>
        <tr><td colspan="3">Date : {{ d.dateRaf ? d.dateRaf|date('d/m/Y') }}</td></tr>
    </table>
    <div class="w-sig-bloc">
        Signature :
        <div style="text-align:center">{{ m.signature(visas.raf ?? null, '') }}</div>
    </div>

    <div class="w-section" style="margin-top:18px">VALIDATION (2) DE LA DEMANDE PAR CFO</div>
    {% set retenue = d.proformaRetenue is not null ? d.proformas[d.proformaRetenue] : null %}
    <table class="w-cadre">
        <tr><td colspan="2">Fonction : {{ cfo ? cfo.fonction|upper }}</td></tr>
        <tr><td colspan="2">Nom-Prénom : {{ cfo ? cfo.nomComplet|upper }}</td></tr>
        <tr>
            <td style="width:26%">Proforma Retenue</td>
            <td class="sep">{{ retenue ? 'Proforma ' ~ (d.proformaRetenue + 1) ~ ' – ' ~ retenue.fournisseur ~ ' (Réf. ' ~ retenue.reference ~ ')' }}</td>
        </tr>
        <tr><td colspan="2">Montant en Chiffre : <b>{{ d.montantValide ? d.montantValide|number_format(0, ',', ' ') }} FCFA</b></td></tr>
        <tr><td colspan="2">Montant en Lettre : {{ d.montantLettres }}</td></tr>
        <tr><td colspan="2">Réserve<sup>2</sup> : {{ d.reserveCfo }}</td></tr>
        <tr><td colspan="2">Date : {{ d.dateCfo ? d.dateCfo|date('d/m/Y') }}</td></tr>
    </table>
    <div class="w-sig-bloc">
        Signature :
        <div style="text-align:center">{{ m.signature(visas.cfo ?? null, '') }}</div>
    </div>
</div>

{% if d.estMenue and visas.md_raf is defined %}
    <div class="saut"></div>
    {{ m.entete('Version 01', 'FICHE DE MENUES DEPENSES') }}
    <table class="w-cadre" style="border-top:1px solid #000">
        <tr><td>Référence de la demande N° <i>(à renseigner par la Comptabilité, numéro d'ordre suivant la chronologie des dépenses)</i> : {{ d.comptaNumero }}</td></tr>
    </table>

    <div class="w-section">1. IDENTIFICATION DE LA DEMANDE <i>(à renseigner par le demandeur)</i></div>
    <table class="w-cadre">
        <tr>
            <td style="width:50%">Service : {{ d.demandeur.departement }}</td>
            <td class="sep">Date : {{ d.creeLe|date('d/m/Y') }}</td>
        </tr>
        <tr>
            <td>Auteur : {{ d.demandeur.nomComplet }}</td>
            <td class="sep">Numéro de compte de dépenses : {{ d.numeroCompteMd }}</td>
        </tr>
        <tr>
            <td>Montant : {{ d.montant|number_format(0, ',', ' ') }} FCFA</td>
            <td class="sep">Objet : {{ d.objet }}</td>
        </tr>
    </table>
    <div class="w-sig-bloc">
        Signature du demandeur :
        <div style="text-align:center">{{ m.signature(visas.demandeur ?? null, '') }}</div>
    </div>

    <div class="w-section" style="margin-top:18px">2. VALIDATION DE LA HIERARCHIE</div>
    <table class="w-grille">
        <tr><th style="width:32%"></th><th style="width:26%">Nom et Prénoms</th><th style="width:16%">Date</th><th>Signature</th></tr>
        {% for ligne in [['md_raf', 'Responsable Achats et Moyens Généraux'], ['md_dc', 'Direction Centrale'], ['md_dg', 'Direction Générale']] %}
            {% set visa = visas[ligne[0]] ?? null %}
            <tr>
                <td><b>{{ ligne[1] }}</b></td>
                <td>{{ visa ? visa.signataire.nomComplet|upper }}</td>
                <td>{{ visa ? visa.signeLe|date('d/m/Y') }}</td>
                <td style="height:40px; text-align:center">
                    {% if visa %}
                        {% set image = image_signature(visa.signataire) %}
                        {% if image %}<img src="{{ image }}" alt="">{% endif %}
                    {% elseif ligne[0] == 'md_dg' and not d.exigeSignatureDg %}
                        <span class="w-meta">Non requise (&lt; 150 001 FCFA)</span>
                    {% endif %}
                </td>
            </tr>
        {% endfor %}
    </table>
    <p class="w-note">La copie de cette fiche doit être jointe au bordereau de retrait et archivée à la caisse.</p>

    <div class="w-section">3. EVOLUTION BUDGETAIRE</div>
    <table class="w-cadre">
        <tr>
            <td style="width:50%">Budget prévisionnel mensuel : {{ d.budgetPrevisionnel is not null ? d.budgetPrevisionnel|number_format(0, ',', ' ') ~ ' FCFA' }}</td>
            <td class="sep">Réalisation mensuelle : {{ d.realisationMensuelle is not null ? d.realisationMensuelle|number_format(0, ',', ' ') ~ ' FCFA' }}</td>
        </tr>
    </table>

    <div class="w-section" style="margin-top:18px">4. JUSTIFICATIF(S) DE LA DEPENSE</div>
    <table class="w-cadre">
        <tr>
            <td style="width:50%">Imputation budgétaire : {{ d.imputation }}</td>
            <td class="sep">Désignation du type d'opération / Libellé : {{ d.designation }}</td>
        </tr>
        <tr>
            <td colspan="2">Pièce(s) justificative(s) : {{ ([d.achatFacture]|merge(d.piecesJustificatives)|filter(p => p))|length }} pièce(s) jointe(s)</td>
        </tr>
    </table>
    <div class="w-sig-bloc">
        Visa Comptabilité :
        <div style="text-align:center">{{ m.signature(visas.compta ?? null, '') }}</div>
    </div>
    <p class="w-note">Après décaissement des fonds, la fiche et les justificatifs de la dépense (factures, reçus) devront être transmis au service Comptabilité.</p>
{% endif %}

{% if d.bcNumero %}
    <div class="saut"></div>
    {{ m.entete('05SUP03V03', 'BON DE COMMANDE') }}
    <table class="w-cadre ouvert" style="border-top:1px solid #000">
        <tr>
            <td style="width:50%">Date : {{ d.bcDelivreLe ? d.bcDelivreLe|date('d/m/Y') }}</td>
            <td class="sep">N° : {{ d.bcNumero }}</td>
        </tr>
    </table>
    <table class="w-cadre ouvert">
        <tr><td>Nom fournisseur : {{ d.bcFournisseur }}</td></tr>
        <tr><td>Adresse : {{ d.bcAdresse }}</td></tr>
        <tr><td>Référence : {{ d.bcReference }}</td></tr>
    </table>
    <table class="w-cadre">
        <tr>
            <td style="width:50%">Téléphone : {{ d.bcTelephone }}</td>
            <td class="sep">Email : {{ d.bcEmail }}</td>
        </tr>
    </table>

    <table class="w-grille" style="margin-top:14px">
        <tr><th style="width:8%">N°</th><th>Désignation</th><th style="width:12%">Quantité</th><th style="width:18%">Prix unitaire</th><th style="width:18%">Montant</th></tr>
        {% for l in d.bcLignes %}
            <tr>
                <td style="text-align:center">{{ loop.index }}</td>
                <td>{{ l.designation }}</td>
                <td class="w-num">{{ l.quantite }}</td>
                <td class="w-num">{{ l.prixUnitaire|number_format(0, ',', ' ') }}</td>
                <td class="w-num">{{ (l.quantite * l.prixUnitaire)|number_format(0, ',', ' ') }}</td>
            </tr>
        {% endfor %}
        <tr class="w-total"><td colspan="4" style="text-align:center">MONTANT A PAYER</td><td class="w-num">{{ d.bcTotal|number_format(0, ',', ' ') }} FCFA</td></tr>
    </table>

    <table class="w-cadre" style="border-top:1px solid #000; margin-top:10px">
        <tr><td>Montant HT en lettres : {{ d.bcTotal|en_lettres }}</td></tr>
        <tr><td>Conditions :<br>– Paiement de {{ d.bcConditions }} 100 %<br>– Mode de paiement : par chèque (APSFD-CI)</td></tr>
    </table>
    <p class="w-note">(*) Dépôt de la facture en 3 exemplaires (1 originale + 2 copies) + BL + BC signé par le fournisseur lui-même.</p>

    <table class="w-sig" style="margin-top:10px">
        <tr><th style="width:33%">RAMG</th><th style="width:34%">CFO</th><th>Fournisseur</th></tr>
        <tr><td></td><td></td><td></td></tr>
    </table>
    {% if d.bcDelivreLe %}
        <p class="w-meta">Délivré à Facilities le {{ d.bcDelivreLe|date('d/m/Y à H:i') }}{{ d.bcDelivrePar ? ' par ' ~ d.bcDelivrePar.nomComplet }} (Comptabilité).</p>
    {% endif %}
{% endif %}
</body>
</html>
```


Dompdf comprend un HTML **simple** : la mise en page est faite avec des tableaux. Police « DejaVu Sans » (fournie avec Dompdf) pour les accents. Tant que la FED n'est pas finale, un filigrane « DOCUMENT DE TRAVAIL » est imprimé en travers de la page. La fiche de menues dépenses et le bon de commande sont ajoutés sur des pages séparées (`page-break-before`).

---

## 6. Le JavaScript (et ce qu'il fait exactement)

Sans JavaScript, tout fonctionne quand même : le serveur refait tous les calculs. Le JavaScript ne sert qu'au **confort**.

### `public/js/fed.js` (page « Nouvelle demande »)

```javascript
document.addEventListener('DOMContentLoaded', () => {
    const formulaire = document.getElementById('formulaireFed');
    const zoneProforma = document.getElementById('zoneProforma');
    const montantEstime = document.getElementById('montantEstime');
    const alertePlafond = document.getElementById('alertePlafond');
    const plafond = Number(alertePlafond.dataset.plafond);

    const enNombre = (texte) => Number(texte.replace(/\D/g, '')) || 0;
    const avecEspaces = (nombre) => String(nombre).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    const trancheDe = (montant) => (montant < 50000 ? 0 : montant <= 100000 ? 1 : montant <= 1500000 ? 2 : 3);

    function mettreAJour() {
        const montants = [];
        formulaire.querySelectorAll('[data-proforma]').forEach((ligne) => {
            const fournisseur = ligne.querySelector('input[name$="[fournisseur]"]').value.trim();
            const reference = ligne.querySelector('[data-reference]');
            const montant = enNombre(ligne.querySelector('[data-montant]').value);
            reference.value = fournisseur ? reference.dataset.reference : '';
            if (fournisseur && montant > 0) {
                montants.push(montant);
            }
        });

        const moinsDisant = montants.length ? Math.min(...montants) : 0;
        montantEstime.value = moinsDisant ? avecEspaces(moinsDisant) + ' FCFA' : '';
        document.querySelectorAll('#tranches [data-tranche]').forEach((tranche) => {
            tranche.classList.toggle('on', moinsDisant > 0 && Number(tranche.dataset.tranche) === trancheDe(moinsDisant));
        });

        const menue = formulaire.querySelector('input[name="type"][value="menue"]:checked');
        alertePlafond.textContent = menue && moinsDisant > plafond
            ? 'Montant supérieur à ' + avecEspaces(plafond) + ' FCFA : choisissez « Bon de commande ».'
            : '';
    }

    formulaire.querySelectorAll('[data-montant]').forEach((champ) => {
        champ.addEventListener('input', () => {
            const nombre = enNombre(champ.value);
            champ.value = nombre ? avecEspaces(nombre) : '';
        });
    });

    formulaire.querySelectorAll('input[name="proformaJointe"]').forEach((bouton) => {
        bouton.addEventListener('change', () => {
            zoneProforma.hidden = bouton.value !== 'oui';
        });
    });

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
        });
        resultat.textContent = mots.length ? trouves + ' remplaçant(s) trouvé(s) : ouvrez la liste ci-dessous pour choisir.' : '';
    });

    validateur.addEventListener('change', () => {
        const nom = validateur.selectedOptions[0].dataset.nom;
        document.querySelectorAll('[data-nom-validateur]').forEach((zone) => {
            zone.textContent = nom;
        });
    });

    formulaire.addEventListener('input', mettreAJour);
    formulaire.addEventListener('change', mettreAJour);
    mettreAJour();
});
```


1. Pendant la saisie d'un montant, ajoute les espaces des milliers (`85000` → `85 000`).
2. Dès qu'un fournisseur est saisi, affiche la référence automatique de la pro-forma (`FED-2026-0007-PF1`).
3. Calcule le montant estimé (la pro-forma la moins chère) et coche la bonne tranche « Montant achat ».
4. Affiche un avertissement orange si « Menue dépense » est choisi au-delà de 250 000 FCFA.
5. Montre ou cache le champ du fichier selon « Pro-forma : Oui / Non ».

### `public/js/demande.js` (page d'une demande)

```javascript
document.addEventListener('DOMContentLoaded', () => {
    const enNombre = (texte) => Number(String(texte).replace(/\D/g, '')) || 0;
    const avecEspaces = (nombre) => String(nombre).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');

    document.addEventListener('input', (evenement) => {
        if (evenement.target.matches('[data-montant]')) {
            const nombre = enNombre(evenement.target.value);
            evenement.target.value = nombre ? avecEspaces(nombre) : '';
        }
    });

    document.querySelectorAll('[data-remplit]').forEach((liste) => {
        liste.addEventListener('change', () => {
            const montant = liste.selectedOptions[0].dataset.montant;
            document.querySelector(liste.dataset.remplit).value = avecEspaces(montant);
        });
    });

    const bon = document.querySelector('[data-bon-commande]');
    if (!bon) {
        return;
    }

    const repertoire = bon.querySelector('[data-repertoire]');
    if (repertoire) {
        repertoire.addEventListener('change', () => {
            const choix = repertoire.selectedOptions[0];
            if (!choix.value) {
                return;
            }
            bon.querySelector('#fournisseur').value = choix.value;
            ['adresse', 'telephone', 'email'].forEach((champ) => {
                if (choix.dataset[champ]) {
                    bon.querySelector('#' + champ).value = choix.dataset[champ];
                }
            });
        });
    }
    const corps = bon.querySelector('[data-lignes]');
    const caseTotal = bon.querySelector('[data-total]');
    const avertissement = bon.querySelector('[data-avertissement]');
    const montantFed = Number(caseTotal.dataset.montantFed);

    function calculer() {
        let total = 0;
        corps.querySelectorAll('[data-ligne]').forEach((ligne) => {
            const quantite = Number(ligne.querySelector('[data-quantite]').value) || 0;
            const montant = quantite * enNombre(ligne.querySelector('[data-prix]').value);
            ligne.querySelector('[data-total-ligne]').textContent = montant ? avecEspaces(montant) + ' FCFA' : '';
            total += montant;
        });
        caseTotal.textContent = avecEspaces(total) + ' FCFA';
        avertissement.textContent = total > montantFed
            ? 'Attention : le total dépasse le montant validé sur la FED (' + avecEspaces(montantFed) + ' FCFA).'
            : '';
    }

    bon.querySelector('[data-ajouter-ligne]').addEventListener('click', () => {
        const numero = corps.querySelectorAll('[data-ligne]').length;
        const nouvelle = corps.querySelector('[data-ligne]').cloneNode(true);
        nouvelle.querySelector('td').textContent = numero + 1;
        nouvelle.querySelectorAll('input').forEach((champ) => {
            champ.name = champ.name.replace(/\[\d+\]/, '[' + numero + ']');
            champ.value = '';
        });
        corps.appendChild(nouvelle);
        calculer();
    });

    bon.addEventListener('input', calculer);
    calculer();
});
```


1. Espaces des milliers dans tous les champs marqués `data-montant`.
2. CFO : choisir une pro-forma recopie son montant dans « Montant en chiffre ».
3. Bon de commande : calcule le montant de chaque ligne et le total, avertit si le total dépasse le montant validé, et « + Ajouter une ligne » copie la première ligne vide en changeant son numéro (`lignes[2][…]`).

---

## 7. Sécurité et production

### Journal des connexions : `AuditConnexionSubscriber`

```php
<?php

namespace App\EventSubscriber;

use App\Service\Journal;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Component\Security\Http\Event\LogoutEvent;

class AuditConnexionSubscriber implements EventSubscriberInterface
{
    public function __construct(private Journal $journal)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'connexionReussie',
            LoginFailureEvent::class => 'connexionEchouee',
            LogoutEvent::class => 'deconnexion',
        ];
    }

    public function connexionReussie(LoginSuccessEvent $evenement): void
    {
        $this->journal->noter('Connexion réussie', '—', $evenement->getUser()->getUserIdentifier());
    }

    public function connexionEchouee(LoginFailureEvent $evenement): void
    {
        $badge = $evenement->getPassport()?->getBadge(UserBadge::class);
        $email = $badge instanceof UserBadge ? $badge->getUserIdentifier() : 'inconnu';
        $this->journal->noter('Échec de connexion', '—', mb_substr($email, 0, 180));
    }

    public function deconnexion(LogoutEvent $evenement): void
    {
        $utilisateur = $evenement->getToken()?->getUser();
        if ($utilisateur) {
            $this->journal->noter('Déconnexion', '—', $utilisateur->getUserIdentifier());
        }
    }
}
```


Symfony déclenche un **événement** à chaque connexion réussie, échouée et à chaque déconnexion. Ce fichier les « écoute » et écrit une ligne dans le journal d'audit. En cas d'échec, c'est l'adresse e-mail **tapée** qui est notée : on voit ainsi les tentatives répétées sur un compte.

### Créer le premier administrateur : `app:creer-admin`

```php
<?php

namespace App\Command;

use App\Entity\Departement;
use App\Entity\Utilisateur;
use App\Repository\DepartementRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name: 'app:creer-admin', description: 'Crée le premier compte administrateur (mise en production)')]
class CreerAdminCommand extends Command
{
    public const MOT_DE_PASSE_PAR_DEFAUT = 'Admin2026';

    public function __construct(
        private EntityManagerInterface $em,
        private UtilisateurRepository $utilisateurs,
        private DepartementRepository $departements,
        private UserPasswordHasherInterface $hasher,
        #[Autowire('%env(APP_DOMAINE_EMAIL)%')] private string $domaine,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('par-defaut', null, InputOption::VALUE_NONE, 'Crée admin@<domaine> avec le mot de passe provisoire Admin2026, à changer à la première connexion');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title("Création d'un compte administrateur");
        $parDefaut = (bool) $input->getOption('par-defaut');

        if ($parDefaut) {
            [$email, $prenom, $nom, $fonction, $nomDepartement, $motDePasse] = ['admin@'.$this->domaine, 'Administrateur', "Fin'Elle", "Administrateur de l'application", 'IT (Informatique Technology)', self::MOT_DE_PASSE_PAR_DEFAUT];
        } else {
            $email = mb_strtolower(trim((string) $io->ask('Adresse e-mail professionnelle')));
            $prenom = trim((string) $io->ask('Prénom'));
            $nom = trim((string) $io->ask('Nom'));
            $fonction = trim((string) $io->ask('Fonction', 'Administrateur'));
            $nomDepartement = trim((string) $io->ask('Département', 'IT (Informatique Technology)'));
            $motDePasse = (string) $io->askHidden('Mot de passe (8 caractères minimum, au moins un chiffre)');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $this->utilisateurs->findOneBy(['email' => $email])) {
            $io->error(sprintf('Adresse e-mail invalide ou déjà utilisée (%s).', $email));

            return Command::FAILURE;
        }
        if (!preg_match('/^(?=.*\d).{8,}$/', $motDePasse) || $prenom === '' || $nom === '') {
            $io->error('Informations incomplètes ou mot de passe trop faible.');

            return Command::FAILURE;
        }

        $departement = $this->departements->findOneBy(['nom' => $nomDepartement]);
        if ($departement === null) {
            $departement = new Departement($nomDepartement);
            $this->em->persist($departement);
        }

        $admin = (new Utilisateur())
            ->setNom($nom)
            ->setPrenom($prenom)
            ->setEmail($email)
            ->setFonction($fonction)
            ->setRole('ROLE_ADMIN')
            ->setDepartement($departement)
            ->setMotDePasseProvisoire($parDefaut);
        $admin->setMotDePasse($this->hasher->hashPassword($admin, $motDePasse));
        $this->em->persist($admin);
        $this->em->flush();

        $io->success($parDefaut
            ? sprintf('Administrateur par défaut créé : %s / %s. Ce mot de passe provisoire devra être changé à la première connexion.', $email, $motDePasse)
            : sprintf('Administrateur %s créé. Connectez-vous avec %s : la signature sera demandée à la première connexion.', $admin->getNomComplet(), $email));

        return Command::SUCCESS;
    }
}
```


En production, il n'y a pas de données de démonstration. Cette commande pose les questions (e-mail, nom, mot de passe caché à la saisie…) et crée le compte administrateur. Voir `06-mise-en-production.md`.

### Les données de démonstration

```php
    private function demandesDeDemonstration(array $u): void
    {
        $fournitures = $this->fed($u['fatou.diallo'], Demande::MENUE, 'Achat de fournitures de bureau', [['Bureau Vallée CI', 85000], ['Librairie de France', 92500]]);
        $this->circuit->validerN1($fournitures, $u['serge.kouadio']);
        $this->circuit->validerRaf($fournitures, $u['carine.toro'], null);
        $this->circuit->validerCfo($fournitures, $u['regis.kouame'], 0, 85000, null);
        $facture = $this->factureDeDemonstration($fournitures);
        $this->circuit->confirmerAchat($fournitures, $u['koffi.nguessan'], 'Bureau Vallée CI', 84200, $facture, 'Remise de 800 FCFA obtenue.');
        $this->circuit->viserCompta($fournitures, $u['paul.yao'], [
            'budgetPrevisionnel' => 500000,
            'realisationMensuelle' => 215000,
            'imputation' => '6041 – Fournitures de bureau',
            'designation' => 'Achat de fournitures de bureau',
            'pieces' => [],
        ]);

        $cameras = $this->fed($u['ibrahim.toure'], Demande::MENUE, 'Remplacement des caméras du parking', [['Ivoire Sécurité', 180000], ['SOTRA Équipements', 195000]], 'Deux caméras hors service depuis la semaine dernière.');
        $this->circuit->validerN1($cameras, $u['serge.kouadio']);
        $this->circuit->validerRaf($cameras, $u['carine.toro'], 'Prévoir la garantie constructeur.');
        $this->circuit->validerCfo($cameras, $u['regis.kouame'], 0, 180000, null);

        $climatiseurs = $this->fed($u['awa.ndiaye'], Demande::BON_COMMANDE, 'Climatiseurs pour la salle serveur', [['Froid Industriel CI', 1250000], ['Clim Services', 1190000], ['Prosuma Pro', 1320000]]);
        $this->circuit->validerN1($climatiseurs, $u['serge.kouadio']);
        $this->circuit->validerRaf($climatiseurs, $u['carine.toro'], null);
        $this->circuit->validerCfo($climatiseurs, $u['regis.kouame'], 1, 1190000, 'Installation comprise dans le prix.');
        $this->circuit->delivrerBonDeCommande($climatiseurs, $u['paul.yao'], [
            'fournisseur' => 'Clim Services',
            'adresse' => 'ABIDJAN, Zone 4',
            'reference' => $climatiseurs->proformas[1]['reference'],
            'telephone' => '+225 27 21 00 00 00',
            'email' => 'contact@climservices.ci',
            'lignes' => [['designation' => 'Climatiseur split 24 000 BTU', 'quantite' => 2, 'prixUnitaire' => 545000], ['designation' => 'Pose et mise en service', 'quantite' => 1, 'prixUnitaire' => 100000]],
            'conditions' => 'à la livraison',
        ]);
        $climatiseurs->debutAchat = new \DateTimeImmutable('-80 hours');

        $mobilier = $this->fed($u['fatou.diallo'], Demande::BON_COMMANDE, 'Mobilier de la salle de réunion', [['Prosuma Pro', 450000], ['Bureau Vallée CI', 470000]]);
        $this->circuit->validerN1($mobilier, $u['serge.kouadio']);
        $this->circuit->validerRaf($mobilier, $u['carine.toro'], null);

        $this->fed($u['koffi.nguessan'], Demande::BON_COMMANDE, 'Rames de papier A4 (stock trimestriel)', [['Librairie de France', 320000], ['Bureau Vallée CI', 335000]]);

        $flyers = $this->fed($u['eric.konan'], Demande::BON_COMMANDE, 'Impression de flyers commerciaux', [['Imprimerie Nationale', 60000]]);
        $this->circuit->rejeter($flyers, $u['nadia.cisse'], 'Merci de joindre au moins deux pro-formas pour comparer les prix.');

        $this->fed($u['aicha.traore'], Demande::BON_COMMANDE, "Cartouches d'encre pour le service Crédit", [['Bureau Vallée CI', 145000], ['Ivoire Bureautique', 152000]], 'Adama est en congé : validation confiée à Aminata Koné.', $u['aminata.kone']);
    }
```


Les demandes de démonstration ne sont **pas** écrites directement en base : elles passent par les vraies méthodes de `Circuit`, exactement comme si chaque personne avait cliqué. Les signatures de démonstration sont des tracés générés à partir du nom de chacun (`signatureDeDemonstration()`, avec la bibliothèque d'images GD), chiffrés comme de vraies signatures.

| Demande | Situation | Pour tester avec |
|---|---|---|
| FED-2026-0001 | Menue dépense clôturée (reprise automatique RAF et Direction Centrale) | `fatou.diallo` (demandeuse), `koffi.nguessan` (tire la FED finale) |
| FED-2026-0002 | Menue dépense de 180 000 : attend la signature DG | `mariam.bamba` |
| FED-2026-0003 | Bon de commande délivré, achat **en retard** | `serge.kouadio`, `fatou.diallo`, `koffi.nguessan` |
| FED-2026-0004 | Attend la validation du CFO | `regis.kouame` |
| FED-2026-0005 | Attend le N+1 | `serge.kouadio` |
| FED-2026-0006 | Rejetée par la N+1 : à corriger | `eric.konan` |

---

## 8. Ce qui a été testé

Dans un vrai navigateur (Chromium, piloté automatiquement) :

- les deux circuits complets : menue dépense (avec DG) et bon de commande, jusqu'à la clôture ;
- rejet puis correction (version 2), retour CFO → RAL/HF, retour RAL/HF → N+1 ;
- reprise automatique des signatures ;
- refus du formulaire vide, avec les bons messages ;
- envoi de pro-forma et de facture, ouverture des pièces ;
- PDF : document de travail pour tous, FED finale refusée à la demandeuse et accessible à Facilities ;
- droits : un utilisateur qui n'a rien à voir avec une demande reçoit « accès refusé », non-Facilities refusé sur « Achats », non-administrateur refusé sur le journal ;
- détection d'une modification faite directement en base (« Modifié après signature ! ») ;
- rechargement des données de démonstration plusieurs fois de suite.
