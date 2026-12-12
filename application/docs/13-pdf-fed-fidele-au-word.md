# Changement expliqué : le PDF reproduit les formulaires Word (FED, menues dépenses, bon de commande)

**Ce que vous avez demandé** : que la FED tirée en PDF soit **fidèle au document transmis** (le formulaire Word 05SUP02V03 reproduit dans le cahier des charges), puis la même chose pour la **fiche de menues dépenses** (Version 01) et le **bon de commande** (05SUP03V03).

![Aperçu de la FED générée](fed-pdf-apercu.png)

![Aperçu de la fiche de menues dépenses et du bon de commande](menue-bc-pdf-apercu.png)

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

Une FED **pas encore finale** garde la mention rouge « DOCUMENT DE TRAVAIL » en travers de la page, pour qu'on ne la confonde pas avec la FED finale ; la FED tirée par Facilities à la fin du circuit n'a pas cette mention.

### Fiche de menues dépenses et bon de commande

Les deux pages qui suivent la FED utilisent **la même présentation Word** (code du formulaire en haut à gauche, titre centré, trait rouge, titres entre double trait et trait épais, « Libellé : valeur », lignes en pointillés, cadres de signature) avec **le contenu de leurs formulaires** :

- **Fiche de menues dépenses (Version 01)** : Référence de la demande N° (Comptabilité) ; 1. Identification de la demande (Service, Date, Auteur, Numéro de compte de dépenses, Montant, Objet) et Signature du demandeur ; 2. Validation de la hiérarchie (tableau Responsable Achats et Moyens Généraux / Direction Centrale / Direction Générale : Nom et Prénoms, Date, Signature) ; note rouge « La copie de cette fiche doit être jointe au bordereau de retrait et archivée à la caisse. » ; 3. Évolution budgétaire ; 4. Justificatif(s) de la dépense ; Visa Comptabilité ; note rouge « Après décaissement des fonds… ».
- **Bon de commande (05SUP03V03)** : Date, N°, Nom fournisseur, Adresse, Référence, Téléphone, Email ; tableau N° / Désignation / Quantité / Prix unitaire / Montant et « MONTANT A PAYER » ; Montant HT en lettres ; Conditions (« – Paiement de … 100 % », « – Mode de paiement : par chèque (APSFD-CI) ») ; note « (*) Dépôt de la facture en 3 exemplaires… » ; cases de signature RAMG / CFO / Fournisseur (à signer sur le bon imprimé).

Les en-têtes des trois formulaires sont produits par **une seule macro** `entete(code, titre)` en haut du gabarit : changer la présentation de l'en-tête la change partout.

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

### Le gabarit complet (`templates/pdf/fed.html.twig`)

