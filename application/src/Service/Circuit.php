<?php

namespace App\Service;

use App\Entity\Demande;
use App\Entity\Historique;
use App\Entity\Utilisateur;
use App\Entity\Visa;
use App\Repository\DemandeRepository;
use App\Repository\VisaRepository;
use Doctrine\ORM\EntityManagerInterface;

class Circuit
{
    private const ROLES_QUI_VOIENT_TOUT = ['ROLE_ADMIN', 'ROLE_RAF', 'ROLE_CFO', 'ROLE_DG', 'ROLE_COMPTA'];
    private const ETAPES_SANS_SAISIE = ['attente_raf', 'attente_cfo', 'md_raf', 'md_dc', 'md_dg'];

    public function __construct(
        private EntityManagerInterface $em,
        private VisaRepository $visas,
        private DemandeRepository $demandes,
        private Notificateur $notificateur,
        private MontantEnLettres $lettres,
    ) {
    }

    public function estActeurAttendu(Demande $d, Utilisateur $u): bool
    {
        if ($u === $d->demandeur || !$u->isActif()) {
            return false;
        }

        return match ($d->statut) {
            'attente_n1' => $u === $d->n1 && ($d->estValideeParRemplacant() || $u === $d->demandeur->getN1()),
            'attente_raf', 'md_raf' => $u->getRole() === 'ROLE_RAF',
            'attente_cfo', 'md_dc' => $u->getRole() === 'ROLE_CFO',
            'md_dg' => $u->getRole() === 'ROLE_DG',
            'md_compta', 'bc_compta' => $u->getRole() === 'ROLE_COMPTA',
            'md_achat', 'bc_achat' => $u->isFacilities(),
            default => false,
        };
    }

    public function peutVoir(Demande $d, Utilisateur $u): bool
    {
        if (in_array($u->getRole(), self::ROLES_QUI_VOIENT_TOUT, true) || $u === $d->demandeur || $u === $d->n1 || $u === $d->n1Absent) {
            return true;
        }
        if ($u->isFacilities() && $d->estFinale()) {
            return true;
        }

        return $this->visas->count(['demande' => $d, 'signataire' => $u]) > 0;
    }

    public function peutTirerPdf(Demande $d, Utilisateur $u): bool
    {
        if (!$d->estFinale()) {
            return $this->peutVoir($d, $u);
        }

        return $u->isFacilities() && $u !== $d->demandeur;
    }

    public function soumettre(Demande $d, Utilisateur $demandeur): void
    {
        $correction = $d->id !== null;
        if ($correction) {
            foreach ($this->visas->findBy(['demande' => $d]) as $visa) {
                $this->em->remove($visa);
            }
            $this->em->flush();
            $d->version++;
        }

        $d->statut = 'attente_n1';
        $d->tranche = Demande::trancheDe($d->montantEstime);
        $d->reserveRaf = $d->reserveCfo = $d->montantLettres = $d->motifRejet = null;
        $d->proformaRetenue = $d->montantValide = null;
        $d->dateRaf = $d->dateCfo = null;
        $d->rejetePar = null;

        $this->em->persist($d);
        $this->signer($d, 'demandeur', $demandeur);
        $this->noter($d, $demandeur, $correction ? sprintf('FED corrigée (version %d), signée et renvoyée au N+1', $d->version) : 'FED remplie, signée et transmise au N+1');
        if ($d->estValideeParRemplacant()) {
            $this->noter($d, $demandeur, sprintf('Validation confiée à %s en remplacement de %s (absent)', $d->n1->getNomComplet(), $d->n1Absent->getNomComplet()));
            $this->notificateur->notifier($d->n1, $d, sprintf('%s vous a transmis la FED %s à valider, en remplacement de %s (absent).', $demandeur->getNomComplet(), $d->reference, $d->n1Absent->getNomComplet()));
            $this->notificateur->notifier($d->n1Absent, $d, sprintf('Pendant votre absence, la FED %s de %s est validée par %s.', $d->reference, $demandeur->getNomComplet(), $d->n1->getNomComplet()));
        } else {
            $this->notificateur->notifier($d->n1, $d, sprintf('%s vous a transmis la FED %s à valider.', $demandeur->getNomComplet(), $d->reference));
        }
        $this->em->flush();
    }

