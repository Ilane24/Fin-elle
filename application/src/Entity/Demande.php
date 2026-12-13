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
