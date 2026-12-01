<?php

namespace App\Repository;

use App\Entity\Demande;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Demande> */
class DemandeRepository extends ServiceEntityRepository
{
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

    /** @return Demande[] */
    public function findPlusRecentes(): array
    {
        return $this->findBy([], ['creeLe' => 'DESC']);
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
