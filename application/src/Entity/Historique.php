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
