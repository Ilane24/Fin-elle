<?php

namespace App\Tests\Circuit;

use App\Entity\Demande;
use App\Entity\Notification;
use App\Entity\Utilisateur;
use App\Entity\Visa;
use App\Repository\DemandeRepository;
use App\Repository\UtilisateurRepository;
use App\Service\Circuit;
use App\Service\RappelsAchats;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Le circuit complet, sur la base de test chargée avec les données de démonstration.
 * Chaque test est annulé à la fin (DAMA Doctrine Test Bundle) : les tests ne se gênent pas.
 */
class CircuitTest extends KernelTestCase
{
    private Circuit $circuit;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->circuit = self::getContainer()->get(Circuit::class);
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    private function u(string $identifiant): Utilisateur
    {
        return self::getContainer()->get(UtilisateurRepository::class)->findOneBy(['email' => $identifiant.'@cofina-demo.com']);
    }

    private function fed(string $demandeur, string $type, int $montant, ?string $validateur = null): Demande
    {
        $auteur = $this->u($demandeur);
        $demande = new Demande(self::getContainer()->get(DemandeRepository::class)->prochaineReference(), $auteur);
        if ($validateur) {
            $demande->n1 = $this->u($validateur);
        }
        $demande->type = $type;
        $demande->objet = 'Demande de test';
        $demande->proformas = [['fournisseur' => 'Fournisseur test', 'reference' => 'PF1', 'montant' => $montant], ['fournisseur' => '', 'reference' => '', 'montant' => 0], ['fournisseur' => '', 'reference' => '', 'montant' => 0]];
        $demande->montantEstime = $montant;
        $demande->numeroCompteMd = $auteur->getNumeroCompteMd();
        $this->circuit->soumettre($demande, $auteur);

        return $demande;
    }

    private function jusquAuCfo(Demande $d, int $montant): void
    {
        $this->circuit->validerN1($d, $d->n1);
        $this->circuit->validerRaf($d, $this->u('carine.toro'), null);
        $this->circuit->validerCfo($d, $this->u('regis.kouame'), 0, $montant, null);
    }

    private function visa(Demande $d, string $niveau): ?Visa
    {
        return $this->em->getRepository(Visa::class)->findOneBy(['demande' => $d, 'niveau' => $niveau]);
    }

    public function testMenueDepenseSansDgAvecRepriseDesSignatures(): void
    {
        $d = $this->fed('fatou.diallo', Demande::MENUE, 90000);
        self::assertSame('attente_n1', $d->statut);
        $this->jusquAuCfo($d, 90000);

        self::assertSame('md_achat', $d->statut, 'RAL/HF et Direction Centrale ont déjà signé : leurs signatures sont reprises, pas de DG sous 150 001 FCFA.');
        self::assertTrue($this->visa($d, 'md_raf')->reprise);
        self::assertTrue($this->visa($d, 'md_dc')->reprise);
        self::assertNull($this->visa($d, 'md_dg'));
        self::assertNotNull($d->debutAchat);
    }

    public function testMenueDepenseAPartirDe150001DemandeLaDg(): void
    {
        $d = $this->fed('ibrahim.toure', Demande::MENUE, 180000);
        $this->jusquAuCfo($d, 180000);
        self::assertSame('md_dg', $d->statut);

        $this->circuit->signerFicheMenue($d, $this->u('mariam.bamba'));
        self::assertSame('md_achat', $d->statut);
    }

    public function testAuDelaDe250000LaMenueDepensePasseEnBonDeCommande(): void
    {
        $d = $this->fed('fatou.diallo', Demande::MENUE, 240000);
        $this->jusquAuCfo($d, 260000);
        self::assertSame(Demande::BON_COMMANDE, $d->type);
        self::assertSame('bc_compta', $d->statut);
    }

    public function testBonDeCommandeJusquALaCloture(): void
    {
        $d = $this->fed('awa.ndiaye', Demande::BON_COMMANDE, 400000);
        $this->jusquAuCfo($d, 400000);
        $this->circuit->delivrerBonDeCommande($d, $this->u('paul.yao'), [
            'fournisseur' => 'Prosuma Pro', 'adresse' => null, 'reference' => null, 'telephone' => null, 'email' => null,
            'lignes' => [['designation' => 'Bureau', 'quantite' => 2, 'prixUnitaire' => 200000]], 'conditions' => 'à la livraison',
        ]);
        self::assertSame('bc_achat', $d->statut);
        self::assertSame(400000, $d->bcTotal);
        self::assertMatchesRegularExpression('/^BC-\d{4}-\d{4}$/', $d->bcNumero);
        self::assertSame('paul.yao@cofina-demo.com', $d->bcDelivrePar->getEmail());
        self::assertNotNull($d->bcDelivreLe);
        self::assertNull($this->visa($d, 'bc'), 'La Comptabilité délivre le bon de commande sans le signer.');

        $this->circuit->confirmerAchat($d, $this->u('koffi.nguessan'), 'Prosuma Pro', 400000, 'facture.pdf', null);
        self::assertSame('cloturee', $d->statut);
    }

    public function testSeulLeValidateurChoisiPeutValiderEtJamaisLeDemandeur(): void
    {
        $d = $this->fed('fatou.diallo', Demande::BON_COMMANDE, 50000);
        self::assertFalse($this->circuit->estActeurAttendu($d, $this->u('fatou.diallo')));
        self::assertFalse($this->circuit->estActeurAttendu($d, $this->u('nadia.cisse')));
        self::assertTrue($this->circuit->estActeurAttendu($d, $this->u('serge.kouadio')));

        $this->expectException(\LogicException::class);
        $this->circuit->validerN1($d, $this->u('nadia.cisse'));
    }

