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
    const snapshot = () => [...new FormData(form)].map(([k, v]) => `${k}=${v instanceof File ? `${v.name}:${v.size}` : v}`).join('&');
    const initial = snapshot();
    let dirty = false;
    let submitting = false;
    const update = () => {
        dirty = form.hasAttribute('data-dirty') || form.querySelector('[data-error]') !== null || snapshot() !== initial;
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

// Compteurs de caractères « 16/40 » sous les champs limités.
for (const counter of document.querySelectorAll('[data-counter-for]')) {
    const field = document.getElementById(counter.dataset.counterFor);
    const refresh = () => {
        counter.textContent = `${field.value.length}/${field.maxLength}`;
        counter.classList.toggle('is-over', field.value.length >= field.maxLength);
    };
    field.addEventListener('input', refresh);
}

// Annonce : aperçu du bandeau, dates de programmation.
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
    const refresh = () => {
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

// Liste éditable (ingrédients) : ajouter, retirer, déplacer à la souris
// (poignée) ou au clavier (flèches haut et bas sur la poignée).
for (const list of document.querySelectorAll('[data-itemlist]')) {
    const field = list.parentElement;
    const template = field.querySelector('[data-item-template]');
    const add = field.querySelector('[data-item-add]');
    const changed = () => list.closest('form')?.dispatchEvent(new Event('input', { bubbles: true }));
    const renumber = () => {
        [...list.children].forEach((li, i) => {
            const input = li.querySelector('input');
            const name = input.value.trim() || `l’ingrédient ${i + 1}`;
            input.setAttribute('aria-label', `Ingrédient ${i + 1}`);
            li.querySelector('[data-item-move]').setAttribute('aria-label', `Déplacer ${name} (flèches haut et bas)`);
            li.querySelector('[data-item-remove]').setAttribute('aria-label', `Retirer ${name}`);
        });
        add.disabled = list.children.length >= Number(list.dataset.max);
    };
    add.addEventListener('click', () => {
        list.append(template.content.firstElementChild.cloneNode(true));
        renumber();
        list.lastElementChild.querySelector('input').focus();
        changed();
    });
    list.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-item-remove]');
        if (!remove) return;
        const li = remove.closest('[data-item]');
        const next = li.nextElementSibling ?? li.previousElementSibling;
        if (list.children.length === 1) li.querySelector('input').value = '';
        else li.remove();
        renumber();
        (next ?? list.firstElementChild).querySelector('input').focus();
        changed();
    });
    list.addEventListener('keydown', (event) => {
        const handle = event.target.closest('[data-item-move]');
        if (!handle || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
        event.preventDefault();
        const li = handle.closest('[data-item]');
        if (event.key === 'ArrowUp' && li.previousElementSibling) li.previousElementSibling.before(li);
        if (event.key === 'ArrowDown' && li.nextElementSibling) li.nextElementSibling.after(li);
        handle.focus();
        renumber();
        changed();
    });
    let dragged = null;
    list.addEventListener('pointerdown', (event) => {
        const handle = event.target.closest('[data-item-move]');
        if (!handle) return;
        dragged = handle.closest('[data-item]');
        dragged.classList.add('is-dragging');
        handle.setPointerCapture(event.pointerId);
    });
    list.addEventListener('pointermove', (event) => {
        if (!dragged) return;
        const over = document.elementFromPoint(event.clientX, event.clientY)?.closest('[data-item]');
        if (!over || over === dragged || over.parentElement !== list) return;
        const box = over.getBoundingClientRect();
        if (event.clientY < box.top + box.height / 2) over.before(dragged); else over.after(dragged);
    });
    const drop = () => {
        if (!dragged) return;
        dragged.classList.remove('is-dragging');
        dragged = null;
        renumber();
        changed();
    };
    list.addEventListener('pointerup', drop);
    list.addEventListener('pointercancel', drop);
    list.addEventListener('input', renumber);
    renumber();
}

// Photo : réduite à 2000 px dans le navigateur avant l'envoi (une photo de
// téléphone passe alors toujours sous les plafonds de l'hébergement) ; le
// serveur la recadre et l'optimise ensuite. Glisser-déposer sur la zone.
const MAX_PHOTO_SIDE = 2000;
const shrink = async (file) => {
    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, MAX_PHOTO_SIDE / Math.max(bitmap.width, bitmap.height));
        if (scale === 1 && file.size <= 3 * 1024 * 1024) return file;
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));
        return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
    } catch {
        return file; // format que le navigateur ne lit pas : le serveur tranchera
    }
};
for (const input of document.querySelectorAll('[data-photo-input]')) {
    const form = input.form;
    const zone = form.querySelector('[data-dropzone]');
    const title = form.querySelector('[data-dropzone-title]');
    const help = form.querySelector('[data-photo-help]');
    const submit = form.querySelector('[data-savebar-bar] button[type=submit]');
    let busy = false;
    const use = async (file) => {
        if (!file || busy) return;
        busy = true;
        if (submit) submit.disabled = true;
        if (title) title.textContent = 'Optimisation de la photo…';
        const ready = await shrink(file);
        const transfer = new DataTransfer();
        transfer.items.add(ready);
        input.files = transfer.files;
        const url = URL.createObjectURL(ready);
        for (const img of form.querySelectorAll('[data-photo-img]')) img.src = url;
        if (title) title.textContent = `${file.name} · prête à l’envoi`;
        if (help) help.textContent = `${file.name} : elle sera recadrée en 4:3 et optimisée à l’enregistrement.`;
        const remove = form.querySelector('[data-photo-remove]');
        if (remove) { remove.checked = false; remove.dispatchEvent(new Event('change', { bubbles: true })); }
        busy = false;
        if (submit) submit.disabled = false;
        form.dispatchEvent(new Event('change', { bubbles: true }));
    };
    // Remplacer input.files par le code ne déclenche pas « change » : pas de boucle.
    input.addEventListener('change', () => use(input.files[0]));
    zone?.addEventListener('dragover', (event) => { event.preventDefault(); zone.classList.add('is-over'); });
    zone?.addEventListener('dragleave', () => zone.classList.remove('is-over'));
    zone?.addEventListener('drop', (event) => {
        event.preventDefault();
        zone.classList.remove('is-over');
        use([...event.dataTransfer.files].find((f) => f.type.startsWith('image/')));
    });
    form.querySelector('[data-photo-remove]')?.addEventListener('change', (event) => {
        form.querySelector('[data-photo-current]')?.classList.toggle('is-removed', event.target.checked);
    });
}

// Pizza du moment : aide de l'interrupteur et aperçu du bloc de l'accueil.
const special = document.querySelector('[data-special-form]');
if (special) {
    const active = special.querySelector('#active');
    const help = special.querySelector('[data-active-help]');
    const value = (id) => special.querySelector(`#${id}`).value.trim();
    const set = (selector, text) => {
        const el = special.querySelector(selector);
        if (!el) return;
        el.textContent = text;
        el.hidden = text === '';
    };
    const refresh = () => {
        help.textContent = active.checked ? help.dataset.on : help.dataset.off;
        set('[data-sp-eyebrow]', `Pizza du moment${value('accroche') ? ` · ${value('accroche')}` : ''}`);
        set('[data-sp-name]', value('nom'));
        set('[data-sp-text]', value('pitch'));
        set('[data-sp-price]', value('prix') ? `${value('prix')} €` : '');
    };
    special.addEventListener('input', refresh);
    special.addEventListener('change', refresh);
}

// Toasts : ils disparaissent seuls.
for (const toast of document.querySelectorAll('[data-toast]')) {
    setTimeout(() => toast.remove(), 6000);
}
