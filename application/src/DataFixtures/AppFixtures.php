<?php

namespace App\DataFixtures;

use App\Command\CreerAdminCommand;
use App\Entity\Demande;
use App\Entity\Departement;
use App\Entity\Fournisseur;
use App\Entity\SignatureReference;
use App\Entity\Utilisateur;
use App\Repository\DemandeRepository;
use App\Service\ChiffrementSignature;
use App\Service\Circuit;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    private const DEPARTEMENTS = [
        'IT (Informatique Technology)',
        'OPERATION (OPS)',
        'FINANCES ET COMPTABILITES',
        'FACILITIES',
        'CALL CENTER',
        'CREDIT',
        'CONTROLE INTERNE',
        'REMEDIATION',
        'REMEDIAL',
        'RECOUVREMENT AMIABLE',
        'DIRECTION GÉNÉRALE',
    ];

    // [identifiant, prénom, nom, fonction, département, rôle, responsable du département ?, N+1 du responsable, compte menues dépenses]
    private const UTILISATEURS = [
        ['mariam.bamba', 'Mariam Yenita', 'Bamba', 'Directrice Générale', 'DIRECTION GÉNÉRALE', 'ROLE_DG', true, null, null],
        ['mireille.gbagbo', 'Mireille', 'Gbagbo', "Administratrice de l'application", 'IT (Informatique Technology)', 'ROLE_ADMIN', false, null, null],
        ['yves.brou', 'Yves', 'Brou', 'Responsable IT', 'IT (Informatique Technology)', 'ROLE_MANAGER', true, 'mariam.bamba', null],
        ['aminata.kone', 'Aminata', 'Koné', 'Responsable des Opérations', 'OPERATION (OPS)', 'ROLE_MANAGER', true, 'mariam.bamba', null],
        ['regis.kouame', 'Régis', 'Kouamé', 'Directeur Financier et Comptable', 'FINANCES ET COMPTABILITES', 'ROLE_CFO', true, 'mariam.bamba', null],
        ['paul.yao', 'Paul', 'Yao', 'Comptable', 'FINANCES ET COMPTABILITES', 'ROLE_COMPTA', false, null, null],
        ['serge.kouadio', 'Serge', 'Kouadio', 'Responsable Facilities', 'FACILITIES', 'ROLE_MANAGER', true, 'mariam.bamba', 'CMD-2026-003'],
        ['carine.toro', 'Carine', 'Toro', 'Responsable Achats et Moyens Généraux', 'FACILITIES', 'ROLE_RAF', false, null, null],
        ['fatou.diallo', 'Fatou', 'Diallo', 'Assistante Facilities', 'FACILITIES', 'ROLE_DEMANDEUR', false, null, 'CMD-2026-001'],
        ['awa.ndiaye', 'Awa', 'Ndiaye', 'Technicienne maintenance', 'FACILITIES', 'ROLE_DEMANDEUR', false, null, null],
        ['ibrahim.toure', 'Ibrahim', 'Touré', 'Chef de la sécurité', 'FACILITIES', 'ROLE_DEMANDEUR', false, null, 'CMD-2026-002'],
        ['koffi.nguessan', 'Koffi', "N'Guessan", 'Agent logistique (achats)', 'FACILITIES', 'ROLE_DEMANDEUR', false, null, null],
        ['nadia.cisse', 'Nadia', 'Cissé', 'Responsable Call Center', 'CALL CENTER', 'ROLE_MANAGER', true, 'mariam.bamba', null],
        ['eric.konan', 'Éric', 'Konan', 'Téléconseiller', 'CALL CENTER', 'ROLE_DEMANDEUR', false, null, null],
        ['adama.sanogo', 'Adama', 'Sanogo', 'Responsable Crédit', 'CREDIT', 'ROLE_MANAGER', true, 'mariam.bamba', null],
        ['aicha.traore', 'Aïcha', 'Traoré', 'Analyste crédit', 'CREDIT', 'ROLE_DEMANDEUR', false, null, null],
    ];

    public const ADMIN_PAR_DEFAUT = ['admin@cofina-demo.com', CreerAdminCommand::MOT_DE_PASSE_PAR_DEFAUT];

    private const FOURNISSEURS = [
        ['Bureau Vallée CI', 'fournisseur', 'Fournitures de bureau', '+225 27 22 44 10 10', 'contact@bureauvallee.ci', 'ABIDJAN, Cocody'],
        ['Clim Services', 'prestataire', 'Climatisation (vente, pose, entretien)', '+225 27 21 00 00 00', 'contact@climservices.ci', 'ABIDJAN, Zone 4'],
        ['Imprimerie Nationale', 'prestataire', 'Impression, supports de communication', '+225 27 20 30 40 50', 'devis@imprimerie.ci', 'ABIDJAN, Plateau'],
        ['Ivoire Sécurité', 'fournisseur', 'Vidéosurveillance, sécurité', '+225 27 22 50 60 70', 'ventes@ivoiresecurite.ci', 'ABIDJAN, Marcory'],
        ['Librairie de France', 'fournisseur', 'Papeterie, fournitures', '+225 27 20 30 30 30', 'pro@librairiedefrance.ci', 'ABIDJAN, Plateau'],
        ['Prosuma Pro', 'fournisseur', 'Mobilier et équipement', '+225 27 22 40 50 60', 'commandes@prosuma.ci', 'ABIDJAN, Treichville'],
    ];

    private const FACILITIES = ['serge.kouadio', 'fatou.diallo', 'koffi.nguessan'];

    public function __construct(
        private UserPasswordHasherInterface $hasher,
        private ChiffrementSignature $chiffrement,
        private Circuit $circuit,
        private DemandeRepository $demandes,
        #[Autowire('%kernel.project_dir%')] private string $dossierProjet,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $departements = [];
        foreach (self::DEPARTEMENTS as $nom) {
            $departements[$nom] = $manager->getRepository(Departement::class)->findOneBy(['nom' => $nom]) ?? new Departement($nom);
            $manager->persist($departements[$nom]);
        }

        $utilisateurs = [];
        foreach (self::UTILISATEURS as [$identifiant, $prenom, $nom, $fonction, $departement, $role, $responsable, $n1, $compteMd]) {
            $utilisateur = new Utilisateur();
            $utilisateur
                ->setPrenom($prenom)
                ->setNom($nom)
                ->setEmail($identifiant.'@cofina-demo.com')
                ->setFonction($fonction)
                ->setDepartement($departements[$departement])
                ->setRole($role)
                ->setFacilities(in_array($identifiant, self::FACILITIES, true))
                ->setMotDePasse($this->hasher->hashPassword($utilisateur, 'demo2026'));
            if ($compteMd) {
                $utilisateur->ouvrirCompteMenuesDepenses($compteMd);
            }
            if ($responsable) {
                $departements[$departement]->setResponsable($utilisateur);
            }
            $manager->persist($utilisateur);
            $utilisateurs[$identifiant] = $utilisateur;
        }
        foreach (self::UTILISATEURS as [$identifiant, , , , , , , $n1]) {
            if ($n1) {
                $utilisateurs[$identifiant]->setN1DuResponsable($utilisateurs[$n1]);
            }
        }

        $manager->flush();

        $administrateur = (new Utilisateur())
            ->setPrenom('Administrateur')
            ->setNom("Fin'Elle")
            ->setEmail(self::ADMIN_PAR_DEFAUT[0])
            ->setFonction("Administrateur de l'application")
            ->setDepartement($departements['IT (Informatique Technology)'])
            ->setRole('ROLE_ADMIN')
            ->setMotDePasseProvisoire(true);
        $administrateur->setMotDePasse($this->hasher->hashPassword($administrateur, self::ADMIN_PAR_DEFAUT[1]));
        $manager->persist($administrateur);
        $manager->flush();

        foreach ($utilisateurs as $utilisateur) {
            $image = $this->signatureDeDemonstration($utilisateur->getNomComplet());
            $manager->persist(new SignatureReference(
                $utilisateur,
                $this->chiffrement->chiffrer($image, $utilisateur),
                $this->chiffrement->chiffrer('[]', $utilisateur),
                1,
            ));
        }
        $manager->flush();

        foreach (self::FOURNISSEURS as [$nom, $type, $domaine, $telephone, $email, $adresse]) {
            $fournisseur = new Fournisseur();
            $fournisseur->nom = $nom;
            $fournisseur->type = $type;
            $fournisseur->domaine = $domaine;
            $fournisseur->telephone = $telephone;
            $fournisseur->email = $email;
            $fournisseur->adresse = $adresse;
            $fournisseur->ajoutePar = $utilisateurs['koffi.nguessan'];
            $manager->persist($fournisseur);
        }
        $manager->flush();

        $this->demandesDeDemonstration($utilisateurs);
    }

    private function demandesDeDemonstration(array $u): void
    {
        $fournitures = $this->fed($u['fatou.diallo'], Demande::MENUE, 'Achat de fournitures de bureau', [['Bureau Vallée CI', 85000], ['Librairie de France', 92500]]);
        $this->circuit->validerN1($fournitures, $u['serge.kouadio']);
        $this->circuit->validerRaf($fournitures, $u['carine.toro'], null);
        $this->circuit->validerCfo($fournitures, $u['regis.kouame'], 0, 85000, null);
        $facture = $this->factureDeDemonstration($fournitures);
        $this->circuit->confirmerAchat($fournitures, $u['koffi.nguessan'], 'Bureau Vallée CI', 84200, $facture, 'Remise de 800 FCFA obtenue.');
        $this->circuit->viserCompta($fournitures, $u['paul.yao'], [
            'budgetPrevisionnel' => 500000,
            'realisationMensuelle' => 215000,
            'imputation' => '6041 – Fournitures de bureau',
            'designation' => 'Achat de fournitures de bureau',
            'pieces' => [],
        ]);

        $cameras = $this->fed($u['ibrahim.toure'], Demande::MENUE, 'Remplacement des caméras du parking', [['Ivoire Sécurité', 180000], ['SOTRA Équipements', 195000]], 'Deux caméras hors service depuis la semaine dernière.');
        $this->circuit->validerN1($cameras, $u['serge.kouadio']);
        $this->circuit->validerRaf($cameras, $u['carine.toro'], 'Prévoir la garantie constructeur.');
        $this->circuit->validerCfo($cameras, $u['regis.kouame'], 0, 180000, null);

        $climatiseurs = $this->fed($u['awa.ndiaye'], Demande::BON_COMMANDE, 'Climatiseurs pour la salle serveur', [['Froid Industriel CI', 1250000], ['Clim Services', 1190000], ['Prosuma Pro', 1320000]]);
        $this->circuit->validerN1($climatiseurs, $u['serge.kouadio']);
        $this->circuit->validerRaf($climatiseurs, $u['carine.toro'], null);
        $this->circuit->validerCfo($climatiseurs, $u['regis.kouame'], 1, 1190000, 'Installation comprise dans le prix.');
        $this->circuit->delivrerBonDeCommande($climatiseurs, $u['paul.yao'], [
            'fournisseur' => 'Clim Services',
            'adresse' => 'ABIDJAN, Zone 4',
            'reference' => $climatiseurs->proformas[1]['reference'],
            'telephone' => '+225 27 21 00 00 00',
            'email' => 'contact@climservices.ci',
            'lignes' => [['designation' => 'Climatiseur split 24 000 BTU', 'quantite' => 2, 'prixUnitaire' => 545000], ['designation' => 'Pose et mise en service', 'quantite' => 1, 'prixUnitaire' => 100000]],
            'conditions' => 'à la livraison',
        ]);
        $climatiseurs->debutAchat = new \DateTimeImmutable('-80 hours');

        $mobilier = $this->fed($u['fatou.diallo'], Demande::BON_COMMANDE, 'Mobilier de la salle de réunion', [['Prosuma Pro', 450000], ['Bureau Vallée CI', 470000]]);
        $this->circuit->validerN1($mobilier, $u['serge.kouadio']);
        $this->circuit->validerRaf($mobilier, $u['carine.toro'], null);

        $this->fed($u['koffi.nguessan'], Demande::BON_COMMANDE, 'Rames de papier A4 (stock trimestriel)', [['Librairie de France', 320000], ['Bureau Vallée CI', 335000]]);

        $flyers = $this->fed($u['eric.konan'], Demande::BON_COMMANDE, 'Impression de flyers commerciaux', [['Imprimerie Nationale', 60000]]);
        $this->circuit->rejeter($flyers, $u['nadia.cisse'], 'Merci de joindre au moins deux pro-formas pour comparer les prix.');

        $this->fed($u['aicha.traore'], Demande::BON_COMMANDE, "Cartouches d'encre pour le service Crédit", [['Bureau Vallée CI', 145000], ['Ivoire Bureautique', 152000]], 'Adama est en congé : validation confiée à Aminata Koné.', $u['aminata.kone']);
    }

    private function fed(Utilisateur $demandeur, string $type, string $objet, array $offres, ?string $precisions = null, ?Utilisateur $remplacant = null): Demande
    {
        $demande = new Demande($this->demandes->prochaineReference(), $demandeur);
        if ($remplacant) {
            $demande->n1Absent = $demandeur->getN1();
            $demande->n1 = $remplacant;
        }
        $demande->type = $type;
        $demande->objet = $objet;
        $demande->precisions = $precisions;
        foreach ([0, 1, 2] as $i) {
            [$fournisseur, $montant] = $offres[$i] ?? ['', 0];
            $demande->proformas[] = [
                'fournisseur' => $fournisseur,
                'reference' => $fournisseur !== '' ? sprintf('%s-PF%d', $demande->reference, $i + 1) : '',
                'montant' => $montant,
            ];
        }
        $demande->montantEstime = $demande->proformas[$demande->indexMoinsDisante()]['montant'];
        $demande->numeroCompteMd = $demande->estMenue() ? $demandeur->getNumeroCompteMd() : null;
        $this->circuit->soumettre($demande, $demandeur);

        return $demande;
    }

    private function factureDeDemonstration(Demande $demande): string
    {
        $dossier = $this->dossierProjet.'/var/fichiers';
        if (!is_dir($dossier)) {
            mkdir($dossier, 0775, true);
        }
        $nom = $demande->reference.'_facture_demo.png';
        copy($this->dossierProjet.'/public/images/logo-finelle.png', $dossier.'/'.$nom);

        return $nom;
    }

    private function signatureDeDemonstration(string $nom): string
    {
        $image = imagecreatetruecolor(480, 160);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        $encre = imagecolorallocate($image, 20, 40, 90);
        imagesetthickness($image, 3);

        mt_srand(crc32($nom));
        $x = 30;
        $y = 90;
        while ($x < 440) {
            $suivantX = $x + mt_rand(8, 22);
            $suivantY = max(30, min(130, $y + mt_rand(-40, 40)));
            imageline($image, $x, $y, $suivantX, $suivantY, $encre);
            [$x, $y] = [$suivantX, $suivantY];
        }
        imageline($image, 40, 125, 420, 115, $encre);
        mt_srand();

        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }
}
