# Le processus du bon de commande

```
1. Demandeur      crée la FED (type « Bon de commande »)
2. N+1            valide la FED
3. RAL/HF         validation (1)
4. CFO            validation (2) : choisit la pro-forma, fixe le montant
        ▼
5. COMPTABILITÉ   remplit le bon de commande, et le délivre à Facilities
        ▼                                         ← le délai de 72 h démarre ici
6. FACILITIES     tire la FED + le BC en PDF, fait signer le BC, achète,
                  confirme l'achat avec la facture
        ▼
7. Demande clôturée
```

## Le changement de l'étape 5

**Avant** : la Comptabilité « signait et délivrait » le bon de commande ; sa signature électronique était apposée et le BC portait la mention « Signé et verrouillé ».

**Maintenant** : la Comptabilité **remplit** le bon de commande et le **délivre** à Facilities, **sans signature électronique**, comme le prévoit le cahier des charges (§2.9 « Comptabilité : signature électronique : non »). L'application enregistre seulement **la date de délivrance et la personne** qui l'a délivré. Les trois signatures du BC (RAMG, CFO, Fournisseur) restent faites **à la main sur le bon imprimé**, comme sur le formulaire papier 05SUP03V03.

| | Avant | Maintenant |
|---|---|---|
| Bouton de la Comptabilité | « Signer et délivrer le bon de commande à Facilities » | « Délivrer le bon de commande à Facilities » |
| Ce qui est enregistré | Une signature (visa « bc ») avec empreinte | La date (`bc_delivre_le`) et l'auteur (`bc_delivre_par_id`) de la délivrance |
| Affichage | « Délivré à Facilities le … par … » + « Signé et verrouillé » | « Délivré à Facilities le … par … (Comptabilité) » |
| Frise des étapes | Étape « BC · Comptabilité » cochée par la signature | Cochée dès que le BC est délivré |
| PDF | « … · signé électroniquement » | « Délivré à Facilities le … par … (Comptabilité). » |

Une fois délivré, le bon de commande n'est plus modifiable dans l'application : le formulaire disparaît et la fiche passe en lecture seule pour tout le monde.

## Les fichiers modifiés

### La demande retient la délivrance (`src/Entity/Demande.php`)

```php
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $bcDelivreLe = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public ?Utilisateur $bcDelivrePar = null;
```

### Le circuit (`src/Service/Circuit.php`, méthode `delivrerBonDeCommande()`)

La ligne `$this->signer($d, 'bc', $compta);` est remplacée par :

```php
        $d->bcDelivreLe = new \DateTimeImmutable();
        $d->bcDelivrePar = $compta;
```

Le niveau « bc » est aussi retiré de la liste des signatures (`Visa::NIVEAUX`) et du calcul des empreintes.

### La migration

Elle ajoute les deux colonnes, **recopie** la date et l'auteur des bons de commande déjà délivrés (à partir de leur ancienne signature), puis supprime ces anciennes signatures « bc ». Aucune information n'est perdue :

```sql
UPDATE demande d INNER JOIN visa v ON v.demande_id = d.id AND v.niveau = 'bc'
    SET d.bc_delivre_le = v.signe_le, d.bc_delivre_par_id = v.signataire_id;
DELETE FROM visa WHERE niveau = 'bc';
```

### L'affichage

- `templates/demande/_bon_commande.html.twig` : le bouton, la date du BC et la ligne « Délivré à Facilities » utilisent `d.bcDelivreLe` et `d.bcDelivrePar`.
- `templates/demande/detail.html.twig` : l'étape « BC · Comptabilité » de la frise est cochée quand `d.bcDelivreLe` est rempli.
- `templates/pdf/fed.html.twig` : la date et la mention de délivrance du BC imprimé.

### Le test

`tests/Circuit/CircuitTest.php` vérifie maintenant que le BC délivré porte la date et le nom du comptable, et **qu'aucune signature « bc » n'est créée**.

## Pas à pas pour chaque personne

Voir le guide utilisateur (`guide-utilisateur/README.md`), parties 2 (demandeur), 3 à 5 (validations), 7 (Comptabilité) et 8 (Facilities).
