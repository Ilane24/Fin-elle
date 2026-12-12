<?php

namespace App\Service;

class MontantEnLettres
{
    private const UNITES = ['zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix',
        'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf'];
    private const DIZAINES = ['', 'dix', 'vingt', 'trente', 'quarante', 'cinquante', 'soixante', 'soixante', 'quatre-vingt', 'quatre-vingt'];

    public function convertir(int $montant): string
    {
        if ($montant <= 0) {
            return 'Zéro franc CFA';
        }

        $milliards = intdiv($montant, 1000000000);
        $millions = intdiv($montant, 1000000) % 1000;
        $milliers = intdiv($montant, 1000) % 1000;
        $reste = $montant % 1000;

        $morceaux = [];
        if ($milliards) {
            $morceaux[] = $this->moinsDeMille($milliards, true).' milliard'.($milliards > 1 ? 's' : '');
        }
        if ($millions) {
            $morceaux[] = $this->moinsDeMille($millions, true).' million'.($millions > 1 ? 's' : '');
        }
        if ($milliers) {
            $morceaux[] = $milliers === 1 ? 'mille' : $this->moinsDeMille($milliers, false).' mille';
        }
        if ($reste) {
            $morceaux[] = $this->moinsDeMille($reste, true);
        }

        $texte = implode(' ', $morceaux).(!$milliers && !$reste ? ' de' : '').' francs CFA';

        return mb_strtoupper(mb_substr($texte, 0, 1)).mb_substr($texte, 1);
    }

    private function moinsDeCent(int $n): string
    {
        if ($n < 20) {
            return self::UNITES[$n];
        }
        $dizaine = intdiv($n, 10);
        $unite = $n % 10;

        if ($dizaine === 7 || $dizaine === 9) {
            return self::DIZAINES[$dizaine].($dizaine === 7 && $unite === 1 ? ' et ' : '-').self::UNITES[10 + $unite];
        }
        if ($unite === 0) {
            return $dizaine === 8 ? 'quatre-vingts' : self::DIZAINES[$dizaine];
        }
        if ($unite === 1 && $dizaine !== 8) {
            return self::DIZAINES[$dizaine].' et un';
        }

        return self::DIZAINES[$dizaine].'-'.self::UNITES[$unite];
    }

    private function moinsDeMille(int $n, bool $enFin): string
    {
        $centaines = intdiv($n, 100);
        $reste = $n % 100;

        $texte = '';
        if ($centaines) {
            $texte = $centaines === 1 ? 'cent' : self::UNITES[$centaines].' cent'.($reste === 0 && $enFin ? 's' : '');
        }
        if ($reste) {
            $fin = $this->moinsDeCent($reste);
            if (!$enFin && $fin === 'quatre-vingts') {
                $fin = 'quatre-vingt';
            }
            $texte .= ($texte ? ' ' : '').$fin;
        }

        return $texte;
    }
}
