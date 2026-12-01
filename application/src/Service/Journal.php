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
