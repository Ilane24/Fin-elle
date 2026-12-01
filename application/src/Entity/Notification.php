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
