<?php

namespace App\Tests\Unitaire;

use App\Entity\Demande;
use App\Entity\Departement;
use App\Entity\Utilisateur;
use PHPUnit\Framework\TestCase;

class DemandeTest extends TestCase
{
    private function demande(array $montants): Demande
    {
        $departement = new Departement('TEST');
        $chef = (new Utilisateur())->setDepartement($departement);
        $departement->setResponsable($chef);
        $demande = new Demande('FED-TEST-0001', (new Utilisateur())->setDepartement($departement));
        foreach ($montants as $i => $montant) {
            $demande->proformas[] = ['fournisseur' => $montant ? 'F'.$i : '', 'reference' => '', 'montant' => $montant];
        }

        return $demande;
    }

    public function testLaTrancheSuitLesCasesDuFormulaireWord(): void
    {
        self::assertSame(0, Demande::trancheDe(49999));
        self::assertSame(1, Demande::trancheDe(100000));
        self::assertSame(2, Demande::trancheDe(1500000));
        self::assertSame(3, Demande::trancheDe(1500001));
        self::assertCount(4, Demande::TRANCHES);
    }

    public function testLaProFormaLaMoinsChereEstRetenueParDefaut(): void
    {
        self::assertSame(1, $this->demande([92500, 85000, 0])->indexMoinsDisante());
        self::assertSame(0, $this->demande([60000, 0, 0])->indexMoinsDisante());
    }

    public function testLaSignatureDgEstExigeeDes150001(): void
    {
        $demande = $this->demande([150000]);
        $demande->montantValide = 150000;
        self::assertFalse($demande->exigeSignatureDg());
        $demande->montantValide = 150001;
        self::assertTrue($demande->exigeSignatureDg());
    }

    public function testLeDelaiDAchatEstDe72Heures(): void
    {
        $demande = $this->demande([1000]);
        self::assertFalse($demande->estEnRetard());
        $demande->debutAchat = new \DateTimeImmutable('-71 hours');
        self::assertFalse($demande->estEnRetard());
        $demande->debutAchat = new \DateTimeImmutable('-73 hours');
        self::assertTrue($demande->estEnRetard());
    }
}
