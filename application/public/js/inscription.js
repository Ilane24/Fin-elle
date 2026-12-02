document.addEventListener('DOMContentLoaded', () => {
    const departement = document.querySelector('[data-departement]');
    const n1 = document.getElementById('n1');

    const afficherN1 = () => {
        const choix = departement.selectedOptions[0];
        if (departement.value === '') {
            n1.textContent = "Choisissez d'abord le département";
        } else if (choix.dataset.responsable) {
            n1.textContent = choix.dataset.responsable;
        } else {
            n1.textContent = "Pas encore de responsable : l'administrateur en désignera un.";
        }
    };

    departement.addEventListener('change', afficherN1);
    afficherN1();
});
