<?php

namespace App\Tests\Unitaire;

use App\Service\MontantEnLettres;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MontantEnLettresTest extends TestCase
{
    public static function montants(): array
    {
        return [
            [0, 'Zéro franc CFA'],
            [21, 'Vingt et un francs CFA'],
            [80, 'Quatre-vingts francs CFA'],
            [85000, 'Quatre-vingt-cinq mille francs CFA'],
            [200, 'Deux cents francs CFA'],
            [1190000, 'Un million cent quatre-vingt-dix mille francs CFA'],
        ];
    }

    #[DataProvider('montants')]
    public function testConvertitLeMontantEnFrancais(int $montant, string $attendu): void
    {
        self::assertSame($attendu, (new MontantEnLettres())->convertir($montant));
    }
}
