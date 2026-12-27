document.addEventListener('DOMContentLoaded', () => {
    const validateur = document.getElementById('validateur');
    const recherche = document.getElementById('rechercheValidateur');
    const resultat = document.getElementById('resultatRecherche');
    if (!validateur || !recherche) {
        return;
    }

    const groupe = validateur.querySelector('optgroup');
    const options = [...groupe.children];
    const sansAccents = (texte) => texte.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    recherche.addEventListener('input', () => {
        const mots = sansAccents(recherche.value.trim()).split(/\s+/).filter(Boolean);
        options.forEach((option) => option.remove());
        const correspond = (option) => mots.every((mot) => sansAccents(option.textContent).includes(mot));
        options.filter((option) => option.selected || correspond(option)).forEach((option) => groupe.append(option));
        resultat.textContent = mots.length ? options.filter(correspond).length + ' personne(s) trouvée(s) : ouvrez la liste ci-dessous pour choisir.' : '';
    });

    validateur.addEventListener('change', () => {
        const nom = validateur.selectedOptions[0].dataset.nom;
        document.querySelectorAll('[data-nom-validateur]').forEach((zone) => {
            zone.textContent = nom;
        });
    });
});
