# Changement expliqué : le PDF de la FED reproduit le formulaire Word

**Ce que vous avez demandé** : que la FED tirée en PDF soit **fidèle au document transmis** (le formulaire Word 05SUP02V03 reproduit dans le cahier des charges).

![Aperçu de la FED générée](fed-pdf-apercu.png)

## 1. Ce qui a été corrigé

| Élément du formulaire Word | Avant | Maintenant |
|---|---|---|
| En-tête | Logo, titre, référence en 3 colonnes | `05SUP02V03` en gras italique à gauche, « FICHE D’ENGAGEMENT DE DEPENSES » au centre, trait rouge épais dessous |
| Police | Sans empattement | Avec empattement (DejaVu Serif), comme le Word |
| Titres de partie | Bandeaux gris | Centrés, en gras, entre un double trait et un trait épais |
| Champs | Petite étiquette au-dessus de la valeur | « Libellé : valeur » sur la même ligne, lignes séparées en pointillés |
| Partie Demandeur | Contenait « Montant estimé » et « Précisions » | Exactement : Date / Demandeur – Objet / Fonction – Service / Pro-forma ☐ oui ☐ non – Référence N°, puis Signature Demandeur – Signature Manager |
| Montant Achat | 5 cases `[X]` | Les **4 cases du Word** : ☐<50.000 ☐>50.000>100.000 ☐>100.000>1.500.000 ☐<1.500.000 |
| RAL/HF | Pas de Fonction ni de Nom | Fonction, Nom-Prénom, Montant Achat, Proforma 1 à 3 (Réf N°, Montant … FCFA), Réserve¹, Date, puis cadre « Signature : » |
| CFO | Mise en page différente | Fonction, Nom-Prénom, Proforma Retenue, Montant en Chiffre … FCFA, Montant en Lettre, Réserve², Date, puis cadre « Signature : » |
| Fond | — | Le logo Fin'Elle en filigrane très clair, comme sur le Word |

Le libellé du Word « **Service** » est conservé dans le PDF ; il affiche le département du demandeur. Les cases « Montant Achat » sont les mêmes à l'écran que dans le PDF (constante `TRANCHES` de `src/Entity/Demande.php`).

Une FED **pas encore finale** garde la mention rouge « DOCUMENT DE TRAVAIL » en travers de la page, pour qu'on ne la confonde pas avec la FED finale ; la FED tirée par Facilities à la fin du circuit n'a pas cette mention. Les pages suivantes (fiche de menues dépenses, bon de commande) ne changent pas.

## 2. Le code

### Les données transmises au PDF (`src/Service/PdfFed.php`)

```php
<?php

namespace App\Service;

use App\Entity\Demande;
use App\Repository\HistoriqueRepository;
use App\Repository\UtilisateurRepository;
use App\Repository\VisaRepository;
use Dompdf\Dompdf;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

class PdfFed
{
    public function __construct(
        private Environment $twig,
        private VisaRepository $visas,
        private HistoriqueRepository $historiques,
        private UtilisateurRepository $utilisateurs,
        #[Autowire('%kernel.project_dir%/public/images/logo-finelle.png')] private string $logo,
    ) {
    }

    public function generer(Demande $demande): string
    {
        $visas = [];
        foreach ($this->visas->findBy(['demande' => $demande]) as $visa) {
            $visas[$visa->niveau] = $visa;
        }

        $html = $this->twig->render('pdf/fed.html.twig', [
            'd' => $demande,
            'visas' => $visas,
            'raf' => isset($visas['raf']) ? $visas['raf']->signataire : $this->utilisateurs->findUnParRole('ROLE_RAF'),
            'cfo' => isset($visas['cfo']) ? $visas['cfo']->signataire : $this->utilisateurs->findUnParRole('ROLE_CFO'),
            'historique' => $this->historiques->findBy(['demande' => $demande], ['le' => 'ASC', 'id' => 'ASC']),
            'logo' => 'data:image/png;base64,'.base64_encode(file_get_contents($this->logo)),
        ]);

        $dompdf = new Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4');
        $dompdf->render();

        return $dompdf->output();
    }
}
```

Le PDF reçoit maintenant `raf` et `cfo` : la personne qui a signé (son visa) ou, si ce n'est pas encore fait, le RAL/HF et le CFO actuels. Ils remplissent « Fonction » et « Nom-Prénom ».

### Les cases « Montant Achat » (`src/Entity/Demande.php`)

```php
    public const TRANCHES = ['<50.000', '>50.000>100.000', '>100.000>1.500.000', '<1.500.000'];
```

Les libellés sont recopiés du Word, tels quels. La case cochée est calculée par `trancheDe()` (0, 1, 2 ou 3).

### La page FED du gabarit (`templates/pdf/fed.html.twig`, première page)

