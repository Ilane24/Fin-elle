<?php

namespace App\Controller;

use App\Entity\Demande;
use App\Entity\Utilisateur;
use App\Repository\DemandeRepository;
use App\Repository\FournisseurRepository;
use App\Repository\HistoriqueRepository;
use App\Repository\NotificationRepository;
use App\Repository\UtilisateurRepository;
use App\Repository\VisaRepository;
use App\Service\Circuit;
use App\Service\Fichiers;
use App\Service\Journal;
use App\Service\PdfFed;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

class DemandeController extends AbstractController
{
    public function __construct(
        private Circuit $circuit,
        private DemandeRepository $demandes,
        private Fichiers $fichiers,
        private Journal $journal,
        private UtilisateurRepository $utilisateurs,
        private FournisseurRepository $fournisseurs,
    ) {
    }

    #[Route('/demandes', name: 'demandes')]
    public function liste(Request $request): Response
    {
        $filtres = ['q' => trim((string) $request->query->get('q', ''))];
        $page = max(1, $request->query->getInt('page', 1));
        $resultats = $this->demandes->pageVisibles($this->utilisateur(), $filtres, $page);

        return $this->render('demande/liste.html.twig', [
            'titre' => 'Demandes',
            'description' => 'Toutes les demandes que vous pouvez consulter, les plus récentes en premier.',
            'demandes' => $resultats,
            'recherche' => $filtres['q'],
            'page' => $page,
            'pages' => max(1, (int) ceil(count($resultats) / DemandeRepository::PAR_PAGE)),
            'total' => count($resultats),
        ]);
    }

    #[Route('/a-valider', name: 'a_valider')]
    public function aValider(): Response
    {
        $utilisateur = $this->utilisateur();
        $aTraiter = array_filter($this->demandes->findCandidatesATraiter($utilisateur), fn (Demande $d) => $this->circuit->estActeurAttendu($d, $utilisateur));

        return $this->render('demande/liste.html.twig', [
            'titre' => 'À traiter',
            'description' => 'Les demandes qui attendent votre validation ou votre action.',
            'demandes' => $aTraiter,
        ]);
    }

    #[Route('/achats', name: 'achats')]
    public function achats(): Response
    {
        $utilisateur = $this->utilisateur();
        if (!$utilisateur->isFacilities()) {
            throw $this->createAccessDeniedException();
        }
        $enCours = $this->demandes->findBy(['statut' => ['md_achat', 'bc_achat']], ['debutAchat' => 'ASC']);

        return $this->render('demande/liste.html.twig', [
            'titre' => 'Achats à traiter',
            'description' => 'Fiches de menues dépenses signées et bons de commande délivrés : achat à effectuer sous 72 h, les plus anciens en premier.',
            'demandes' => $enCours,
        ]);
    }

    #[Route('/demandes/nouvelle', name: 'demande_nouvelle')]
    public function nouvelle(Request $request): Response
    {
        $utilisateur = $this->utilisateur();
        $demande = new Demande($this->demandes->prochaineReference(), $utilisateur);

        return $this->formulaire($request, $demande);
    }

    #[Route('/demandes/{id}/corriger', name: 'demande_corriger')]
    public function corriger(Request $request, Demande $demande): Response
    {
        if ($demande->demandeur !== $this->utilisateur() || $demande->statut !== 'rejetee') {
            throw $this->createAccessDeniedException();
        }

        return $this->formulaire($request, $demande);
    }

