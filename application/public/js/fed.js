document.addEventListener('DOMContentLoaded', () => {
    const formulaire = document.getElementById('formulaireFed');
    const zoneProforma = document.getElementById('zoneProforma');
    const montantEstime = document.getElementById('montantEstime');
    const alertePlafond = document.getElementById('alertePlafond');
    const plafond = Number(alertePlafond.dataset.plafond);

    const enNombre = (texte) => Number(texte.replace(/\D/g, '')) || 0;
    const avecEspaces = (nombre) => String(nombre).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    const trancheDe = (montant) => (montant < 50000 ? 0 : montant <= 100000 ? 1 : montant <= 1500000 ? 2 : 3);

    function mettreAJour() {
        const montants = [];
        formulaire.querySelectorAll('[data-proforma]').forEach((ligne) => {
            const fournisseur = ligne.querySelector('input[name$="[fournisseur]"]').value.trim();
            const reference = ligne.querySelector('[data-reference]');
            const montant = enNombre(ligne.querySelector('[data-montant]').value);
            reference.value = fournisseur ? reference.dataset.reference : '';
            if (fournisseur && montant > 0) {
                montants.push(montant);
            }
        });

        const moinsDisant = montants.length ? Math.min(...montants) : 0;
        montantEstime.value = moinsDisant ? avecEspaces(moinsDisant) + ' FCFA' : '';
        document.querySelectorAll('#tranches [data-tranche]').forEach((tranche) => {
            tranche.classList.toggle('on', moinsDisant > 0 && Number(tranche.dataset.tranche) === trancheDe(moinsDisant));
        });

        const menue = formulaire.querySelector('input[name="type"][value="menue"]:checked');
        alertePlafond.textContent = menue && moinsDisant > plafond
            ? 'Montant supérieur à ' + avecEspaces(plafond) + ' FCFA : choisissez « Bon de commande ».'
            : '';
    }

    formulaire.querySelectorAll('[data-montant]').forEach((champ) => {
        champ.addEventListener('input', () => {
            const nombre = enNombre(champ.value);
            champ.value = nombre ? avecEspaces(nombre) : '';
        });
    });

    formulaire.querySelectorAll('input[name="proformaJointe"]').forEach((bouton) => {
        bouton.addEventListener('change', () => {
            zoneProforma.hidden = bouton.value !== 'oui';
        });
    });

    const validateur = document.getElementById('validateur');
    const recherche = document.getElementById('rechercheValidateur');
    const resultat = document.getElementById('resultatRecherche');
    const groupes = [...validateur.querySelectorAll('optgroup')].map((groupe) => ({ groupe, options: [...groupe.children] }));
    const sansAccents = (texte) => texte.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    recherche.addEventListener('input', () => {
        const mots = sansAccents(recherche.value.trim()).split(/\s+/).filter(Boolean);
        let trouves = 0;
        groupes.forEach(({ groupe, options }) => {
            options.forEach((option) => option.remove());
            options
                .filter((option) => option.selected || mots.every((mot) => sansAccents(option.textContent).includes(mot)))
                .forEach((option) => {
                    groupe.append(option);
                    if (!option.disabled) {
                        trouves++;
                    }
                });
        });
        resultat.textContent = mots.length ? trouves + ' remplaçant(s) trouvé(s) : ouvrez la liste ci-dessous pour choisir.' : '';
    });

    validateur.addEventListener('change', () => {
        const nom = validateur.selectedOptions[0].dataset.nom;
        document.querySelectorAll('[data-nom-validateur]').forEach((zone) => {
            zone.textContent = nom;
        });
    });

    formulaire.addEventListener('input', mettreAJour);
    formulaire.addEventListener('change', mettreAJour);
    mettreAJour();
});
