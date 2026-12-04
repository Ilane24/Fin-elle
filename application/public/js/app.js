document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-auto-fermeture]').forEach((message) => {
        setTimeout(() => {
            message.classList.add('disparait');
            setTimeout(() => message.remove(), 400);
        }, 5000);
    });

    document.querySelectorAll('[data-copier]').forEach((bouton) => {
        bouton.addEventListener('click', () => {
            const champ = document.querySelector(bouton.dataset.copier);
            champ.select();
            const copie = navigator.clipboard
                ? navigator.clipboard.writeText(champ.value)
                : Promise.resolve(document.execCommand('copy'));
            copie.then(() => {
                bouton.textContent = 'Copié !';
                setTimeout(() => { bouton.textContent = 'Copier'; }, 2000);
            });
        });
    });

    document.querySelectorAll('[data-filtre-tableau]').forEach((champ) => {
        const tableau = document.querySelector(champ.dataset.filtreTableau);
        champ.addEventListener('input', () => {
            const texte = champ.value.toLowerCase();
            tableau.querySelectorAll('tbody tr').forEach((ligne) => {
                const correspond = ligne.textContent.toLowerCase().includes(texte);
                ligne.style.display = correspond ? '' : 'none';
            });
        });
    });
});