    public function testRejetPuisCorrectionRepartDuDebutEnVersion2(): void
    {
        $d = $this->fed('eric.konan', Demande::BON_COMMANDE, 70000);
        $this->circuit->rejeter($d, $this->u('nadia.cisse'), 'Merci de joindre deux pro-formas.');
        self::assertSame('rejetee', $d->statut);

        $this->circuit->soumettre($d, $this->u('eric.konan'));
        self::assertSame('attente_n1', $d->statut);
        self::assertSame(2, $d->version);
        self::assertNull($d->motifRejet);
        self::assertNotNull($this->visa($d, 'demandeur'));
        self::assertNull($this->visa($d, 'n1'));
    }

    public function testRetourAuN1NeSupprimeQueLaSignatureDuN1(): void
    {
        $d = $this->fed('koffi.nguessan', Demande::BON_COMMANDE, 80000);
        $this->circuit->validerN1($d, $this->u('serge.kouadio'));
        $this->circuit->retournerAuN1($d, $this->u('carine.toro'), 'La pro-forma est illisible.');
        self::assertSame('attente_n1', $d->statut);
        self::assertNull($this->visa($d, 'n1'));
        self::assertNotNull($this->visa($d, 'demandeur'));
    }

    public function testUneModificationApresSignatureEstDetectee(): void
    {
        $d = $this->fed('awa.ndiaye', Demande::BON_COMMANDE, 300000);
        $this->jusquAuCfo($d, 300000);
        self::assertTrue($this->circuit->estIntegre($this->visa($d, 'cfo')));

        $d->montantValide = 3000000;
        self::assertFalse($this->circuit->estIntegre($this->visa($d, 'cfo')));
    }

    public function testNImporteQuelUtilisateurPeutEtreChoisiCommeValidateur(): void
    {
        $d = $this->fed('awa.ndiaye', Demande::BON_COMMANDE, 60000, 'paul.yao');
        self::assertFalse($this->circuit->estActeurAttendu($d, $this->u('serge.kouadio')), 'Le N+1 n\'a pas été choisi : il ne valide pas.');
        self::assertTrue($this->circuit->estActeurAttendu($d, $this->u('paul.yao')), 'Un comptable, simple collaborateur, peut valider.');

        $this->circuit->validerN1($d, $this->u('paul.yao'));
        self::assertSame('attente_raf', $d->statut);
    }

    public function testToutLeMondePeutFaireUneDemandeMemeSansN1(): void
    {
        self::assertNull($this->u('mariam.bamba')->getN1(), 'La DG est en haut de la hiérarchie : elle n\'a pas de N+1.');
        $d = $this->fed('mariam.bamba', Demande::BON_COMMANDE, 120000, 'regis.kouame');
        self::assertTrue($this->circuit->estActeurAttendu($d, $this->u('regis.kouame')));

        $this->circuit->validerN1($d, $this->u('regis.kouame'));
        self::assertSame('attente_raf', $d->statut);
    }

    public function testLeDemandeurPeutChangerDeValidateurAvantLaValidation(): void
    {
        $d = $this->fed('awa.ndiaye', Demande::BON_COMMANDE, 60000);
        self::assertSame($this->u('serge.kouadio'), $d->n1, 'Par défaut, le N+1 est proposé.');

        $this->circuit->changerValidateur($d, $this->u('awa.ndiaye'), $this->u('koffi.nguessan'));
        self::assertSame($this->u('koffi.nguessan'), $d->n1);
        self::assertFalse($this->circuit->estActeurAttendu($d, $this->u('serge.kouadio')));
        self::assertTrue($this->circuit->estActeurAttendu($d, $this->u('koffi.nguessan')));

        $this->expectException(\InvalidArgumentException::class);
        $this->circuit->changerValidateur($d, $this->u('awa.ndiaye'), $this->u('awa.ndiaye'));
    }

    public function testPersonneDAutreQueLeDemandeurNeChangeLeValidateur(): void
    {
        $d = $this->fed('awa.ndiaye', Demande::BON_COMMANDE, 60000);
        $this->expectException(\LogicException::class);
        $this->circuit->changerValidateur($d, $this->u('serge.kouadio'), $this->u('koffi.nguessan'));
    }

    public function testLesNotificationsPartentAussiParEmail(): void
    {
        $this->fed('fatou.diallo', Demande::BON_COMMANDE, 50000);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'To', 'serge.kouadio@cofina-demo.com');
        self::assertEmailHtmlBodyContains($email, 'vous a transmis la FED');
    }

    public function testRappelsAvantEcheanceEtAlertesDeRetard(): void
    {
        $rappels = self::getContainer()->get(RappelsAchats::class);
        $notifications = $this->em->getRepository(Notification::class);
        $d = $this->fed('fatou.diallo', Demande::MENUE, 90000);
        $this->jusquAuCfo($d, 90000);

        $d->debutAchat = new \DateTimeImmutable('-10 hours');
        $rappels->executer();
        self::assertFalse($d->rappelAchatEnvoye, 'Plus de 24 h restantes : pas encore de rappel.');

        $d->debutAchat = new \DateTimeImmutable('-50 hours');
        $rappels->executer();
        self::assertTrue($d->rappelAchatEnvoye);
        self::assertFalse($d->retardAchatSignale);

        $d->debutAchat = new \DateTimeImmutable('-80 hours');
        $rappels->executer();
        self::assertTrue($d->retardAchatSignale);

        $avant = $notifications->count(['demande' => $d]);
        $rappels->executer();
        self::assertSame($avant, $notifications->count(['demande' => $d]), "L'alerte n'est envoyée qu'une fois.");
    }
}