    public function validerN1(Demande $d, Utilisateur $n1): void
    {
        $this->verifierActeur($d, $n1, 'attente_n1');
        $this->signer($d, 'n1', $n1);
        $d->statut = 'attente_raf';
        $this->noter($d, $n1, $d->estValideeParRemplacant()
            ? sprintf('Validée par %s en remplacement de %s : signature enregistrée apposée', $n1->getNomComplet(), $d->n1Absent->getNomComplet())
            : 'Validée par le N+1 : signature enregistrée apposée');
        $this->notificateur->notifier($d->demandeur, $d, sprintf('Votre FED %s a été validée par votre N+1.', $d->reference));
        $this->notificateur->notifierRole('ROLE_RAF', $d, sprintf('La FED %s attend votre validation (1).', $d->reference));
        $this->em->flush();
        $this->repriseDesSignatures($d);
    }

    public function rejeter(Demande $d, Utilisateur $u, string $motif): void
    {
        if (!in_array($d->statut, ['attente_n1', 'md_raf', 'md_dc', 'md_dg', 'md_compta'], true)) {
            throw new \LogicException('Cette demande ne peut pas être rejetée à cette étape.');
        }
        $this->verifierActeur($d, $u, $d->statut);
        $d->statut = 'rejetee';
        $d->motifRejet = $motif;
        $d->rejetePar = $u;
        $this->noter($d, $u, 'Demande rejetée', $motif);
        $this->notificateur->notifier($d->demandeur, $d, sprintf('Votre FED %s a été rejetée par %s.', $d->reference, $u->getNomComplet()));
        $this->em->flush();
    }

    public function validerRaf(Demande $d, Utilisateur $raf, ?string $reserve, bool $reprise = false): void
    {
        $this->verifierActeur($d, $raf, 'attente_raf');
        $d->reserveRaf = $reserve ?: null;
        $d->dateRaf = new \DateTimeImmutable();
        $this->signer($d, 'raf', $raf, $reprise);
        $d->statut = 'attente_cfo';
        $this->noter($d, $raf, $reprise ? 'Validation (1) RAL/HF : signature reprise automatiquement' : 'Validation (1) par le RAL/HF', $d->reserveRaf);
        $this->notificateur->notifierRole('ROLE_CFO', $d, sprintf('La FED %s attend votre validation (2).', $d->reference));
        $this->em->flush();
        $this->repriseDesSignatures($d);
    }

    public function retournerAuN1(Demande $d, Utilisateur $raf, string $motif): void
    {
        $this->verifierActeur($d, $raf, 'attente_raf');
        $this->supprimerVisa($d, 'n1');
        $d->statut = 'attente_n1';
        $this->noter($d, $raf, 'Retournée au N+1 par le RAL/HF', $motif);
        $this->notificateur->notifier($d->n1, $d, sprintf('Le RAL/HF vous a retourné la FED %s.', $d->reference));
        $this->em->flush();
    }

    public function validerCfo(Demande $d, Utilisateur $cfo, int $proforma, int $montant, ?string $reserve, bool $reprise = false): void
    {
        $this->verifierActeur($d, $cfo, 'attente_cfo');
        $d->proformaRetenue = $proforma;
        $d->montantValide = $montant;
        $d->montantLettres = $this->lettres->convertir($montant);
        $d->reserveCfo = $reserve ?: null;
        $d->dateCfo = new \DateTimeImmutable();
        $this->signer($d, 'cfo', $cfo, $reprise);
        $this->noter($d, $cfo, $reprise ? 'Validation (2) CFO : signature reprise automatiquement' : 'Validation (2) par le CFO', $d->reserveCfo);

        if ($d->estMenue() && $montant > Demande::PLAFOND_MENUE) {
            $d->type = Demande::BON_COMMANDE;
            $this->noter($d, $cfo, sprintf('Montant supérieur à %s FCFA : la demande passe en bon de commande', number_format(Demande::PLAFOND_MENUE, 0, ',', ' ')));
        }

        if ($d->estMenue()) {
            $d->statut = 'md_raf';
            $this->notificateur->notifierRole('ROLE_RAF', $d, sprintf('La fiche de menues dépenses %s attend votre signature.', $d->reference));
        } else {
            $d->statut = 'bc_compta';
            $this->notificateur->notifierRole('ROLE_COMPTA', $d, sprintf('La FED %s est validée : bon de commande à établir.', $d->reference));
        }
        $this->notificateur->notifier($d->demandeur, $d, sprintf('Votre FED %s a été validée par le CFO.', $d->reference));
        $this->em->flush();
        $this->repriseDesSignatures($d);
    }