    #[Route('/demandes/{id}', name: 'demande', requirements: ['id' => '\d+'])]
    public function detail(Demande $demande, VisaRepository $visas, HistoriqueRepository $historiques, NotificationRepository $notifications): Response
    {
        $utilisateur = $this->utilisateur();
        if (!$this->circuit->peutVoir($demande, $utilisateur)) {
            throw $this->createAccessDeniedException();
        }
        $notifications->marquerLues($utilisateur, $demande);

        $visasParNiveau = [];
        $integrite = [];
        foreach ($visas->findBy(['demande' => $demande]) as $visa) {
            $visasParNiveau[$visa->niveau] = $visa;
            $integrite[$visa->niveau] = $this->circuit->estIntegre($visa);
        }

        return $this->render('demande/detail.html.twig', [
            'd' => $demande,
            'visas' => $visasParNiveau,
            'integrite' => $integrite,
            'historique' => $historiques->findBy(['demande' => $demande], ['le' => 'DESC', 'id' => 'DESC']),
            'acteur' => $this->circuit->estActeurAttendu($demande, $utilisateur),
            'peutTirerPdf' => $this->circuit->peutTirerPdf($demande, $utilisateur),
            'responsables' => $this->responsables(),
            'repertoire' => $this->fournisseurs->findActifs(),
            'validateurs' => $demande->statut === 'attente_n1' && $demande->demandeur === $utilisateur ? $this->utilisateurs->findValidateursPossibles($utilisateur) : [],
        ]);
    }

