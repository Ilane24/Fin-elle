document.addEventListener('DOMContentLoaded', () => {
    const enNombre = (texte) => Number(String(texte).replace(/\D/g, '')) || 0;
    const avecEspaces = (nombre) => String(nombre).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');

    document.addEventListener('input', (evenement) => {
        if (evenement.target.matches('[data-montant]')) {
            const nombre = enNombre(evenement.target.value);
            evenement.target.value = nombre ? avecEspaces(nombre) : '';
        }
    });

    document.querySelectorAll('[data-remplit]').forEach((liste) => {
        liste.addEventListener('change', () => {
            const montant = liste.selectedOptions[0].dataset.montant;
            document.querySelector(liste.dataset.remplit).value = avecEspaces(montant);
        });
    });

    const bon = document.querySelector('[data-bon-commande]');
    if (!bon) {
        return;
    }

    const repertoire = bon.querySelector('[data-repertoire]');
    if (repertoire) {
        repertoire.addEventListener('change', () => {
            const choix = repertoire.selectedOptions[0];
            if (!choix.value) {
                return;
            }
            bon.querySelector('#fournisseur').value = choix.value;
            ['adresse', 'telephone', 'email'].forEach((champ) => {
                if (choix.dataset[champ]) {
                    bon.querySelector('#' + champ).value = choix.dataset[champ];
                }
            });
        });
    }
    const corps = bon.querySelector('[data-lignes]');
    const caseTotal = bon.querySelector('[data-total]');
    const avertissement = bon.querySelector('[data-avertissement]');
    const montantFed = Number(caseTotal.dataset.montantFed);

    function calculer() {
        let total = 0;
        corps.querySelectorAll('[data-ligne]').forEach((ligne) => {
            const quantite = Number(ligne.querySelector('[data-quantite]').value) || 0;
            const montant = quantite * enNombre(ligne.querySelector('[data-prix]').value);
            ligne.querySelector('[data-total-ligne]').textContent = montant ? avecEspaces(montant) + ' FCFA' : '';
            total += montant;
        });
        caseTotal.textContent = avecEspaces(total) + ' FCFA';
        avertissement.textContent = total > montantFed
            ? 'Attention : le total dépasse le montant validé sur la FED (' + avecEspaces(montantFed) + ' FCFA).'
            : '';
    }

    bon.querySelector('[data-ajouter-ligne]').addEventListener('click', () => {
        const numero = corps.querySelectorAll('[data-ligne]').length;
        const nouvelle = corps.querySelector('[data-ligne]').cloneNode(true);
        nouvelle.querySelector('td').textContent = numero + 1;
        nouvelle.querySelectorAll('input').forEach((champ) => {
            champ.name = champ.name.replace(/\[\d+\]/, '[' + numero + ']');
            champ.value = '';
        });
        corps.appendChild(nouvelle);
        calculer();
    });

    bon.addEventListener('input', calculer);
    calculer();
});
