<?php

namespace App\Repository;

use App\Entity\Demande;
use App\Entity\Utilisateur;
use App\Service\Circuit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Demande> */
class DemandeRepository extends ServiceEntityRepository
{
    public const PAR_PAGE = 25;

    private const CHAMPS_NUMEROTES = ['reference', 'bcNumero'];

    private const STATUTS_PAR_ROLE = [
        'ROLE_RAF' => ['attente_raf', 'md_raf'],
        'ROLE_CFO' => ['attente_cfo', 'md_dc'],
        'ROLE_DG' => ['md_dg'],
        'ROLE_COMPTA' => ['md_compta', 'bc_compta'],
    ];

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

    public function requeteVisibles(Utilisateur $moi, array $filtres = []): QueryBuilder
    {
        $requete = $this->createQueryBuilder('d')
            ->innerJoin('d.demandeur', 'dem')->addSelect('dem')
            ->innerJoin('dem.departement', 'dep')
            ->orderBy('d.creeLe', 'DESC')->addOrderBy('d.id', 'DESC');

        if (!in_array($moi->getRole(), Circuit::ROLES_QUI_VOIENT_TOUT, true)) {
            $condition = 'd.demandeur = :moi OR d.n1 = :moi'
                .' OR EXISTS (SELECT v.id FROM App\\Entity\\Visa v WHERE v.demande = d AND v.signataire = :moi)';
            if ($moi->isFacilities()) {
                $condition .= ' OR d.debutAchat IS NOT NULL';
            }
            $requete->andWhere($condition)->setParameter('moi', $moi);
        }

        if (($filtres['q'] ?? '') !== '') {
            $requete->andWhere('d.reference LIKE :q OR d.objet LIKE :q OR dem.nom LIKE :q OR dem.prenom LIKE :q')
                ->setParameter('q', '%'.addcslashes(mb_substr($filtres['q'], 0, 100), '%_\\').'%');
        }
        if (($filtres['statut'] ?? '') !== '') {
            $requete->andWhere('d.statut = :statut')->setParameter('statut', $filtres['statut']);
        }
        if (($filtres['type'] ?? '') !== '') {
            $requete->andWhere('d.type = :type')->setParameter('type', $filtres['type']);
        }
        if (($filtres['departement'] ?? '') !== '') {
            $requete->andWhere('dep.id = :departement')->setParameter('departement', (int) $filtres['departement']);
        }
        $debut = preg_match('/^\\d{4}-(0[1-9]|1[0-2])$/', $filtres['mois'] ?? '') ? new \DateTimeImmutable($filtres['mois'].'-01 00:00:00') : null;
        if ($debut !== null) {
            $requete->andWhere('d.creeLe >= :debut AND d.creeLe < :fin')
                ->setParameter('debut', $debut)
                ->setParameter('fin', $debut->modify('+1 month'));
        }

        return $requete;
    }

    public function pageVisibles(Utilisateur $moi, array $filtres, int $page): Paginator
    {
        $requete = $this->requeteVisibles($moi, $filtres)
            ->setFirstResult((max(1, $page) - 1) * self::PAR_PAGE)
            ->setMaxResults(self::PAR_PAGE);

        return new Paginator($requete, false);
    }

    public function compter(QueryBuilder $requete): int
    {
        return (int) (clone $requete)->select('COUNT(d.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
    }

    public function sommeMontantValide(QueryBuilder $requete): int
    {
        return (int) (clone $requete)->select('COALESCE(SUM(d.montantValide), 0)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
    }

    /** @return Demande[] les demandes qui pourraient attendre cette personne (à confirmer avec Circuit::estActeurAttendu) */
    public function findCandidatesATraiter(Utilisateur $moi): array
    {
        $statuts = self::STATUTS_PAR_ROLE[$moi->getRole()] ?? [];
        if ($moi->isFacilities()) {
            $statuts = array_merge($statuts, ['md_achat', 'bc_achat']);
        }

        $requete = $this->createQueryBuilder('d')
            ->innerJoin('d.demandeur', 'dem')->addSelect('dem')
            ->where("d.statut = 'attente_n1' AND d.n1 = :moi")
            ->setParameter('moi', $moi)
            ->orderBy('d.creeLe', 'DESC');
        if ($statuts) {
            $requete->orWhere('d.statut IN (:statuts)')->setParameter('statuts', $statuts);
        }

        return $requete->getQuery()->getResult();
    }

    private function compterCommencantPar(string $champ, string $debut): int
    {
        if (!in_array($champ, self::CHAMPS_NUMEROTES, true)) {
            throw new \InvalidArgumentException('Champ non autorisé.');
        }

        return (int) $this->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->where("d.$champ LIKE :debut")
            ->setParameter('debut', $debut.'%')
            ->getQuery()
            ->getSingleScalarResult();
    }
}