    #[Route('/demandes/{id}/action/{action}', name: 'demande_action', methods: ['POST'])]
    public function action(Request $request, Demande $demande, string $action): Response
    {
        $utilisateur = $this->utilisateur();
        if (!$this->isCsrfTokenValid('action'.$demande->id, (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré. Recommencez.');

            return $this->redirectToRoute('demande', ['id' => $demande->id]);
        }

        $champ = fn (string $nom): string => trim((string) $request->request->get($nom, ''));
        $nombre = fn (string $nom): int => (int) preg_replace('/\D/', '', $champ($nom));

        try {
            $message = match ($action) {
                'changer-validateur' => $this->changerValidateur($demande, $utilisateur, $champ('validateur')),
                'valider-n1' => $this->executer(fn () => $this->circuit->validerN1($demande, $utilisateur), 'FED validée : votre signature a été apposée.'),
                'rejeter' => $this->executerAvecMotif($champ('motif'), fn () => $this->circuit->rejeter($demande, $utilisateur, $champ('motif')), 'Demande rejetée : le demandeur est prévenu.'),
                'valider-raf' => $this->executer(fn () => $this->circuit->validerRaf($demande, $utilisateur, $champ('reserve')), 'Validation (1) enregistrée et signée.'),
                'retourner-n1' => $this->executerAvecMotif($champ('motif'), fn () => $this->circuit->retournerAuN1($demande, $utilisateur, $champ('motif')), 'FED retournée au N+1.'),
                'valider-cfo' => $this->validerCfo($request, $demande, $utilisateur, $nombre('montant'), $champ('reserve')),
                'retourner-raf' => $this->executerAvecMotif($champ('motif'), fn () => $this->circuit->retournerAuRaf($demande, $utilisateur, $champ('motif')), 'FED retournée au RAL/HF.'),
                'signer-menue' => $this->executer(fn () => $this->circuit->signerFicheMenue($demande, $utilisateur), 'Fiche de menues dépenses signée.'),
                'delivrer-bc' => $this->delivrerBc($request, $demande, $utilisateur),
                'confirmer-achat' => $this->confirmerAchat($request, $demande, $utilisateur),
                'viser-compta' => $this->viserCompta($request, $demande, $utilisateur),
                default => throw $this->createNotFoundException(),
            };
            $this->journal->noter($message, $demande->reference);
            $this->addFlash('success', $message);
        } catch (\InvalidArgumentException $e) {
            $this->addFlash('error', $e->getMessage());
        } catch (\LogicException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('demande', ['id' => $demande->id]);
    }

    #[Route('/demandes/{id}/pdf', name: 'demande_pdf')]
    public function pdf(Demande $demande, PdfFed $pdf): Response
    {
        if (!$this->circuit->peutTirerPdf($demande, $this->utilisateur())) {
            $this->journal->noter('Téléchargement du PDF refusé', $demande->reference);
            throw $this->createAccessDeniedException();
        }
        $this->journal->noter('Téléchargement du PDF de la FED', $demande->reference);

        return new Response($pdf->generer($demande), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('attachment; filename="%s.pdf"', $demande->reference),
        ]);
    }

    #[Route('/demandes/{id}/piece', name: 'demande_fichier')]
    public function fichier(Request $request, Demande $demande): Response
    {
        $nom = (string) $request->query->get('nom');
        $fichiersDeLaDemande = array_merge([$demande->fichierProforma, $demande->achatFacture], $demande->piecesJustificatives);
        $chemin = in_array($nom, $fichiersDeLaDemande, true) ? $this->fichiers->chemin($nom) : null;
        if (!$this->circuit->peutVoir($demande, $this->utilisateur()) || $chemin === null) {
            throw $this->createNotFoundException();
        }

        return (new BinaryFileResponse($chemin))->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $nom);
    }

    private function formulaire(Request $request, Demande $demande): Response
    {
        $utilisateur = $this->utilisateur();
        $validateurs = $this->utilisateurs->findValidateursPossibles($utilisateur);
        $erreurs = [];

        if ($request->isMethod('POST')) {
            $champ = fn (string $nom): string => trim((string) $request->request->get($nom, ''));
            $lignes = $request->request->all('proformas');
            $proformas = [];
            foreach ([0, 1, 2] as $i) {
                $fournisseur = trim((string) ($lignes[$i]['fournisseur'] ?? ''));
                $montant = (int) preg_replace('/\D/', '', (string) ($lignes[$i]['montant'] ?? ''));
                $proformas[] = [
                    'fournisseur' => $fournisseur,
                    'reference' => $fournisseur !== '' ? sprintf('%s-PF%d', $demande->reference, $i + 1) : '',
                    'montant' => $fournisseur !== '' ? $montant : 0,
                ];
                if (($fournisseur === '') !== ($montant === 0)) {
                    $erreurs['proformas'] = sprintf('Complétez la pro-forma %d (fournisseur et montant) ou videz-la.', $i + 1);
                }
            }
            if ($proformas[0]['fournisseur'] === '') {
                $erreurs['proformas'] = 'Renseignez au moins la pro-forma 1 (fournisseur et montant).';
            }

            $demande->objet = $champ('objet');
            $demande->precisions = $champ('precisions') ?: null;
            $demande->type = $champ('type') === Demande::MENUE ? Demande::MENUE : Demande::BON_COMMANDE;
            $demande->proformaJointe = $champ('proformaJointe') === 'oui';
            $demande->proformas = $proformas;
            $demande->montantEstime = $proformas[$demande->indexMoinsDisante()]['montant'];
            $demande->numeroCompteMd = $demande->estMenue() ? $utilisateur->getNumeroCompteMd() : null;
            $fichier = $request->files->get('fichierProforma');

            if (!$this->isCsrfTokenValid('fed', $champ('_token'))) {
                $erreurs['formulaire'] = 'Le formulaire a expiré. Recommencez.';
            }
            if (mb_strlen($demande->objet) < 5) {
                $erreurs['objet'] = "Décrivez l'objet de la dépense (5 caractères minimum).";
            }
            if ($demande->estMenue() && !$utilisateur->hasCompteMenuesDepenses()) {
                $erreurs['type'] = 'Une menue dépense nécessite un compte menues dépenses.';
            } elseif ($demande->estMenue() && $demande->montantEstime > Demande::PLAFOND_MENUE) {
                $erreurs['type'] = 'Au-delà de 250 000 FCFA, la demande doit passer en bon de commande.';
            }
            if ($demande->proformaJointe && $demande->fichierProforma === null) {
                $erreurFichier = $this->fichiers->verifier($fichier, true);
                if ($erreurFichier) {
                    $erreurs['fichierProforma'] = $erreurFichier;
                }
            }
            $choisi = $this->choisirValidateur($validateurs, $champ('validateur'));
            if ($choisi === null) {
                $erreurs['validateur'] = 'Choisissez dans la liste la personne qui validera votre FED.';
            } else {
                $demande->n1 = $choisi;
            }

            if (!$erreurs) {
                if ($demande->proformaJointe && $fichier) {
                    $demande->fichierProforma = $this->fichiers->enregistrer($fichier, $demande->reference.'_proforma');
                }
                if (!$demande->proformaJointe) {
                    $demande->fichierProforma = null;
                }
                $correction = $demande->id !== null;
                $this->circuit->soumettre($demande, $utilisateur);
                $this->journal->noter($correction ? 'FED corrigée et renvoyée au validateur' : 'FED créée et transmise au validateur', $demande->reference);
                $this->addFlash('success', sprintf('FED %s transmise à %s pour validation.', $demande->reference, $demande->n1->getNomComplet()));

                return $this->redirectToRoute('demande', ['id' => $demande->id]);
            }
        }

        return $this->render('demande/formulaire.html.twig', [
            'd' => $demande,
            'erreurs' => $erreurs,
            'correction' => $demande->id !== null,
            'raf' => $this->responsables()['raf'],
            'cfo' => $this->responsables()['cfo'],
            'validateurs' => $validateurs,
            'repertoire' => $this->fournisseurs->findActifs(),
        ]);
    }

    /** @param Utilisateur[] $validateurs */
    private function choisirValidateur(array $validateurs, string $id): ?Utilisateur
    {
        foreach ($validateurs as $validateur) {
            if ((string) $validateur->getId() === $id) {
                return $validateur;
            }
        }

        return null;
    }

    private function executer(callable $action, string $message): string
    {
        $action();

        return $message;
    }

    private function executerAvecMotif(string $motif, callable $action, string $message): string
    {
        if (mb_strlen($motif) < 10) {
            throw new \InvalidArgumentException('Le motif est obligatoire (10 caractères minimum).');
        }

        return $this->executer($action, $message);
    }

    private function validerCfo(Request $request, Demande $d, Utilisateur $cfo, int $montant, string $reserve): string
    {
        $proforma = (int) $request->request->get('proforma', -1);
        if (!isset($d->proformas[$proforma]) || $d->proformas[$proforma]['fournisseur'] === '') {
            throw new \InvalidArgumentException('Choisissez la pro-forma retenue.');
        }
        if ($montant <= 0) {
            throw new \InvalidArgumentException('Saisissez le montant validé.');
        }
        $this->circuit->validerCfo($d, $cfo, $proforma, $montant, $reserve);

        return $d->estMenue() ? 'FED validée : la fiche de menues dépenses est transmise au RAL/HF.' : 'FED validée : le bon de commande est à établir par la Comptabilité.';
    }

    private function changerValidateur(Demande $d, Utilisateur $demandeur, string $id): string
    {
        $nouveau = $this->choisirValidateur($this->utilisateurs->findValidateursPossibles($demandeur), $id);
        if ($nouveau === null) {
            throw new \InvalidArgumentException('Choisissez dans la liste la personne qui validera votre FED.');
        }
        $this->circuit->changerValidateur($d, $demandeur, $nouveau);

        return sprintf('Validateur changé : la FED est maintenant chez %s.', $nouveau->getNomComplet());
    }

    private function delivrerBc(Request $request, Demande $d, Utilisateur $compta): string
    {
        $lignes = [];
        foreach ($request->request->all('lignes') as $ligne) {
            $designation = trim((string) ($ligne['designation'] ?? ''));
            $quantite = (int) ($ligne['quantite'] ?? 0);
            $prix = (int) preg_replace('/\D/', '', (string) ($ligne['prixUnitaire'] ?? ''));
            if ($designation !== '' && $quantite > 0 && $prix > 0) {
                $lignes[] = ['designation' => $designation, 'quantite' => $quantite, 'prixUnitaire' => $prix];
            }
        }
        $fournisseur = trim((string) $request->request->get('fournisseur'));
        if ($fournisseur === '' || !$lignes) {
            throw new \InvalidArgumentException('Renseignez le fournisseur et au moins une ligne complète (désignation, quantité, prix).');
        }

        $this->circuit->delivrerBonDeCommande($d, $compta, [
            'fournisseur' => $fournisseur,
            'adresse' => trim((string) $request->request->get('adresse')) ?: null,
            'reference' => trim((string) $request->request->get('reference')) ?: null,
            'telephone' => trim((string) $request->request->get('telephone')) ?: null,
            'email' => trim((string) $request->request->get('email')) ?: null,
            'lignes' => $lignes,
            'conditions' => trim((string) $request->request->get('conditions')) ?: 'à la livraison',
        ]);

        return sprintf('Bon de commande %s délivré à Facilities.', $d->bcNumero);
    }

    private function confirmerAchat(Request $request, Demande $d, Utilisateur $facilities): string
    {
        $fournisseur = trim((string) $request->request->get('fournisseur'));
        $montant = (int) preg_replace('/\D/', '', (string) $request->request->get('montant'));
        $facture = $request->files->get('facture');
        $erreur = $this->fichiers->verifier($facture, true);
        if ($fournisseur === '' || $montant <= 0) {
            throw new \InvalidArgumentException('Renseignez le fournisseur et le montant payé.');
        }
        if ($erreur) {
            throw new \InvalidArgumentException('Facture ou reçu : '.$erreur);
        }
        $nom = $this->fichiers->enregistrer($facture, $d->reference.'_facture');
        $this->circuit->confirmerAchat($d, $facilities, $fournisseur, $montant, $nom, trim((string) $request->request->get('commentaire')));

        return 'Achat confirmé.';
    }

    private function viserCompta(Request $request, Demande $d, Utilisateur $compta): string
    {
        $nombre = fn (string $nom): int => (int) preg_replace('/\D/', '', (string) $request->request->get($nom));
        $imputation = trim((string) $request->request->get('imputation'));
        $designation = trim((string) $request->request->get('designation'));
        if ($imputation === '' || $designation === '' || $nombre('budgetPrevisionnel') <= 0) {
            throw new \InvalidArgumentException("Renseignez le budget prévisionnel, l'imputation et la désignation.");
        }
        $pieces = [];
        foreach ($request->files->all('pieces') as $piece) {
            if ($piece === null) {
                continue;
            }
            $erreur = $this->fichiers->verifier($piece, true);
            if ($erreur) {
                throw new \InvalidArgumentException('Pièce justificative : '.$erreur);
            }
            $pieces[] = $this->fichiers->enregistrer($piece, $d->reference.'_piece');
        }

        $this->circuit->viserCompta($d, $compta, [
            'budgetPrevisionnel' => $nombre('budgetPrevisionnel'),
            'realisationMensuelle' => $nombre('realisationMensuelle'),
            'imputation' => $imputation,
            'designation' => $designation,
            'pieces' => $pieces,
        ]);

        return sprintf('Fiche visée (N° %s) : la demande est clôturée.', $d->comptaNumero);
    }

    private function responsables(): array
    {
        return [
            'raf' => $this->utilisateurs->findUnParRole('ROLE_RAF'),
            'cfo' => $this->utilisateurs->findUnParRole('ROLE_CFO'),
            'dg' => $this->utilisateurs->findUnParRole('ROLE_DG'),
        ];
    }

    private function utilisateur(): Utilisateur
    {
        $utilisateur = $this->getUser();
        if (!$utilisateur instanceof Utilisateur) {
            throw $this->createAccessDeniedException();
        }

        return $utilisateur;
    }
}
