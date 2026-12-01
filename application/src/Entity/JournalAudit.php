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