    public function retournerAuRaf(Demande $d, Utilisateur $cfo, string $motif): void
    {
        $this->verifierActeur($d, $cfo, 'attente_cfo');
        $this->supprimerVisa($d, 'raf');
        $d->reserveRaf = null;
        $d->dateRaf = null;
        $d->statut = 'attente_raf';
        $this->noter($d, $cfo, 'Retournée au RAL/HF par le CFO', $motif);
        $this->notificateur->notifierRole('ROLE_RAF', $d, sprintf('Le CFO vous a retourné la FED %s.', $d->reference));
        $this->em->flush();
    }

    public function signerFicheMenue(Demande $d, Utilisateur $u, bool $reprise = false): void
    {
        $etape = $d->statut;
        $this->verifierActeur($d, $u, $etape);
        $this->signer($d, $etape, $u, $reprise);
        $role = ['md_raf' => 'RAL/HF', 'md_dc' => 'Direction Centrale', 'md_dg' => 'Direction Générale'][$etape];
        $this->noter($d, $u, sprintf('Fiche de menues dépenses signée (%s)%s', $role, $reprise ? ' : signature reprise automatiquement' : ''));

        if ($etape === 'md_raf') {
            $d->statut = 'md_dc';
            $this->notificateur->notifierRole('ROLE_CFO', $d, sprintf('La fiche de menues dépenses %s attend votre signature.', $d->reference));
        } elseif ($etape === 'md_dc' && $d->exigeSignatureDg()) {
            $d->statut = 'md_dg';
            $this->notificateur->notifierRole('ROLE_DG', $d, sprintf('La fiche de menues dépenses %s attend votre signature.', $d->reference));
        } else {
            $d->statut = 'md_achat';
            $d->debutAchat = new \DateTimeImmutable();
            $this->notificateur->notifierFacilities($d, sprintf('Menue dépense %s signée : achat à effectuer sous 72 h.', $d->reference));
        }
        $this->em->flush();
        $this->repriseDesSignatures($d);
    }

    public function delivrerBonDeCommande(Demande $d, Utilisateur $compta, array $donnees): void
    {
        $this->verifierActeur($d, $compta, 'bc_compta');
        $d->bcNumero = $this->demandes->prochainNumeroBc();
        $d->bcFournisseur = $donnees['fournisseur'];
        $d->bcAdresse = $donnees['adresse'];
        $d->bcReference = $donnees['reference'];
        $d->bcTelephone = $donnees['telephone'];
        $d->bcEmail = $donnees['email'];
        $d->bcLignes = $donnees['lignes'];
        $d->bcTotal = array_sum(array_map(fn (array $l) => $l['quantite'] * $l['prixUnitaire'], $donnees['lignes']));
        $d->bcConditions = $donnees['conditions'];
        $this->signer($d, 'bc', $compta);
        $d->statut = 'bc_achat';
        $d->debutAchat = new \DateTimeImmutable();
        $this->noter($d, $compta, sprintf('Bon de commande %s établi et délivré à Facilities', $d->bcNumero));
        $this->notificateur->notifierFacilities($d, sprintf('Bon de commande %s délivré : achat à effectuer sous 72 h.', $d->bcNumero));
        $this->em->flush();
    }

    public function confirmerAchat(Demande $d, Utilisateur $facilities, string $fournisseur, int $montant, string $facture, ?string $commentaire): void
    {
        $this->verifierActeur($d, $facilities, $d->statut);
        $d->achatFournisseur = $fournisseur;
        $d->achatMontant = $montant;
        $d->achatFacture = $facture;
        $d->achatCommentaire = $commentaire ?: null;
        $d->dateAchat = new \DateTimeImmutable();
        $this->signer($d, 'achat', $facilities);
        $this->noter($d, $facilities, sprintf('Achat effectué par Facilities (%s)', $fournisseur), $d->achatCommentaire);

        if ($d->statut === 'md_achat') {
            $d->statut = 'md_compta';
            $this->notificateur->notifierRole('ROLE_COMPTA', $d, sprintf('La menue dépense %s attend votre visa.', $d->reference));
        } else {
            $d->statut = 'cloturee';
        }
        $this->notificateur->notifier($d->demandeur, $d, sprintf("L'achat de votre demande %s a été effectué.", $d->reference));
        $this->em->flush();
    }

