<?php

namespace App\Entity;

use App\Repository\FournisseurRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FournisseurRepository::class)]
class Fournisseur
{
    public const TYPES = ['fournisseur' => 'Fournisseur', 'prestataire' => 'Prestataire'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 150, unique: true)]
    public string $nom = '';

    #[ORM\Column(length: 20)]
    public string $type = 'fournisseur';

    #[ORM\Column(length: 150, nullable: true)]
    public ?string $domaine = null;

    #[ORM\Column(length: 150, nullable: true)]
    public ?string $contact = null;

    #[ORM\Column(length: 30, nullable: true)]
    public ?string $telephone = null;

    #[ORM\Column(length: 180, nullable: true)]
    public ?string $email = null;

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $adresse = null;

    #[ORM\Column]
    public bool $actif = true;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Utilisateur $ajoutePar = null;

    #[ORM\Column(type: 'datetime_immutable')]
    public \DateTimeImmutable $creeLe;

    public function __construct()
    {
        $this->creeLe = new \DateTimeImmutable();
    }

    public function getTypeLibelle(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
