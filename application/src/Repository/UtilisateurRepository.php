<?php

namespace App\Repository;

use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Utilisateur> */
class UtilisateurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Utilisateur::class);
    }

    /** @return Utilisateur[] */
    public function findResponsables(): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.actif = true')
            ->andWhere('u.role != :demandeur')
            ->setParameter('demandeur', 'ROLE_DEMANDEUR')
            ->orderBy('u.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function prochainNumeroCompteMd(): string
    {
        $nombre = $this->count(['compteMenuesDepenses' => true]);

        return sprintf('CMD-%s-%03d', date('Y'), $nombre + 1);
    }

    public function findUnParRole(string $role): ?Utilisateur
    {
        return $this->findOneBy(['role' => $role, 'actif' => true], ['nom' => 'ASC']);
    }

    /** @return Utilisateur[] */
    public function findRemplacantsPossibles(Utilisateur $demandeur): array
    {
        $exclus = array_filter([$demandeur->getId(), $demandeur->getN1()?->getId()]);

        return $this->createQueryBuilder('u')
            ->where('u.actif = true')
            ->andWhere('u.role NOT IN (:roles)')
            ->andWhere('u.id NOT IN (:exclus)')
            ->setParameter('roles', ['ROLE_DEMANDEUR', 'ROLE_ADMIN'])
            ->setParameter('exclus', $exclus)
            ->orderBy('u.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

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
}