    public function viserCompta(Demande $d, Utilisateur $compta, array $donnees): void
    {
        $this->verifierActeur($d, $compta, 'md_compta');
        $d->comptaNumero = $this->demandes->prochainNumeroCompta();
        $d->budgetPrevisionnel = $donnees['budgetPrevisionnel'];
        $d->realisationMensuelle = $donnees['realisationMensuelle'];
        $d->imputation = $donnees['imputation'];
        $d->designation = $donnees['designation'];
        $d->piecesJustificatives = array_merge($d->piecesJustificatives, $donnees['pieces']);
        $this->signer($d, 'compta', $compta);
        $d->statut = 'cloturee';
        $this->noter($d, $compta, sprintf('Fiche de menues dépenses visée par la Comptabilité (N° %s), demande clôturée', $d->comptaNumero));
        $this->notificateur->notifier($d->demandeur, $d, sprintf('Votre menue dépense %s est clôturée.', $d->reference));
        $this->em->flush();
    }

    public function reattribuerN1(array $demandeurs, Utilisateur $administrateur): int
    {
        $nombre = 0;
        foreach ($this->demandes->findBy(['statut' => 'attente_n1', 'demandeur' => $demandeurs]) as $d) {
            $nouveau = $d->demandeur->getN1();
            if ($nouveau === null || $nouveau === $d->n1 || $d->estValideeParRemplacant()) {
                continue;
            }
            $d->n1 = $nouveau;
            $this->noter($d, $administrateur, sprintf('Nouveau N+1 : %s (changement de responsable du département)', $nouveau->getNomComplet()));
            $this->notificateur->notifier($nouveau, $d, sprintf('La FED %s de %s attend votre validation.', $d->reference, $d->demandeur->getNomComplet()));
            ++$nombre;
        }
        $this->em->flush();

        return $nombre;
    }

    public function estIntegre(Visa $visa): bool
    {
        return hash_equals($visa->empreinte, $this->empreinte($visa));
    }

    private function repriseDesSignatures(Demande $d): void
    {
        if (!in_array($d->statut, self::ETAPES_SANS_SAISIE, true)) {
            return;
        }

        foreach ($this->visas->findBy(['demande' => $d]) as $visa) {
            if ($visa->niveau === 'demandeur' || !$this->estActeurAttendu($d, $visa->signataire)) {
                continue;
            }

            match ($d->statut) {
                'attente_raf' => $this->validerRaf($d, $visa->signataire, null, true),
                'attente_cfo' => $this->validerCfo($d, $visa->signataire, $d->indexMoinsDisante(), $d->montantEstime, null, true),
                default => $this->signerFicheMenue($d, $visa->signataire, true),
            };

            return;
        }
    }

    private function signer(Demande $d, string $niveau, Utilisateur $signataire, bool $reprise = false): void
    {
        $visa = new Visa($d, $niveau, $signataire, $reprise);
        $visa->empreinte = $this->empreinte($visa);
        $this->em->persist($visa);
        $this->em->flush();
    }

    private function empreinte(Visa $visa): string
    {
        $d = $visa->demande;
        $contenu = match ($visa->niveau) {
            'demandeur' => [$d->objet, $d->precisions, $d->montantEstime, $d->proformas, $d->fichierProforma],
            'raf' => [$d->reserveRaf],
            'cfo' => [$d->proformaRetenue, $d->montantValide, $d->reserveCfo],
            'bc' => [$d->bcNumero, $d->bcFournisseur, $d->bcLignes, $d->bcTotal, $d->bcConditions],
            'achat' => [$d->achatFournisseur, $d->achatMontant, $d->achatFacture],
            'compta' => [$d->comptaNumero, $d->budgetPrevisionnel, $d->realisationMensuelle, $d->imputation, $d->designation],
            default => [],
        };

        return hash('sha256', json_encode([
            $d->reference, $d->version, $visa->niveau, $visa->signataire->getId(), $visa->signeLe->format('Y-m-d H:i:s'), $contenu,
        ]));
    }

    private function supprimerVisa(Demande $d, string $niveau): void
    {
        $visa = $this->visas->findOneBy(['demande' => $d, 'niveau' => $niveau]);
        if ($visa) {
            $this->em->remove($visa);
            $this->em->flush();
        }
    }

    private function verifierActeur(Demande $d, Utilisateur $u, string $statutAttendu): void
    {
        if ($d->statut !== $statutAttendu || !$this->estActeurAttendu($d, $u)) {
            throw new \LogicException("Vous n'êtes pas autorisé à effectuer cette action sur cette demande.");
        }
    }

    private function noter(Demande $d, Utilisateur $auteur, string $action, ?string $commentaire = null): void
    {
        $this->em->persist(new Historique($d, $auteur, $action, $commentaire));
    }
}