```twig
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 28px 34px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #000; }
    .filigrane-logo { position: fixed; top: 330px; left: 60px; width: 600px; opacity: .06; }
    .filigrane-travail { position: fixed; top: 45%; left: 0; right: 0; text-align: center; font-size: 46px; color: #DC092F; opacity: .12; transform: rotate(-30deg); }

    /* Fiche d'engagement de dépenses : reproduction du formulaire Word 05SUP02V03 */
    .w { font-family: "DejaVu Serif", serif; font-size: 10.5px; }
    .w-entete { width: 100%; border-collapse: collapse; }
    .w-entete td { padding: 0 0 4px; vertical-align: bottom; border: 0; }
    .w-code { width: 22%; font-weight: bold; font-style: italic; font-size: 12px; }
    .w-titre { text-align: center; font-weight: bold; font-size: 16px; }
    .w-rouge { height: 5px; background: #DC092F; margin-bottom: 14px; }
    .w-section { border-top: 4px double #000; border-bottom: 2px solid #000; text-align: center; font-weight: bold; font-size: 11.5px; padding: 4px 0; margin: 10px 0 0; }
    .w-cadre { width: 100%; border-collapse: collapse; border: 1px solid #000; border-top: 0; }
    .w-cadre td { padding: 5px 7px; border-bottom: 1px dashed #000; vertical-align: top; }
    .w-cadre tr:last-child td { border-bottom: 0; }
    .w-cadre td.sep { border-left: 1px dashed #000; }
    .w-sig { width: 100%; border-collapse: collapse; border: 2px solid #000; margin-top: 0; }
    .w-sig th { font-weight: bold; text-align: center; padding: 5px; font-size: 11px; }
    .w-sig th + th, .w-sig td + td { border-left: 2px solid #000; }
    .w-sig td { height: 66px; text-align: center; vertical-align: middle; padding: 4px; }
    .w-sig img { max-height: 48px; max-width: 200px; }
    .w-sig-bloc { border: 2px solid #000; border-bottom-width: 3px; margin-top: 18px; padding: 5px 7px 4px; min-height: 60px; }
    .w-sig-bloc img { max-height: 50px; max-width: 220px; }
    .w-meta { font-size: 8px; color: #444; }
    .w-case { font-family: "DejaVu Sans", sans-serif; }

    /* Fiche de menues dépenses et bon de commande */
    h1 { font-size: 13px; text-align: center; text-transform: uppercase; margin: 0; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    td, th { border: 1px solid #9AA0A6; padding: 5px 6px; vertical-align: top; text-align: left; }
    th { background: #ECEEF1; font-size: 9px; text-transform: uppercase; }
    .entete td { border: 0; border-bottom: 2px solid #DC092F; padding-bottom: 8px; }
    .code { font-style: italic; font-weight: bold; color: #646363; }
    .section { background: #ECEEF1; text-align: center; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
    .etiquette { color: #646363; font-size: 8.5px; display: block; }
    .signature { height: 70px; text-align: center; vertical-align: middle; }
    .signature img { max-height: 55px; max-width: 200px; }
    .meta { font-size: 8px; color: #646363; text-align: center; }
    .num { text-align: right; }
    .note { color: #A8201A; font-style: italic; font-weight: bold; font-size: 9px; }
    .saut { page-break-before: always; }
    .w-cadre, .w-sig { margin-bottom: 0; }
    .w-cadre td, .w-sig td, .w-sig th { border-top: 0; border-right: 0; }
    .w-cadre td { border-left: 0; }
    .w-sig th { background: none; text-transform: none; border-left: 0; border-bottom: 0; }
    .w-sig td { border-bottom: 0; border-left: 0; }
</style>
</head>
<body>
{% macro signature(visa, attente) %}
    {% if visa %}
        {% set image = image_signature(visa.signataire) %}
        {% if image %}<img src="{{ image }}" alt="">{% endif %}
        <div class="meta">{{ visa.signataire.nomComplet }} · {{ visa.signeLe|date('d/m/Y H:i') }}</div>
    {% else %}
        <span class="meta">{{ attente }}</span>
    {% endif %}
{% endmacro %}
{% import _self as m %}

<img class="filigrane-logo" src="{{ logo }}" alt="">
{% if not d.estFinale %}<div class="filigrane-travail">DOCUMENT DE TRAVAIL</div>{% endif %}

<div class="w">
    <table class="w-entete">
        <tr>
            <td class="w-code">05SUP02V03</td>
            <td class="w-titre">FICHE D’ENGAGEMENT DE DEPENSES</td>
            <td style="width:22%"></td>
        </tr>
    </table>
    <div class="w-rouge"></div>

    <div class="w-section">DEMANDEUR</div>
    <table class="w-cadre">
        <tr><td colspan="2">Date : {{ d.creeLe|date('d/m/Y') }}</td></tr>
        <tr>
            <td style="width:50%">Demandeur : {{ d.demandeur.nomComplet }}</td>
            <td class="sep">Objet : {{ d.objet }}</td>
        </tr>
        <tr>
            <td>Fonction : {{ d.demandeur.fonction }}</td>
            <td class="sep">Service : {{ d.demandeur.departement }}</td>
        </tr>
        <tr>
            <td>Pro-forma : <span class="w-case">{{ d.proformaJointe ? '☒' : '☐' }}</span> oui &nbsp;&nbsp;&nbsp;&nbsp; <span class="w-case">{{ d.proformaJointe ? '☐' : '☒' }}</span> non</td>
            <td class="sep">Référence N° : {{ d.reference }}</td>
        </tr>
    </table>
    <table class="w-sig">
        <tr><th style="width:50%">Signature Demandeur</th><th>Signature Manager</th></tr>
        <tr>
            <td>{{ m.signature(visas.demandeur ?? null, '') }}</td>
            <td>
                {{ m.signature(visas.n1 ?? null, '') }}
                {% if d.estValideeParRemplacant %}<div class="w-meta">En remplacement de {{ d.n1Absent.nomComplet }} (N+1 absent)</div>{% endif %}
            </td>
        </tr>
    </table>

    <div class="w-section" style="margin-top:18px">VALIDATION (1) DE LA DEMANDE PAR RAL/HF</div>
    <table class="w-cadre">
        <tr><td colspan="3">Fonction : {{ raf ? raf.fonction|upper }}</td></tr>
        <tr><td colspan="3">Nom-Prénom : {{ raf ? raf.nomComplet|upper }}</td></tr>
        <tr>
            <td colspan="3">Montant Achat :
                {% for i, libelle in constant('App\\Entity\\Demande::TRANCHES') %}
                    &nbsp;&nbsp;<span class="w-case">{{ visas.demandeur is defined and i == d.tranche ? '☒' : '☐' }}</span>{{ libelle }}
                {% endfor %}
            </td>
        </tr>
        {% for i in 0..2 %}
            {% set pf = d.proformas[i] ?? {fournisseur: '', reference: '', montant: 0} %}
            <tr>
                <td style="width:42%">Proforma {{ i + 1 }} : {{ pf.fournisseur }}</td>
                <td class="sep" style="width:30%">Réf N° : {{ pf.reference }}</td>
                <td class="sep">Montant : {{ pf.montant ? pf.montant|number_format(0, ',', ' ') }} FCFA</td>
            </tr>
        {% endfor %}
        <tr><td colspan="3">Réserve<sup>1</sup> : {{ d.reserveRaf }}</td></tr>
        <tr><td colspan="3">Date : {{ d.dateRaf ? d.dateRaf|date('d/m/Y') }}</td></tr>
    </table>
    <div class="w-sig-bloc">
        Signature :
        <div style="text-align:center">{{ m.signature(visas.raf ?? null, '') }}</div>
    </div>

    <div class="w-section" style="margin-top:18px">VALIDATION (2) DE LA DEMANDE PAR CFO</div>
    {% set retenue = d.proformaRetenue is not null ? d.proformas[d.proformaRetenue] : null %}
    <table class="w-cadre">
        <tr><td colspan="2">Fonction : {{ cfo ? cfo.fonction|upper }}</td></tr>
        <tr><td colspan="2">Nom-Prénom : {{ cfo ? cfo.nomComplet|upper }}</td></tr>
        <tr>
            <td style="width:26%">Proforma Retenue</td>
            <td class="sep">{{ retenue ? 'Proforma ' ~ (d.proformaRetenue + 1) ~ ' – ' ~ retenue.fournisseur ~ ' (Réf. ' ~ retenue.reference ~ ')' }}</td>
        </tr>
        <tr><td colspan="2">Montant en Chiffre : <b>{{ d.montantValide ? d.montantValide|number_format(0, ',', ' ') }} FCFA</b></td></tr>
        <tr><td colspan="2">Montant en Lettre : {{ d.montantLettres }}</td></tr>
        <tr><td colspan="2">Réserve<sup>2</sup> : {{ d.reserveCfo }}</td></tr>
        <tr><td colspan="2">Date : {{ d.dateCfo ? d.dateCfo|date('d/m/Y') }}</td></tr>
    </table>
    <div class="w-sig-bloc">
        Signature :
        <div style="text-align:center">{{ m.signature(visas.cfo ?? null, '') }}</div>
    </div>
</div>
```

**À retenir pour modifier ce PDF**

- Dompdf (la bibliothèque qui fabrique le PDF) comprend un HTML **simple** : la mise en page est faite avec des tableaux (`<table class="w-cadre">`), pas avec des grilles CSS modernes.
- Les classes qui commencent par `w-` (« Word ») ne servent qu'à la FED : `w-section` (titre entre double trait et trait épais), `w-cadre` (lignes en pointillés), `w-sig` (cases de signature côte à côte), `w-sig-bloc` (cadre « Signature : »).
- Les cases ☐ et ☒ sont des caractères (`&#9744;` / `&#9746;`) affichés avec la police DejaVu Sans, qui les contient.
- Pour changer un libellé, modifiez le texte dans ce fichier ; pour ajouter une ligne, ajoutez un `<tr><td colspan="…">Libellé : {{ valeur }}</td></tr>` dans le bon tableau.
