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
        'raf' => 'FED · validation (1) RAF/HF',
        'cfo' => 'FED · validation (2) CFO',
        'md_raf' => 'Menue dépense · RAF/HF',
        'md_dc' => 'Menue dépense · Direction Centrale',
        'md_dg' => 'Menue dépense · Direction Générale',
        'achat' => 'Achat · Facilities',
        'compta' => 'Menue dépense · visa Comptabilité',
        'bc' => 'Bon de commande · Comptabilité',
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
