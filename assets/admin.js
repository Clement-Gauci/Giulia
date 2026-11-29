// Point d'entrée du dashboard. Volontairement distinct de `app.js` : le
// back-office ne charge ni le CSS du site public, ni les mesures d'audience —
// on ne suit pas l'activité de l'équipe. Pas de Stimulus non plus : quelques
// comportements en JS natif suffisent, et tout fonctionne sans eux.
// Une seule feuille importée (voir admin.css).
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

// Envoi en cours (états A1c et B1c) : bouton occupé, saisie figée, pas de
// double envoi. Le serveur reste seul juge ; sans JS, le formulaire marche.
const spinner = '<svg class="ui-spinner" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-6.22-8.56"></path></svg>';
for (const form of document.querySelectorAll('form[data-busy-label]')) {
    form.addEventListener('submit', (event) => {
        if (form.dataset.busy) {
            event.preventDefault();
            return;
        }
        form.dataset.busy = '1';
        const submitter = event.submitter ?? form.querySelector('.ui-btn--primary');
        const button = submitter?.classList.contains('ui-btn--primary') ? submitter : form.querySelector('.ui-btn--primary');
        if (button) {
            button.classList.add('is-loading');
            button.setAttribute('aria-busy', 'true');
            button.innerHTML = spinner + form.dataset.busyLabel;
        }
        for (const input of form.querySelectorAll('input:not([type=hidden]):not([type=checkbox])')) input.readOnly = true;
        for (const box of form.querySelectorAll('input[type=checkbox]')) box.addEventListener('click', (e) => e.preventDefault());
    });
}

// Menu mobile (pattern Application) : tiroir ouvert par le bouton de la barre
// du haut, fermé par le voile, le bouton de fermeture ou Échap ; le focus
// entre dans le tiroir et revient au bouton.
const app = document.querySelector('[data-app]');
if (app) {
    const opener = app.querySelector('[data-menu-open]');
    const sidebar = app.querySelector('.ui-sidebar');
    const setOpen = (open) => {
        app.classList.toggle('is-menu-open', open);
        opener?.setAttribute('aria-expanded', String(open));
        if (open) sidebar?.querySelector('a, button')?.focus();
        else opener?.focus();
    };
    opener?.addEventListener('click', () => setOpen(true));
    for (const closer of app.querySelectorAll('[data-menu-close]')) closer.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && app.classList.contains('is-menu-open')) setOpen(false);
    });
}

// Fenêtres (ajout, modification, confirmation) : Échap revient à la liste,
// comme « Annuler » ; le focus reste dans la fenêtre.
const dialog = document.querySelector('[data-dialog]');
if (dialog) {
    const close = dialog.querySelector('[data-dialog-close]');
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && close) window.location.assign(close.href);
        if (event.key !== 'Tab') return;
        const focusables = [...dialog.querySelectorAll('a[href], button, input, select, textarea')].filter((el) => !el.disabled);
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
}

// Fermetures : aperçu « En congés · réouverture le … » recalculé par le serveur
// (horaires et autres fermetures) à chaque changement de la date de fin.
const closureForm = document.querySelector('[data-closure-form]');
if (closureForm) {
    const preview = closureForm.querySelector('[data-preview]');
    const until = closureForm.querySelector('input[name=until]');
    const from = closureForm.querySelector('input[name=from]');
    const refresh = async () => {
        if (!until.value) return;
        try {
            const response = await fetch(`${closureForm.dataset.previewUrl}?au=${encodeURIComponent(until.value)}`, { headers: { Accept: 'application/json' } });
            const { label } = await response.json();
            preview.innerHTML = label.replace('En congés', '<b>En congés</b>');
        } catch { /* l'aperçu n'est qu'une aide */ }
    };
    until.addEventListener('change', refresh);
    // Une fermeture d'un jour : « au » suit « du » tant qu'il est vide ou avant.
    from.addEventListener('change', () => {
        if (!until.value || until.value < from.value) { until.value = from.value; refresh(); }
    });
}

// Barre « Modifications non enregistrées » : visible sans JavaScript ; ici,
// cachée jusqu'au premier changement, avec confirmation avant de quitter.
for (const form of document.querySelectorAll('[data-savebar]')) {
    const bar = form.querySelector('[data-savebar-bar]');
    const initial = new URLSearchParams(new FormData(form)).toString();
    let dirty = form.querySelector('[data-error]') !== null;
    let submitting = false;
    const update = () => {
        dirty = form.querySelector('[data-error]') !== null || new URLSearchParams(new FormData(form)).toString() !== initial;
        bar.hidden = !dirty;
    };
    update();
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    form.addEventListener('submit', () => { submitting = true; });
    window.addEventListener('beforeunload', (event) => {
        if (dirty && !submitting) event.preventDefault();
    });
    bar.querySelector('a')?.addEventListener('click', () => { submitting = true; });
}

// Annonce : compteurs, aperçu du bandeau, dates de programmation.
const announcement = document.querySelector('[data-announcement-form]');
if (announcement) {
    const title = announcement.querySelector('#titre');
    const text = announcement.querySelector('#texte');
    const active = announcement.querySelector('#active');
    const scheduled = announcement.querySelector('#scheduled');
    const dates = announcement.querySelector('[data-dates]');
    const preview = announcement.querySelector('[data-preview]');
    const label = announcement.querySelector('[data-preview-label]');
    const labelOn = active.checked && title.value ? label.textContent : 'En haut de toutes les pages du site';
    const counters = [...announcement.querySelectorAll('[data-counter-for]')];
    const refresh = () => {
        for (const counter of counters) {
            const field = announcement.querySelector(`#${counter.dataset.counterFor}`);
            const max = field.maxLength;
            counter.textContent = `${field.value.length}/${max}`;
            counter.classList.toggle('is-over', field.value.length >= max);
        }
        const shown = active.checked && title.value.trim() !== '';
        preview.classList.toggle('is-muted', !shown);
        label.textContent = shown ? labelOn : 'Aucune annonce';
        preview.replaceChildren();
        if (shown) {
            const b = document.createElement('b');
            b.textContent = title.value;
            preview.append(b, text.value ? ` · ${text.value}` : '');
        } else {
            preview.textContent = preview.dataset.empty;
        }
        dates.hidden = !scheduled.checked;
    };
    announcement.addEventListener('input', refresh);
    announcement.addEventListener('change', refresh);
}

// Toasts : ils disparaissent seuls.
for (const toast of document.querySelectorAll('[data-toast]')) {
    setTimeout(() => toast.remove(), 6000);
}
