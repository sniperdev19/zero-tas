'use strict';

document.querySelectorAll('[data-voir]').forEach((bouton) => {
    bouton.addEventListener('click', () => {
        const champ = document.getElementById(bouton.dataset.voir);
        const visible = champ.type === 'password';
        champ.type = visible ? 'text' : 'password';
        bouton.textContent = visible ? 'Masquer' : 'Afficher';
        bouton.setAttribute('aria-pressed', String(visible));
    });
});
