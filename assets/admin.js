// Point d'entrée du dashboard. Volontairement distinct de `app.js` : le
// back-office ne charge ni le CSS du site public, ni les mesures d'audience —
// on ne suit pas l'activité de l'équipe. Pas de Stimulus non plus : quelques
// comportements en JS natif suffisent, et tout fonctionne sans eux.
import './styles/admin.css';

const formatDelay = (seconds) => `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;

// Code collé « 204 815 » ou « 204-815 » : seuls les chiffres comptent.
for (const input of document.querySelectorAll('input[autocomplete="one-time-code"]')) {
    input.addEventListener('input', () => {
        const digits = input.value.replace(/\D/g, '').slice(0, 6);
        if (digits !== input.value) input.value = digits;
    });
    // Code refusé : la saisie reste, entièrement sélectionnée, pour corriger vite.
    if (input.getAttribute('aria-invalid') === 'true') input.select();
}

// Après un renvoi, « Renvoyer le code » se grise le temps d'un compte à rebours
// (anti-rafale côté navigateur ; la vraie limite est tenue par le serveur).
for (const button of document.querySelectorAll('[data-cooldown]')) {
    const label = button.textContent;
    let left = Number(button.dataset.cooldown);
    const tick = () => {
        if (left <= 0) {
            button.disabled = false;
            button.removeAttribute('aria-disabled');
            button.textContent = label;
            return;
        }
        button.disabled = true;
        button.setAttribute('aria-disabled', 'true');
        button.textContent = `Renvoyer dans ${formatDelay(left)}`;
        left -= 1;
        setTimeout(tick, 1000);
    };
    tick();
}

// Trop de demandes : le bouton se réactive seul à l'heure de reprise.
for (const button of document.querySelectorAll('[data-retry-at]')) {
    const wait = Number(button.dataset.retryAt) * 1000 - Date.now();
    setTimeout(() => {
        button.disabled = false;
        button.textContent = button.dataset.retryLabel;
    }, Math.max(0, wait));
}
