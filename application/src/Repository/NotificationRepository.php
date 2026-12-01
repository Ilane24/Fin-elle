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