```twig
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
    @page { margin: 28px 34px; }
    body { font-family: "DejaVu Serif", serif; font-size: 10.5px; color: #000; }
    .filigrane-logo { position: fixed; top: 330px; left: 60px; width: 600px; opacity: .06; }
    .filigrane-travail { position: fixed; top: 45%; left: 0; right: 0; text-align: center; font-family: "DejaVu Sans", sans-serif; font-size: 46px; color: #DC092F; opacity: .12; transform: rotate(-30deg); }
    .saut { page-break-before: always; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 0; }

    /* Mise en page commune des formulaires Word (FED 05SUP02V03, fiche Version 01, BC 05SUP03V03) */
    .w-entete td { padding: 0 0 4px; vertical-align: bottom; }
    .w-code { width: 22%; font-weight: bold; font-style: italic; font-size: 12px; }
    .w-titre { text-align: center; font-weight: bold; font-size: 16px; }
    .w-rouge { height: 5px; background: #DC092F; margin-bottom: 14px; }
    .w-section { border-top: 4px double #000; border-bottom: 2px solid #000; text-align: center; font-weight: bold; font-size: 11.5px; padding: 4px 0; margin: 10px 0 0; }
    .w-section i { font-weight: normal; }
    .w-cadre { border: 1px solid #000; border-top: 0; }
    .w-cadre td { padding: 5px 7px; border-bottom: 1px dashed #000; vertical-align: top; }
    .w-cadre tr:last-child td { border-bottom: 0; }
    .w-cadre td.sep { border-left: 1px dashed #000; }
    .w-cadre.ouvert { border-bottom: 0; }
    .w-cadre.ouvert tr:last-child td { border-bottom: 1px dashed #000; }
    .w-sig { border: 2px solid #000; }
    .w-sig th { font-weight: bold; text-align: center; padding: 5px; font-size: 11px; }
    .w-sig th + th, .w-sig td + td { border-left: 2px solid #000; }
    .w-sig td { height: 66px; text-align: center; vertical-align: middle; padding: 4px; }
    .w-sig img { max-height: 48px; max-width: 200px; }
    .w-sig-bloc { border: 2px solid #000; border-bottom-width: 3px; margin-top: 18px; padding: 5px 7px 4px; min-height: 60px; }
    .w-sig-bloc img { max-height: 50px; max-width: 220px; }
    .w-grille { border: 1px solid #000; margin-top: 8px; }
    .w-grille th, .w-grille td { border: 1px solid #000; padding: 5px 6px; vertical-align: middle; }
    .w-grille th { font-weight: bold; text-align: center; }
    .w-grille img { max-height: 32px; max-width: 150px; }
    .w-num { text-align: right; }
    .w-total td { font-weight: bold; }
    .w-note { color: #C00000; font-style: italic; font-weight: bold; font-size: 9.5px; margin: 8px 0; }
    .w-meta { font-family: "DejaVu Sans", sans-serif; font-size: 8px; color: #444; }
    .w-case { font-family: "DejaVu Sans", sans-serif; }
</style>
</head>
<body>
{% macro signature(visa, attente) %}
    {% if visa %}
        {% set image = image_signature(visa.signataire) %}
        {% if image %}<img src="{{ image }}" alt="">{% endif %}
        <div class="w-meta">{{ visa.signataire.nomComplet }} · {{ visa.signeLe|date('d/m/Y H:i') }}</div>
    {% else %}
        <span class="w-meta">{{ attente }}</span>
    {% endif %}
{% endmacro %}
{% macro entete(code, titre) %}
    <table class="w-entete">
        <tr>
            <td class="w-code">{{ code }}</td>
            <td class="w-titre">{{ titre }}</td>
            <td style="width:22%"></td>
        </tr>
    </table>
    <div class="w-rouge"></div>
{% endmacro %}
{% import _self as m %}

<img class="filigrane-logo" src="{{ logo }}" alt="">
{% if not d.estFinale %}<div class="filigrane-travail">DOCUMENT DE TRAVAIL</div>{% endif %}

<div>
    {{ m.entete('05SUP02V03', 'FICHE D’ENGAGEMENT DE DEPENSES') }}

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

{% if d.estMenue and visas.md_raf is defined %}
    <div class="saut"></div>
    {{ m.entete('Version 01', 'FICHE DE MENUES DEPENSES') }}
    <table class="w-cadre" style="border-top:1px solid #000">
        <tr><td>Référence de la demande N° <i>(à renseigner par la Comptabilité, numéro d'ordre suivant la chronologie des dépenses)</i> : {{ d.comptaNumero }}</td></tr>
    </table>

    <div class="w-section">1. IDENTIFICATION DE LA DEMANDE <i>(à renseigner par le demandeur)</i></div>
    <table class="w-cadre">
        <tr>
            <td style="width:50%">Service : {{ d.demandeur.departement }}</td>
            <td class="sep">Date : {{ d.creeLe|date('d/m/Y') }}</td>
        </tr>
        <tr>
            <td>Auteur : {{ d.demandeur.nomComplet }}</td>
            <td class="sep">Numéro de compte de dépenses : {{ d.numeroCompteMd }}</td>
        </tr>
        <tr>
            <td>Montant : {{ d.montant|number_format(0, ',', ' ') }} FCFA</td>
            <td class="sep">Objet : {{ d.objet }}</td>
        </tr>
    </table>
    <div class="w-sig-bloc">
        Signature du demandeur :
        <div style="text-align:center">{{ m.signature(visas.demandeur ?? null, '') }}</div>
    </div>

    <div class="w-section" style="margin-top:18px">2. VALIDATION DE LA HIERARCHIE</div>
    <table class="w-grille">
        <tr><th style="width:32%"></th><th style="width:26%">Nom et Prénoms</th><th style="width:16%">Date</th><th>Signature</th></tr>
        {% for ligne in [['md_raf', 'Responsable Achats et Moyens Généraux'], ['md_dc', 'Direction Centrale'], ['md_dg', 'Direction Générale']] %}
            {% set visa = visas[ligne[0]] ?? null %}
            <tr>
                <td><b>{{ ligne[1] }}</b></td>
                <td>{{ visa ? visa.signataire.nomComplet|upper }}</td>
                <td>{{ visa ? visa.signeLe|date('d/m/Y') }}</td>
                <td style="height:40px; text-align:center">
                    {% if visa %}
                        {% set image = image_signature(visa.signataire) %}
                        {% if image %}<img src="{{ image }}" alt="">{% endif %}
                    {% elseif ligne[0] == 'md_dg' and not d.exigeSignatureDg %}
                        <span class="w-meta">Non requise (&lt; 150 001 FCFA)</span>
                    {% endif %}
                </td>
            </tr>
        {% endfor %}
    </table>
    <p class="w-note">La copie de cette fiche doit être jointe au bordereau de retrait et archivée à la caisse.</p>

    <div class="w-section">3. EVOLUTION BUDGETAIRE</div>
    <table class="w-cadre">
        <tr>
            <td style="width:50%">Budget prévisionnel mensuel : {{ d.budgetPrevisionnel is not null ? d.budgetPrevisionnel|number_format(0, ',', ' ') ~ ' FCFA' }}</td>
            <td class="sep">Réalisation mensuelle : {{ d.realisationMensuelle is not null ? d.realisationMensuelle|number_format(0, ',', ' ') ~ ' FCFA' }}</td>
        </tr>
    </table>

    <div class="w-section" style="margin-top:18px">4. JUSTIFICATIF(S) DE LA DEPENSE</div>
    <table class="w-cadre">
        <tr>
            <td style="width:50%">Imputation budgétaire : {{ d.imputation }}</td>
            <td class="sep">Désignation du type d'opération / Libellé : {{ d.designation }}</td>
        </tr>
        <tr>
            <td colspan="2">Pièce(s) justificative(s) : {{ ([d.achatFacture]|merge(d.piecesJustificatives)|filter(p => p))|length }} pièce(s) jointe(s)</td>
        </tr>
    </table>
    <div class="w-sig-bloc">
        Visa Comptabilité :
        <div style="text-align:center">{{ m.signature(visas.compta ?? null, '') }}</div>
    </div>
    <p class="w-note">Après décaissement des fonds, la fiche et les justificatifs de la dépense (factures, reçus) devront être transmis au service Comptabilité.</p>
{% endif %}

{% if d.bcNumero %}
    <div class="saut"></div>
    {{ m.entete('05SUP03V03', 'BON DE COMMANDE') }}
    <table class="w-cadre ouvert" style="border-top:1px solid #000">
        <tr>
            <td style="width:50%">Date : {{ d.bcDelivreLe ? d.bcDelivreLe|date('d/m/Y') }}</td>
            <td class="sep">N° : {{ d.bcNumero }}</td>
        </tr>
    </table>
    <table class="w-cadre ouvert">
        <tr><td>Nom fournisseur : {{ d.bcFournisseur }}</td></tr>
        <tr><td>Adresse : {{ d.bcAdresse }}</td></tr>
        <tr><td>Référence : {{ d.bcReference }}</td></tr>
    </table>
    <table class="w-cadre">
        <tr>
            <td style="width:50%">Téléphone : {{ d.bcTelephone }}</td>
            <td class="sep">Email : {{ d.bcEmail }}</td>
        </tr>
    </table>

    <table class="w-grille" style="margin-top:14px">
        <tr><th style="width:8%">N°</th><th>Désignation</th><th style="width:12%">Quantité</th><th style="width:18%">Prix unitaire</th><th style="width:18%">Montant</th></tr>
        {% for l in d.bcLignes %}
            <tr>
                <td style="text-align:center">{{ loop.index }}</td>
                <td>{{ l.designation }}</td>
                <td class="w-num">{{ l.quantite }}</td>
                <td class="w-num">{{ l.prixUnitaire|number_format(0, ',', ' ') }}</td>
                <td class="w-num">{{ (l.quantite * l.prixUnitaire)|number_format(0, ',', ' ') }}</td>
            </tr>
        {% endfor %}
        <tr class="w-total"><td colspan="4" style="text-align:center">MONTANT A PAYER</td><td class="w-num">{{ d.bcTotal|number_format(0, ',', ' ') }} FCFA</td></tr>
    </table>

    <table class="w-cadre" style="border-top:1px solid #000; margin-top:10px">
        <tr><td>Montant HT en lettres : {{ d.bcTotal|en_lettres }}</td></tr>
        <tr><td>Conditions :<br>– Paiement de {{ d.bcConditions }} 100 %<br>– Mode de paiement : par chèque (APSFD-CI)</td></tr>
    </table>
    <p class="w-note">(*) Dépôt de la facture en 3 exemplaires (1 originale + 2 copies) + BL + BC signé par le fournisseur lui-même.</p>

    <table class="w-sig" style="margin-top:10px">
        <tr><th style="width:33%">RAMG</th><th style="width:34%">CFO</th><th>Fournisseur</th></tr>
        <tr><td></td><td></td><td></td></tr>
    </table>
    {% if d.bcDelivreLe %}
        <p class="w-meta">Délivré à Facilities le {{ d.bcDelivreLe|date('d/m/Y à H:i') }}{{ d.bcDelivrePar ? ' par ' ~ d.bcDelivrePar.nomComplet }} (Comptabilité).</p>
    {% endif %}
{% endif %}
</body>
</html>
```

**À retenir pour modifier ce PDF**

- Dompdf (la bibliothèque qui fabrique le PDF) comprend un HTML **simple** : la mise en page est faite avec des tableaux (`<table class="w-cadre">`), pas avec des grilles CSS modernes.
- Les classes qui commencent par `w-` (« Word ») : `w-section` (titre entre double trait et trait épais), `w-cadre` (lignes en pointillés), `w-sig` (cases de signature côte à côte), `w-sig-bloc` (cadre « Signature : »), `w-grille` (tableaux à traits pleins : validation de la hiérarchie, lignes du bon de commande), `w-note` (notes rouges en italique).
- Dans le cadre du bon de commande, `table-layout: fixed` et `<colgroup>` fixent deux colonnes de 50 % : sans cela, Dompdf coupait les pointillés des lignes qui occupent toute la largeur.
- Les cases ☐ et ☒ sont des caractères (`&#9744;` / `&#9746;`) affichés avec la police DejaVu Sans, qui les contient.
- Pour changer un libellé, modifiez le texte dans ce fichier ; pour ajouter une ligne, ajoutez un `<tr><td colspan="…">Libellé : {{ valeur }}</td></tr>` dans le bon tableau.
