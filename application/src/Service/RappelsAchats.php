<?php

namespace App\Service;

use App\Repository\DemandeRepository;
use Doctrine\ORM\EntityManagerInterface;

class RappelsAchats
{
    public const HEURES_AVANT_ECHEANCE = 24;

    public function __construct(
        private DemandeRepository $demandes,
        private Notificateur $notificateur,
        private EntityManagerInterface $em,
    ) {
    }

    /** @return array{rappels: int, retards: int} */
    public function executer(): array
    {
        $resultat = ['rappels' => 0, 'retards' => 0];
        $maintenant = new \DateTimeImmutable();

        foreach ($this->demandes->findBy(['statut' => ['md_achat', 'bc_achat']]) as $d) {
            $echeance = $d->getEcheanceAchat();
            if ($echeance === null) {
                continue;
            }

            if ($maintenant > $echeance && !$d->retardAchatSignale) {
                $message = sprintf("Délai de 72 h dépassé : l'achat de la demande %s devait être fait avant le %s.", $d->reference, $echeance->format('d/m/Y à H:i'));
                $this->notificateur->notifierFacilities($d, $message);
                $this->notificateur->notifierRole('ROLE_RAF', $d, $message);
                $this->notificateur->notifier($d->demandeur, $d, $message);
                $d->retardAchatSignale = true;
                $d->rappelAchatEnvoye = true;
                ++$resultat['retards'];
            } elseif ($maintenant <= $echeance && !$d->rappelAchatEnvoye && $maintenant > $echeance->modify('-'.self::HEURES_AVANT_ECHEANCE.' hours')) {
                $message = sprintf("Rappel : il reste moins de %d h pour effectuer l'achat de la demande %s (échéance le %s).", self::HEURES_AVANT_ECHEANCE, $d->reference, $echeance->format('d/m/Y à H:i'));
                $this->notificateur->notifierFacilities($d, $message);
                $this->notificateur->notifier($d->demandeur, $d, $message);
                $d->rappelAchatEnvoye = true;
                ++$resultat['rappels'];
            }
        }
        $this->em->flush();

        return $resultat;
    }
}
