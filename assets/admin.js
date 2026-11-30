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

// Fenêtres et tiroir (ajout, modification, confirmation) : Échap revient à
// la liste, comme « Annuler » ; le focus reste dans la fenêtre du dessus (la
// confirmation passe avant le tiroir) et va au premier champ en erreur.
const dialog = document.querySelector('[data-dialog-top]') ?? document.querySelector('[data-dialog]');
if (dialog) {
    const close = dialog.querySelector('[data-dialog-close]');
    const invalid = dialog.querySelector('[aria-invalid="true"]');
    if (invalid) invalid.focus();
    else if (!dialog.querySelector('[autofocus]') && !dialog.contains(document.activeElement)) dialog.querySelector('h2')?.setAttribute('tabindex', '-1'), dialog.querySelector('h2')?.focus();
    document.addEventListener('keydown', (event) => {
        if (document.querySelector('[data-crop]:not([hidden])')) return; // le recadrage gère ses touches
        if (event.key === 'Escape' && close) window.location.assign(close.href);
        if (event.key !== 'Tab') return;
        const focusables = [...dialog.querySelectorAll('a[href], button, input, select, textarea, [tabindex="0"]')].filter((el) => !el.disabled && !el.hidden && el.offsetParent !== null);
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
}

// Fermetures et jours spéciaux (CNT-04 v2) : choix Fermé / Horaires
// spéciaux sur place (dates et motif gardés), créneaux en champs d'heure
// (1 à 4), frise d'aperçu en lecture seule, aperçu recalculé par le serveur
// (horaires, autres fermetures) au format du site.
const closureForm = document.querySelector('[data-closure-form]');
if (closureForm) {
    const preview = closureForm.querySelector('[data-preview]');
    const until = closureForm.querySelector('input[name=until]');
    const from = closureForm.querySelector('input[name=from]');
    const kindInput = closureForm.querySelector('[data-kind]');
    const fieldset = closureForm.querySelector('[data-slots-fieldset]');
    const slots = [...closureForm.querySelectorAll('[data-slot]')];
    const addSlot = closureForm.querySelector('[data-slot-add]');
    const track = closureForm.querySelector('[data-minitrack]');
    const reasonField = closureForm.querySelector('[data-reason-field]');
    const titles = JSON.parse(closureForm.dataset.titles);
    const submits = JSON.parse(closureForm.dataset.submits);
    const minutes = (v) => { const m = /^(\d{1,2}):(\d{2})$/.exec(v || ''); return m ? Number(m[1]) * 60 + Number(m[2]) : null; };
    const visible = () => slots.filter((s) => !s.hidden);
    const values = () => visible().map((s) => [s.querySelector('[data-slot-from]').value, s.querySelector('[data-slot-to]').value]);
    const drawTrack = () => {
        const ok = [];
        track.replaceChildren(...values().map(([a, b]) => {
            const o = minutes(a); let c = minutes(b); if (c === 0) c = 1440;
            if (o === null || c === null || c <= o) return null;
            const bad = c - o < 30 || ok.some(([po, pc]) => o < pc && po < c);
            ok.push([o, c]);
            const i = document.createElement('i');
            i.style.left = `${(o / 1440) * 100}%`; i.style.width = `${((c - o) / 1440) * 100}%`;
            if (bad) i.style.background = 'var(--ui-destructive)';
            return i;
        }).filter(Boolean));
    };
    const special = () => kindInput.value === 'special';
    const refresh = async () => {
        drawTrack();
        const params = new URLSearchParams({ type: special() ? 'special' : 'closed', du: from.value, au: until.value });
        if (special()) for (const [a, b] of values()) if (a && b) params.append('c[]', `${a}-${b}`);
        try {
            const response = await fetch(`${closureForm.dataset.previewUrl}?${params}`, { headers: { Accept: 'application/json' } });
            const { label } = await response.json();
            preview.innerHTML = label.replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[ch]))
                .replace('En congés', '<b>En congés</b>').replace('Horaires exceptionnels', '<b>Horaires exceptionnels</b>');
        } catch { /* l'aperçu n'est qu'une aide */ }
    };
    const updateSlotButtons = () => {
        const shown = visible();
        for (const s of shown) {
            const remove = s.querySelector('[data-slot-remove]');
            remove.hidden = false;
            if (shown.length === 1) remove.setAttribute('aria-disabled', 'true'); else remove.removeAttribute('aria-disabled');
        }
        addSlot.hidden = shown.length >= slots.length;
    };
    const setKind = (kind) => {
        kindInput.value = kind;
        for (const choice of closureForm.querySelectorAll('[data-kind-choice]')) choice.setAttribute('aria-pressed', String(choice.dataset.kindChoice === kind));
        closureForm.querySelector('[data-closure-title]').textContent = titles[kind];
        closureForm.querySelector('[data-closure-submit]').textContent = submits[kind];
        fieldset.hidden = kind !== 'special';
        fieldset.disabled = kind !== 'special';
        reasonField.hidden = kind === 'special' && reasonField.dataset.specialReason !== '1';
        if (kind === 'special' && visible().length === 0) { slots[0].hidden = false; }
        updateSlotButtons();
        refresh();
        closureForm.dispatchEvent(new Event('input', { bubbles: true }));
    };
    for (const choice of closureForm.querySelectorAll('[data-kind-choice]')) {
        choice.addEventListener('click', (event) => { event.preventDefault(); setKind(choice.dataset.kindChoice); });
    }
    addSlot.addEventListener('click', () => {
        const next = slots.find((s) => s.hidden);
        if (!next) return;
        const last = values().at(-1);
        const start = last && minutes(last[1]) !== null ? Math.min(23 * 60, minutes(last[1]) + 60) : 18 * 60;
        const hm = (m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
        next.querySelector('[data-slot-from]').value = hm(start);
        // Par défaut 18:00 – 22:00 ; après un créneau, 4 h plus tard (minuit au plus).
        next.querySelector('[data-slot-to]').value = hm(start + 240 >= 1440 ? 0 : start + 240);
        next.hidden = false;
        updateSlotButtons();
        next.querySelector('[data-slot-from]').focus();
        refresh();
    });
    fieldset.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-slot-remove]');
        if (!remove || remove.getAttribute('aria-disabled') === 'true') return;
        const slot = remove.closest('[data-slot]');
        slot.querySelectorAll('input').forEach((i) => { i.value = ''; });
        slot.hidden = true;
        slot.nextElementSibling?.matches('.ui-error') && slot.nextElementSibling.remove();
        updateSlotButtons();
        (visible().at(-1)?.querySelector('[data-slot-to]') ?? addSlot).focus();
        refresh();
    });
    fieldset.addEventListener('change', refresh);
    until.addEventListener('change', refresh);
    // Un seul jour : « au » suit « du » tant qu'il est vide ou avant.
    from.addEventListener('change', () => {
        if (!until.value || until.value < from.value) until.value = from.value;
        refresh();
    });
    if (special()) updateSlotButtons();
    drawTrack();
}

// Barre « Modifications non enregistrées » : visible sans JavaScript ; ici,
// cachée jusqu'au premier changement, avec confirmation avant de quitter. Un
// formulaire sans barre (tiroir des pizzas) garde la confirmation.
for (const form of document.querySelectorAll('[data-savebar], [data-savebar-light]')) {
    const bar = form.querySelector('[data-savebar-bar]');
    const snapshot = () => [...new FormData(form)].map(([k, v]) => `${k}=${v instanceof File ? `${v.name}:${v.size}` : v}`).join('&');
    const initial = snapshot();
    let dirty = false;
    let submitting = false;
    const update = () => {
        dirty = form.hasAttribute('data-dirty') || form.querySelector('[data-error]') !== null || snapshot() !== initial;
        if (bar) bar.hidden = !dirty;
    };
    update();
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    form.addEventListener('submit', () => { submitting = true; });
    window.addEventListener('beforeunload', (event) => {
        if (dirty && !submitting) event.preventDefault();
    });
    bar?.querySelector('a')?.addEventListener('click', () => { submitting = true; });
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

// Liste éditable (ingrédients, éléments d'un supplément) : ajouter, retirer,
// déplacer à la souris ou au doigt (poignée) ou au clavier (flèches haut et
// bas sur la poignée). Fonction, pour câbler aussi les listes ajoutées par
// le script (nouveau supplément).
const initItemlist = (list) => {
    const field = list.parentElement;
    const template = field.querySelector('[data-item-template]');
    const add = field.querySelector('[data-item-add]');
    const changed = () => list.closest('form')?.dispatchEvent(new Event('input', { bubbles: true }));
    const renumber = () => {
        [...list.children].forEach((li, i) => {
            const input = li.querySelector('input');
            const name = input.value.trim() || `la ligne ${i + 1}`;
            input.setAttribute('aria-label', `${list.dataset.label} ${i + 1}`);
            li.querySelector('[data-item-move]').setAttribute('aria-label', `Déplacer ${name} (flèches haut et bas)`);
            li.querySelector('[data-item-remove]').setAttribute('aria-label', `Retirer ${name}`);
        });
        // À la limite, « Ajouter » disparaît et l'aide le dit (« 15 éléments au plus »).
        const full = list.children.length >= Number(list.dataset.max);
        add.hidden = full;
        const help = field.querySelector('[data-item-max-help]');
        if (help) help.hidden = !full;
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
};
document.querySelectorAll('[data-itemlist]').forEach(initItemlist);

// Photo : réduite à 2000 px dans le navigateur avant l'envoi (une photo de
// téléphone passe alors toujours sous les plafonds de l'hébergement) ; le
// serveur la recadre et l'optimise ensuite. Glisser-déposer sur la zone ;
// « Recadrer » choisit la partie gardée (carré ou 4:3, data-photo-ratio).
const MAX_PHOTO_SIDE = 2000;
const UNSUPPORTED = 'Format non pris en charge. Exportez la photo en JPEG.';
const toJpeg = (canvas, name) => new Promise((resolve) => canvas.toBlob(
    (blob) => resolve(blob ? new File([blob], name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : null), 'image/jpeg', 0.9));
const shrink = async (file) => {
    let bitmap;
    try {
        bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch {
        // Le navigateur ne lit pas l'image : JPEG, PNG, WebP partent tels quels
        // (le serveur tranchera), le reste (HEIC…) n'a aucune chance.
        return ['image/jpeg', 'image/png', 'image/webp'].includes(file.type) ? file : null;
    }
    const scale = Math.min(1, MAX_PHOTO_SIDE / Math.max(bitmap.width, bitmap.height));
    if (scale === 1 && file.size <= 3 * 1024 * 1024 && ['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) return file;
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    return (await toJpeg(canvas, file.name)) ?? file;
};
const sizeLabel = (bytes) => bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1).replace('.', ',')} Mo` : `${Math.max(1, Math.round(bytes / 1024))} Ko`;
for (const input of document.querySelectorAll('[data-photo-input]')) {
    const form = input.form;
    const ratio = Number(input.dataset.photoRatio || '1');
    const shape = ratio === 1 ? 'en carré' : 'en 4:3';
    const zone = form.querySelector('[data-dropzone]');
    const title = form.querySelector('[data-dropzone-title]');
    const help = form.querySelector('[data-photo-help]');
    const submit = form.querySelector('[data-savebar-bar] button[type=submit]') ?? (form.id ? document.querySelector(`button[type=submit][form="${form.id}"]`) : null);
    const cropButtons = form.querySelectorAll('[data-crop-open]');
    const current = form.querySelector('[data-photo-img]');
    let busy = false;
    let source = null; // fichier choisi, avant recadrage
    const set = (file, label) => {
        const transfer = new DataTransfer();
        transfer.items.add(file);
        input.files = transfer.files;
        const url = URL.createObjectURL(file);
        for (const img of form.querySelectorAll('[data-photo-img]')) img.src = url;
        if (title) title.textContent = label;
        if (help) help.textContent = `${label} : elle sera ${ratio === 1 ? 'recadrée en carré' : 'recadrée en 4:3'} et optimisée à l’enregistrement.`;
        const remove = form.querySelector('[data-photo-remove]');
        if (remove) { remove.checked = false; remove.dispatchEvent(new Event('change', { bubbles: true })); }
        for (const b of cropButtons) b.hidden = false;
        form.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const use = async (file) => {
        if (!file || busy) return;
        busy = true;
        if (submit) submit.disabled = true;
        if (title) title.textContent = 'Optimisation de la photo…';
        const frame = current?.closest('.ui-photo-img');
        frame?.classList.add('is-processing');
        if (help) help.textContent = `Optimisation de la photo… ${file.name} · ${sizeLabel(file.size)}`;
        const ready = await shrink(file);
        frame?.classList.remove('is-processing');
        busy = false;
        if (submit) submit.disabled = false;
        if (ready === null) {
            input.value = '';
            if (title) title.textContent = UNSUPPORTED;
            if (help) help.textContent = UNSUPPORTED;
            return;
        }
        source = ready;
        set(ready, `${file.name} · ${sizeLabel(file.size)}`);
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
    // Recadrer : sur la photo choisie, sinon sur la photo en place.
    if (current) for (const b of cropButtons) b.hidden = false;
    for (const b of cropButtons) {
        b.addEventListener('click', async () => {
            let file = source;
            if (!file && current) {
                const blob = await (await fetch(current.src)).blob();
                file = new File([blob], 'photo.webp', { type: blob.type });
            }
            if (!file) return;
            const cropped = await openCrop(file, ratio, b);
            if (cropped) set(cropped, `Photo recadrée ${shape}`);
        });
    }
}

// Fenêtre de recadrage : image déplaçable (souris, doigt, flèches), zoom
// 100 à 300 % (curseur, + et −) sous un cadre fixe, et rotation par quart de
// tour (boutons « Tourner ») : l'image tournée est redessinée dans un canvas,
// recentrée et ajustée au cadre. « Appliquer » rend la partie cadrée en JPEG
// (2000 px au plus) : le serveur reçoit une image déjà tournée.
const cropLayer = document.querySelector('[data-crop]');
const openCrop = (file, ratio, opener) => new Promise((resolve) => {
    if (!cropLayer) { resolve(null); return; }
    const area = cropLayer.querySelector('[data-crop-area]');
    const img = cropLayer.querySelector('[data-crop-img]');
    const frame = cropLayer.querySelector('[data-crop-frame]');
    const zoom = cropLayer.querySelector('[data-crop-zoom]');
    const zoomLabel = cropLayer.querySelector('[data-crop-zoom-label]');
    const rotateButtons = cropLayer.querySelectorAll('[data-crop-rotate]');
    cropLayer.querySelector('[data-crop-rotate-group]').hidden = false;
    cropLayer.querySelector('[data-crop-desc]').textContent = ratio === 1
        ? 'Faites glisser l’image pour la centrer dans le carré. Elle sera affichée ainsi sur la carte.'
        : 'Faites glisser l’image pour la centrer dans le cadre. Elle sera affichée ainsi sur l’accueil du site.';
    area.style.aspectRatio = String(ratio);
    const url = URL.createObjectURL(file);
    let base = 1; let z = 1; let x = 0; let y = 0; let w = 0; let h = 0;
    let turn = 0; let shown = url; let opened = false; // quarts de tour, image affichée
    const original = new Image();
    original.src = url;
    const box = () => ({ area: area.getBoundingClientRect(), frame: frame.getBoundingClientRect() });
    const clamp = () => {
        const { area: a, frame: f } = box();
        const s = base * z;
        const fx = f.left - a.left; const fy = f.top - a.top;
        x = Math.min(fx, Math.max(fx + f.width - w * s, x));
        y = Math.min(fy, Math.max(fy + f.height - h * s, y));
    };
    const draw = () => { clamp(); img.style.transform = `translate(${x}px, ${y}px) scale(${base * z})`; zoomLabel.textContent = `${Math.round(z * 100)} %`; };
    const setZoom = (value) => {
        const { area: a, frame: f } = box();
        const cx = f.left - a.left + f.width / 2; const cy = f.top - a.top + f.height / 2;
        const before = base * z;
        z = Math.min(3, Math.max(1, value));
        const after = base * z;
        x = cx - (cx - x) * after / before; y = cy - (cy - y) * after / before;
        zoom.value = String(Math.round(z * 100));
        draw();
    };
    const onKey = (event) => {
        const step = event.shiftKey ? 40 : 10;
        const moves = { ArrowLeft: [step, 0], ArrowRight: [-step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] };
        if (moves[event.key] && document.activeElement === area) { event.preventDefault(); x += moves[event.key][0]; y += moves[event.key][1]; draw(); }
        else if (event.key === '+' || event.key === '=') { event.preventDefault(); setZoom(z + 0.1); }
        else if (event.key === '-') { event.preventDefault(); setZoom(z - 0.1); }
        else if (event.key.toLowerCase() === 'r' && !event.ctrlKey && !event.metaKey && !event.altKey) { event.preventDefault(); rotate(event.shiftKey ? -1 : 1); }
        else if (event.key === 'Escape') { event.preventDefault(); done(null); }
    };
    let drag = null;
    const down = (event) => { drag = { px: event.clientX, py: event.clientY, x, y }; area.setPointerCapture(event.pointerId); };
    const move = (event) => { if (!drag) return; x = drag.x + event.clientX - drag.px; y = drag.y + event.clientY - drag.py; draw(); };
    const up = () => { drag = null; };
    const onZoom = () => setZoom(Number(zoom.value) / 100);
    // Quart de tour : l'original est redessiné tourné (sans perte, en PNG),
    // puis img.onload recentre et ajuste l'image au cadre (format inchangé).
    let rotating = false;
    const live = cropLayer.querySelector('[data-crop-live]');
    const rotate = async (step) => {
        if (rotating) return;
        rotating = true;
        try {
            turn = (turn + step + 4) % 4;
            await original.decode();
            let next = url;
            if (turn) {
                const ow = original.naturalWidth; const oh = original.naturalHeight;
                const canvas = document.createElement('canvas');
                canvas.width = turn % 2 ? oh : ow; canvas.height = turn % 2 ? ow : oh;
                const ctx = canvas.getContext('2d');
                ctx.translate(canvas.width / 2, canvas.height / 2);
                ctx.rotate((turn * Math.PI) / 2);
                ctx.drawImage(original, -ow / 2, -oh / 2);
                const blob = await new Promise((r) => canvas.toBlob(r, 'image/png'));
                next = URL.createObjectURL(blob);
            }
            if (shown !== url) URL.revokeObjectURL(shown);
            shown = next;
            await new Promise((r) => { img.addEventListener('load', r, { once: true }); img.src = next; });
            live.textContent = `Photo tournée à ${turn * 90}°`;
        } finally { rotating = false; }
    };
    const onRotate = (event) => rotate(Number(event.currentTarget.dataset.cropRotate));
    const apply = async () => {
        const { area: a, frame: f } = box();
        const s = base * z;
        const sx = (f.left - a.left - x) / s; const sy = (f.top - a.top - y) / s;
        const sw = f.width / s; const sh = f.height / s;
        const out = Math.min(MAX_PHOTO_SIDE, Math.round(sw));
        const canvas = document.createElement('canvas');
        canvas.width = out; canvas.height = Math.round(out / ratio);
        canvas.getContext('2d').drawImage(img, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);
        done(await toJpeg(canvas, file.name || 'photo'));
    };
    const cancelBtn = cropLayer.querySelector('[data-crop-cancel]');
    const applyBtn = cropLayer.querySelector('[data-crop-apply]');
    const onCancel = () => done(null);
    const done = (result) => {
        cropLayer.hidden = true;
        document.removeEventListener('keydown', onKey, true);
        area.removeEventListener('pointerdown', down); area.removeEventListener('pointermove', move);
        area.removeEventListener('pointerup', up); area.removeEventListener('pointercancel', up);
        zoom.removeEventListener('input', onZoom);
        cancelBtn.removeEventListener('click', onCancel); applyBtn.removeEventListener('click', apply);
        for (const b of rotateButtons) b.removeEventListener('click', onRotate);
        live.textContent = '';
        if (shown !== url) URL.revokeObjectURL(shown);
        URL.revokeObjectURL(url);
        opener?.focus();
        resolve(result);
    };
    img.onload = () => {
        cropLayer.hidden = false;
        w = img.naturalWidth; h = img.naturalHeight;
        const { area: a, frame: f } = box();
        base = Math.max(f.width / w, f.height / h);
        z = 1; zoom.value = '100';
        x = f.left - a.left + (f.width - w * base) / 2; y = f.top - a.top + (f.height - h * base) / 2;
        draw();
        if (!opened) { opened = true; area.focus(); } // après une rotation, le focus reste sur le bouton
    };
    img.src = url;
    document.addEventListener('keydown', onKey, true);
    area.addEventListener('pointerdown', down); area.addEventListener('pointermove', move);
    area.addEventListener('pointerup', up); area.addEventListener('pointercancel', up);
    zoom.addEventListener('input', onZoom);
    cancelBtn.addEventListener('click', onCancel); applyBtn.addEventListener('click', apply);
    for (const b of rotateButtons) b.addEventListener('click', onRotate);
});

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

// Toast créé par le script (interrupteur, tri) ; « Annuler » facultatif.
const toast = (text, undo = null) => {
    const template = document.querySelector('[data-toast-template]');
    if (!template) return;
    document.querySelectorAll('[data-toast]').forEach((t) => t.remove());
    const el = template.content.firstElementChild.cloneNode(true);
    el.querySelector('[data-toast-text]').textContent = text;
    const button = el.querySelector('[data-toast-undo]');
    if (undo) { button.hidden = false; button.addEventListener('click', () => { el.remove(); undo(); }); }
    (document.querySelector('[data-app]') ?? document.body).append(el);
    setTimeout(() => el.remove(), undo ? 5000 : 3000);
};

// Pizzas : recherche (nom et ingrédients, sans accents ni casse) et filtre
// Toutes / En ligne / Masquées, en direct ; sans JavaScript, formulaire GET.
const normalize = (text) => text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
const pizzaLists = document.querySelector('[data-pizza-lists]');
const pizzaFilter = document.querySelector('[data-pizza-filter]');
if (pizzaLists && pizzaFilter) {
    const query = pizzaFilter.querySelector('[data-filter-query]');
    const buttons = [...pizzaFilter.querySelectorAll('[data-filter]')];
    let filter = buttons.find((b) => b.getAttribute('aria-pressed') === 'true')?.dataset.filter ?? 'toutes';
    const empty = pizzaLists.querySelector('[data-filter-empty]');
    const emptyTitle = pizzaLists.querySelector('[data-filter-empty-title]');
    const apply = () => {
        const needle = normalize(query.value);
        let visible = 0;
        for (const section of pizzaLists.querySelectorAll('[data-section]')) {
            let shown = 0;
            for (const row of section.querySelectorAll('[data-row]')) {
                const on = row.dataset.active === '1';
                row.hidden = (needle !== '' && !row.dataset.search.includes(needle)) || (filter === 'en-ligne' && !on) || (filter === 'masquees' && on);
                if (!row.hidden) shown += 1;
            }
            section.hidden = shown === 0;
            visible += shown;
        }
        const total = pizzaLists.querySelectorAll('[data-row]').length;
        empty.hidden = visible > 0 || total === 0;
        emptyTitle.textContent = query.value.trim() ? `Aucune pizza ne correspond à « ${query.value.trim()} »` : 'Aucune pizza dans ce filtre';
        const url = new URL(window.location.href);
        url.searchParams.delete('q'); url.searchParams.delete('filtre');
        if (query.value.trim()) url.searchParams.set('q', query.value.trim());
        if (filter !== 'toutes') url.searchParams.set('filtre', filter);
        history.replaceState(null, '', url);
    };
    const counts = () => {
        const rows = [...pizzaLists.querySelectorAll('[data-row]')];
        const on = rows.filter((r) => r.dataset.active === '1').length;
        const values = { toutes: rows.length, 'en-ligne': on, masquees: rows.length - on };
        for (const [key, n] of Object.entries(values)) pizzaFilter.querySelector(`[data-count="${key}"]`).textContent = String(n);
    };
    pizzaFilter.addEventListener('submit', (event) => event.preventDefault());
    query.addEventListener('input', apply);
    for (const b of buttons) {
        b.addEventListener('click', (event) => {
            event.preventDefault();
            filter = b.dataset.filter;
            for (const other of buttons) other.setAttribute('aria-pressed', String(other === b));
            apply();
        });
    }
    pizzaLists.querySelector('[data-filter-clear]')?.addEventListener('click', (event) => {
        event.preventDefault();
        query.value = '';
        filter = 'toutes';
        for (const other of buttons) other.setAttribute('aria-pressed', String(other.dataset.filter === 'toutes'));
        apply();
        query.focus();
    });

    // Interrupteur « en ligne » : enregistré tout de suite, « Annuler » 5 s.
    const setActive = async (form, active) => {
        const row = form.closest('[data-row]');
        const button = form.querySelector('[role=switch]');
        const data = new FormData(form);
        data.set('active', active ? '1' : '0');
        try {
            const response = await fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
            const result = await response.json();
            if (!response.ok) { toast(result.error ?? 'Enregistrement impossible : rechargez la page.'); return; }
            row.dataset.active = active ? '1' : '0';
            row.classList.toggle('is-off', !active);
            button.setAttribute('aria-checked', String(active));
            form.querySelector('input[name=active]').value = active ? '0' : '1';
            counts();
            apply();
            return result.message;
        } catch {
            toast('Connexion impossible : la pizza n’a pas changé.');
        }
        return null;
    };
    pizzaLists.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-toggle-form]');
        if (!form) return;
        event.preventDefault();
        const active = form.querySelector('input[name=active]').value === '1';
        const message = await setActive(form, active);
        if (message) toast(message, () => setActive(form, !active).then((m) => m && toast(m)));
    });

    // Réordonner dans une catégorie : poignée à la souris ou au doigt ; au
    // clavier, Espace pour saisir, flèches, Espace pour poser, Échap annule.
    const live = document.querySelector('[data-reorder-live]');
    const save = async (body) => {
        const rows = [...body.querySelectorAll('[data-row]')];
        const data = new FormData();
        data.set('_token', pizzaLists.dataset.token);
        data.set('section', body.closest('[data-section]').dataset.section);
        for (const r of rows) data.append('ids[]', r.dataset.row);
        try {
            const response = await fetch(pizzaLists.dataset.reorderUrl, { method: 'POST', body: data, headers: { Accept: 'application/json' } });
            const result = await response.json();
            toast(response.ok ? result.message : result.error);
        } catch {
            toast('Connexion impossible : l’ordre n’est pas enregistré.');
        }
    };
    const announce = (row) => {
        const rows = [...row.parentElement.querySelectorAll('[data-row]')];
        live.textContent = `${row.dataset.name} déplacée en position ${rows.indexOf(row) + 1} sur ${rows.length}`;
    };
    let grabbed = null; let origin = null; let originNext = null;
    pizzaLists.addEventListener('keydown', (event) => {
        const handle = event.target.closest('[data-row-move]');
        if (!handle) return;
        const row = handle.closest('[data-row]');
        if (event.key === ' ' || event.key === 'Enter') {
            event.preventDefault();
            if (grabbed === row) {
                row.classList.remove('is-grabbed'); grabbed = null;
                live.textContent = `${row.dataset.name} posée.`;
                if (origin !== [...row.parentElement.children].indexOf(row)) save(row.parentElement);
            } else {
                grabbed = row; origin = [...row.parentElement.children].indexOf(row); originNext = row.nextElementSibling;
                row.classList.add('is-grabbed');
                live.textContent = `${row.dataset.name} saisie. Flèches pour déplacer, Espace pour poser, Échap pour annuler.`;
            }
        } else if (grabbed === row && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
            event.preventDefault();
            const sibling = event.key === 'ArrowUp' ? row.previousElementSibling : row.nextElementSibling;
            if (sibling) { event.key === 'ArrowUp' ? sibling.before(row) : sibling.after(row); }
            handle.focus();
            announce(row);
        } else if (grabbed === row && event.key === 'Escape') {
            event.preventDefault(); event.stopPropagation();
            row.parentElement.insertBefore(row, originNext);
            row.classList.remove('is-grabbed'); grabbed = null;
            handle.focus();
            live.textContent = 'Déplacement annulé.';
        }
    });
    let dragged = null; let start = 0;
    pizzaLists.addEventListener('pointerdown', (event) => {
        const handle = event.target.closest('[data-row-move]');
        if (!handle) return;
        dragged = handle.closest('[data-row]');
        start = [...dragged.parentElement.children].indexOf(dragged);
        dragged.classList.add('is-dragging');
        handle.setPointerCapture(event.pointerId);
    });
    pizzaLists.addEventListener('pointermove', (event) => {
        if (!dragged) return;
        const over = document.elementFromPoint(event.clientX, event.clientY)?.closest('[data-row]');
        if (!over || over === dragged || over.parentElement !== dragged.parentElement) return;
        const r = over.getBoundingClientRect();
        if (event.clientY < r.top + r.height / 2) over.before(dragged); else over.after(dragged);
    });
    const drop = () => {
        if (!dragged) return;
        dragged.classList.remove('is-dragging');
        if (start !== [...dragged.parentElement.children].indexOf(dragged)) { announce(dragged); save(dragged.parentElement); }
        dragged = null;
    };
    pizzaLists.addEventListener('pointerup', drop);
    pizzaLists.addEventListener('pointercancel', drop);

    // Mode « Réordonner » (pensé pour le téléphone, où la poignée est
    // masquée) : flèches Monter / Descendre de 44 px, enregistrées aussitôt ;
    // interrupteurs et fiches inactifs ; toute la carte, sans filtre.
    // Sans JavaScript : ?mode=reordonner et un petit formulaire par flèche.
    const toolbar = pizzaFilter;
    const bar = document.querySelector('[data-reorder-bar]');
    const startLink = toolbar.querySelector('[data-reorder-start]');
    const edges = (body) => {
        const rows = [...body.querySelectorAll('[data-row]')];
        const mark = (button, disabled) => { if (disabled) button?.setAttribute('aria-disabled', 'true'); else button?.removeAttribute('aria-disabled'); };
        rows.forEach((r, i) => {
            mark(r.querySelector('[data-move="haut"]'), i === 0);
            mark(r.querySelector('[data-move="bas"]'), i === rows.length - 1);
        });
    };
    const setMode = (on, focus = true) => {
        pizzaLists.classList.toggle('is-reordering', on);
        toolbar.hidden = on;
        bar.hidden = !on;
        // En mode tri, rien d'autre que la carte (comme la référence du designer).
        for (const el of document.querySelectorAll('[data-reorder-hide]')) el.hidden = on;
        if (on) {
            query.value = '';
            filter = 'toutes';
            for (const b of buttons) b.setAttribute('aria-pressed', String(b.dataset.filter === 'toutes'));
            apply();
        }
        const url = new URL(window.location.href);
        if (on) url.searchParams.set('mode', 'reordonner'); else url.searchParams.delete('mode');
        history.replaceState(null, '', url);
        if (focus) (on ? bar.querySelector('[data-reorder-end]') : startLink).focus();
    };
    startLink.addEventListener('click', (event) => { event.preventDefault(); setMode(true); });
    bar.querySelector('[data-reorder-end]').addEventListener('click', (event) => { event.preventDefault(); setMode(false); });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && pizzaLists.classList.contains('is-reordering') && !grabbed) setMode(false);
    });
    pizzaLists.addEventListener('submit', async (event) => {
        const form = event.target.closest('[data-move-form]');
        if (!form) return;
        event.preventDefault();
        const button = form.querySelector('[data-move]');
        if (button.getAttribute('aria-disabled') === 'true') return;
        const row = form.closest('[data-row]');
        const dir = button.dataset.move;
        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
            const result = await response.json();
            if (!response.ok) { toast(result.error ?? 'Enregistrement impossible : rechargez la page.'); return; }
            const sibling = dir === 'haut' ? row.previousElementSibling : row.nextElementSibling;
            if (sibling) { dir === 'haut' ? sibling.before(row) : sibling.after(row); }
            edges(row.parentElement);
            row.classList.remove('is-moved');
            void row.offsetWidth;
            row.classList.add('is-moved');
            setTimeout(() => row.classList.remove('is-moved'), 1200);
            live.textContent = result.message;
            row.querySelector(`[data-move="${dir}"]`).focus();
        } catch {
            toast('Connexion impossible : l’ordre n’est pas enregistré.');
        }
    });
    // Glisser par la poignée, dans le mode comme hors du mode : flèches à jour.
    pizzaLists.addEventListener('pointerup', () => pizzaLists.querySelectorAll('[data-rows]').forEach(edges));
    pizzaLists.addEventListener('keyup', (event) => { if (event.key === ' ' || event.key === 'Enter') pizzaLists.querySelectorAll('[data-rows]').forEach(edges); });

    // Retour du tiroir (#pizza-12) : le focus revient sur la ligne.
    const back = /^#pizza-\d+$/.test(window.location.hash) && !document.querySelector('[data-dialog]')
        ? document.querySelector(`${window.location.hash} .ui-row-main`) : null;
    back?.focus();
}

// Horaires (CNT-03) : frise par-dessus les champs d'heure, qui restent la
// source de vérité (envoyés tels quels, et seuls sans JavaScript).
// Souris ou doigt : glisser un créneau, étirer ses bords, cliquer dans le
// vide pour en ajouter un ; aimant au quart d'heure. Clavier : flèches
// (déplacer), Maj + flèches (fin), Alt + Maj + flèches (début), Suppr,
// Entrée (champs d'heure). Récapitulatif recalculé par le serveur.
const hoursForm = document.querySelector('[data-hours-form]');
if (hoursForm) {
    const DAY = 1440; const STEP = 15; const MIN = 30;
    const maxSlots = Number(hoursForm.dataset.maxSlots || 4);
    const live = document.querySelector('[data-hours-live]');
    const hm = (m) => `${String(Math.floor((m % DAY) / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
    const parse = (v) => { const m = /^(\d{1,2}):(\d{2})$/.exec(v || ''); return m ? Number(m[1]) * 60 + Number(m[2]) : null; };
    const snap = (m) => Math.round(m / STEP) * STEP;
    const duration = (a, b) => `${String((b - a) / 60).replace('.', ',')} h`;
    let selected = null; // { row, index }

    const slotsOf = (row) => [...row.querySelectorAll('[data-slot]')].map((edit) => {
        const from = parse(edit.querySelector('[data-from]').value);
        let to = parse(edit.querySelector('[data-to]').value);
        if (to === 0) to = DAY;
        return from === null || to === null ? null : { from, to };
    });
    const write = (row, slots) => {
        const kept = slots.filter(Boolean).sort((a, b) => a.from - b.from);
        row.querySelectorAll('[data-slot]').forEach((edit, i) => {
            edit.querySelector('[data-from]').value = kept[i] ? hm(kept[i].from) : '';
            edit.querySelector('[data-to]').value = kept[i] ? hm(kept[i].to) : '';
        });
        return kept;
    };
    const overlaps = (slots, i) => slots.some((o, j) => o && j !== i && slots[i] && slots[i].from < o.to && o.from < slots[i].to);
    const render = (row, tip = false) => {
        const open = row.querySelector('[data-day-open]').checked;
        const track = row.querySelector('[data-track]');
        const slots = slotsOf(row);
        const label = row.dataset.label;
        track.classList.toggle('is-closed', !open);
        track.classList.toggle('is-full', slots.filter(Boolean).length >= maxSlots);
        track.replaceChildren();
        if (open) {
            slots.forEach((slot, i) => {
                if (!slot || slot.to <= slot.from) return;
                const b = document.createElement('span');
                const active = selected && selected.row === row && selected.index === i;
                const invalid = overlaps(slots, i) || (row.dataset.invalidSlot === String(i));
                b.className = `hx-block${active ? ' is-active' : ''}${invalid ? ' is-error' : ''}`;
                if (invalid) { b.setAttribute('aria-invalid', 'true'); if (row.querySelector('.ui-error')) b.setAttribute('aria-describedby', row.querySelector('.ui-error').id); }
                b.setAttribute('role', 'slider');
                b.tabIndex = 0;
                b.dataset.index = String(i);
                b.setAttribute('aria-label', `${label}, créneau ${i + 1} : ${hm(slot.from)} à ${hm(slot.to)}`);
                b.setAttribute('aria-valuemin', '0'); b.setAttribute('aria-valuemax', String(DAY));
                b.setAttribute('aria-valuenow', String(slot.from));
                b.setAttribute('aria-valuetext', `${hm(slot.from)} à ${hm(slot.to)}`);
                b.style.left = `${(slot.from / DAY) * 100}%`;
                b.style.width = `${((slot.to - slot.from) / DAY) * 100}%`;
                // Étiquette masquée par le design system sous 74 px (@container) ;
                // l'heure reste au survol et dans l'aria-label.
                const text = document.createElement('span');
                text.className = 'hx-block-label';
                text.textContent = `${hm(slot.from)}–${hm(slot.to)}`;
                b.title = text.textContent;
                b.append(text);
                for (const side of ['start', 'end']) { const g = document.createElement('span'); g.className = `hx-grip hx-grip--${side}`; g.dataset.grip = side; b.append(g); }
                if (active && tip) {
                    const t = document.createElement('span');
                    t.className = 'hx-tip'; t.style.left = '50%';
                    t.textContent = `${hm(slot.from)} → ${hm(slot.to)} · ${duration(slot.from, slot.to)}`;
                    b.append(t);
                }
                track.append(b);
            });
        }
        // Champs d'heure : seulement ceux du créneau sélectionné.
        row.querySelectorAll('[data-slot]').forEach((edit, i) => {
            edit.hidden = !(open && selected && selected.row === row && selected.index === i);
            edit.querySelector('[data-slot-remove]').hidden = false;
        });
    };
    const changed = (row, message) => {
        delete row.dataset.invalidSlot; // l'erreur du serveur porte sur l'ancienne saisie
        hoursForm.dispatchEvent(new Event('input', { bubbles: true }));
        if (message) live.textContent = message;
        refreshRecap();
    };
    let recapTimer = null;
    const refreshRecap = () => {
        clearTimeout(recapTimer);
        recapTimer = setTimeout(async () => {
            try {
                const response = await fetch(hoursForm.dataset.previewUrl, { method: 'POST', body: new FormData(hoursForm), headers: { Accept: 'application/json' } });
                const { html } = await response.json();
                if (html) hoursForm.querySelector('[data-recap]').innerHTML = html;
            } catch { /* le récapitulatif n'est qu'une aide */ }
        }, 300);
    };
    const focusBlock = (row, index) => row.querySelector(`.hx-block[data-index="${index}"]`)?.focus();
    const select = (row, index, tip = false) => {
        const previous = selected?.row;
        selected = index === null ? null : { row, index };
        if (previous && previous !== row) render(previous);
        render(row, tip);
    };
    // Met à jour un créneau (aimant, bornes, durée minimale) ; renvoie son nouvel index.
    const update = (row, index, from, to) => {
        const slots = slotsOf(row);
        const len = to - from;
        from = Math.max(0, Math.min(DAY - MIN, snap(from)));
        to = Math.max(from + MIN, Math.min(DAY, snap(to)));
        if (len === to - from) { /* déplacement : la durée reste */ }
        slots[index] = { from, to };
        const target = slots[index];
        const kept = write(row, slots);
        return kept.indexOf(kept.find((s) => s.from === target.from && s.to === target.to));
    };

    const serverActive = hoursForm.querySelector('.hx-block.is-active');
    const initialActive = serverActive ? { row: serverActive.closest('[data-day]'), index: [...serverActive.parentElement.querySelectorAll('.hx-block')].indexOf(serverActive) } : null;
    for (const row of hoursForm.querySelectorAll('[data-day]')) {
        const track = row.querySelector('[data-track]');
        render(row);
        row.querySelector('[data-day-open]').addEventListener('change', (event) => {
            if (event.target.checked && !slotsOf(row).some(Boolean)) write(row, [{ from: 18 * 60, to: 22 * 60 }]);
            selected = null;
            render(row);
            changed(row, `${row.dataset.label} : ${event.target.checked ? 'ouvert' : 'fermé'}.`);
        });
        for (const input of row.querySelectorAll('[data-from], [data-to]')) {
            input.addEventListener('change', () => { render(row); changed(row); });
        }
        row.addEventListener('click', (event) => {
            const remove = event.target.closest('[data-slot-remove]');
            if (!remove) return;
            const index = Number(remove.closest('[data-slot]').dataset.slot);
            const slots = slotsOf(row); slots[index] = null; write(row, slots);
            selected = null; render(row);
            row.querySelector('[data-day-open]').focus();
            changed(row, `${row.dataset.label} : créneau retiré.`);
        });

        // Souris : glisser ou étirer tout de suite. Doigt : la page défile
        // normalement (touch-action: pan-y) ; un toucher sélectionne le
        // créneau ; un appui long (300 ms sans bouger) le saisit, il se
        // soulève et vibre, puis suit le doigt. Ajouter un créneau : un clic
        // ou un toucher dans le vide (jamais au début d'un défilement).
        const LONG_PRESS = 300;
        let gesture = null;
        let pending = null;
        const begin = (index, mode, x, touch) => {
            const slot = slotsOf(row)[index];
            gesture = { index, mode, x, from: slot.from, to: slot.to, width: track.getBoundingClientRect().width, moved: false, touch };
            select(row, index, true);
            row.querySelector(`.hx-block[data-index="${index}"]`)?.classList.add('is-dragging');
        };
        track.addEventListener('click', (event) => {
            if (event.target.closest('.hx-block') || !row.querySelector('[data-day-open]').checked) return;
            const slots = slotsOf(row);
            if (slots.filter(Boolean).length >= maxSlots) return;
            const rect = track.getBoundingClientRect();
            const at = ((event.clientX - rect.left) / rect.width) * DAY;
            const from = Math.max(0, Math.min(DAY - 60, snap(at - 30)));
            slots[slots.findIndex((s) => s === null)] = { from, to: from + 60 };
            const kept = write(row, slots);
            select(row, kept.findIndex((s) => s.from === from), true);
            focusBlock(row, selected.index);
            changed(row, `${row.dataset.label} : créneau ajouté, ${hm(from)} à ${hm(from + 60)}.`);
        });
        track.addEventListener('pointerdown', (event) => {
            const block = event.target.closest('.hx-block');
            if (!block || !row.querySelector('[data-day-open]').checked) return;
            const index = Number(block.dataset.index);
            const mode = event.target.dataset.grip ?? 'move';
            if (event.pointerType !== 'touch') {
                event.preventDefault();
                track.setPointerCapture(event.pointerId);
                begin(index, mode, event.clientX, false);
                return;
            }
            const { pointerId, clientX, clientY } = event;
            pending = {
                index, x: clientX, y: clientY,
                timer: setTimeout(() => {
                    pending = null;
                    try { track.setPointerCapture(pointerId); } catch { /* doigt déjà levé */ }
                    begin(index, mode, clientX, true);
                    if (navigator.vibrate) navigator.vibrate(15);
                    live.textContent = `${row.dataset.label}, créneau ${index + 1} saisi : glissez pour le déplacer.`;
                }, LONG_PRESS),
            };
        });
        // Créneau saisi au doigt : la page ne défile plus jusqu'au lâcher.
        track.addEventListener('touchmove', (event) => { if (gesture?.touch) event.preventDefault(); }, { passive: false });
        track.addEventListener('pointermove', (event) => {
            if (pending && Math.hypot(event.clientX - pending.x, event.clientY - pending.y) > 8) {
                clearTimeout(pending.timer); // le doigt bouge : c'est un défilement
                pending = null;
            }
            if (!gesture) return;
            const delta = ((event.clientX - gesture.x) / gesture.width) * DAY;
            if (Math.abs(delta) < 3) return;
            gesture.moved = true;
            let { from, to } = gesture;
            if (gesture.mode === 'move') {
                const len = to - from;
                from = Math.max(0, Math.min(DAY - len, snap(from + delta)));
                to = from + len;
            } else if (gesture.mode === 'start') {
                from = Math.min(to - MIN, Math.max(0, snap(from + delta)));
            } else {
                to = Math.max(from + MIN, Math.min(DAY, snap(to + delta)));
            }
            gesture.index = update(row, gesture.index, from, to);
            selected = { row, index: gesture.index };
            render(row, true);
            row.querySelector(`.hx-block[data-index="${gesture.index}"]`)?.classList.add('is-dragging');
        });
        const end = (event) => {
            if (pending) {
                // Toucher bref : sélection, champs d'heure disponibles.
                clearTimeout(pending.timer);
                const { index } = pending;
                pending = null;
                if (event.type === 'pointerup') { select(row, index); focusBlock(row, index); }
                return;
            }
            if (!gesture) return;
            const { index, moved } = gesture;
            gesture = null;
            render(row, false);
            focusBlock(row, index);
            if (moved) { const s = slotsOf(row)[index]; changed(row, `${row.dataset.label}, créneau ${index + 1} : ${hm(s.from)} à ${hm(s.to)}.`); }
        };
        track.addEventListener('pointerup', end);
        track.addEventListener('pointercancel', end);

        // Clavier.
        track.addEventListener('keydown', (event) => {
            const block = event.target.closest('.hx-block');
            if (!block) return;
            const index = Number(block.dataset.index);
            const slot = slotsOf(row)[index];
            const sign = { ArrowLeft: -1, ArrowRight: 1, ArrowDown: -1, ArrowUp: 1 }[event.key];
            if (sign) {
                event.preventDefault();
                let { from, to } = slot;
                if (event.shiftKey && event.altKey) from = Math.min(to - MIN, Math.max(0, from + sign * STEP));
                else if (event.shiftKey) to = Math.max(from + MIN, Math.min(DAY, to + sign * STEP));
                else { const len = to - from; from = Math.max(0, Math.min(DAY - len, from + sign * STEP)); to = from + len; }
                const next = update(row, index, from, to);
                select(row, next, true);
                focusBlock(row, next);
                changed(row, `${hm(from)} à ${hm(to)}`);
            } else if (event.key === 'Delete' || event.key === 'Backspace') {
                event.preventDefault();
                const slots = slotsOf(row); slots[index] = null; write(row, slots);
                selected = null; render(row);
                row.querySelector('[data-day-open]').focus();
                changed(row, `${row.dataset.label} : créneau retiré.`);
            } else if (event.key === 'Enter') {
                event.preventDefault();
                select(row, index);
                row.querySelector(`[data-slot="${index}"] [data-from]`)?.focus();
            }
        });
        track.addEventListener('focusin', (event) => {
            const block = event.target.closest('.hx-block');
            if (block && !(selected && selected.row === row && selected.index === Number(block.dataset.index))) {
                select(row, Number(block.dataset.index));
                focusBlock(row, Number(block.dataset.index));
            }
        });

        // « Appliquer à… » (et ajout d'un créneau au clavier).
        const menu = row.querySelector('[data-day-menu]');
        menu.addEventListener('click', () => {
            const existing = row.querySelector('[data-pop]');
            if (existing) { existing.remove(); menu.setAttribute('aria-expanded', 'false'); return; }
            hoursForm.querySelectorAll('[data-pop]').forEach((p) => p.remove());
            const pop = document.querySelector('[data-pop-template]').content.firstElementChild.cloneNode(true);
            const title = `Appliquer les horaires du ${row.dataset.label.toLowerCase()} à…`;
            pop.querySelector('[data-pop-title]').textContent = title;
            pop.setAttribute('aria-label', title);
            pop.style.right = '12px'; pop.style.top = '52px';
            const days = pop.querySelector('[data-pop-days]');
            for (const other of hoursForm.querySelectorAll('[data-day]')) {
                if (other === row) continue;
                const l = document.createElement('label'); l.className = 'ui-check';
                l.innerHTML = '<input type="checkbox"><span class="ui-check-title ui-check-title--regular"></span>';
                l.querySelector('input').value = other.dataset.day;
                l.querySelector('span').textContent = other.dataset.label;
                days.append(l);
            }
            if (slotsOf(row).filter(Boolean).length < maxSlots && row.querySelector('[data-day-open]').checked) {
                const add = document.createElement('button');
                add.type = 'button'; add.className = 'ui-btn ui-btn--ghost ui-btn--sm';
                add.textContent = 'Ajouter un créneau à ce jour';
                add.addEventListener('click', () => {
                    const slots = slotsOf(row);
                    const last = slots.filter(Boolean).reduce((m, s) => Math.max(m, s.to), 0);
                    const from = Math.min(DAY - 60, last === 0 ? 18 * 60 : last + 60);
                    slots[slots.findIndex((s) => s === null)] = { from, to: from + 60 };
                    const kept = write(row, slots);
                    pop.remove(); menu.setAttribute('aria-expanded', 'false');
                    select(row, kept.findIndex((s) => s.from === from));
                    row.querySelector(`[data-slot="${selected.index}"] [data-from]`)?.focus();
                    changed(row, `${row.dataset.label} : créneau ajouté.`);
                });
                pop.insertBefore(add, pop.querySelector('.hx-pop-actions'));
            }
            const close = () => { pop.remove(); menu.setAttribute('aria-expanded', 'false'); menu.focus(); };
            pop.querySelector('[data-pop-cancel]').addEventListener('click', close);
            pop.addEventListener('keydown', (event) => { if (event.key === 'Escape') { event.stopPropagation(); close(); } });
            pop.querySelector('[data-pop-apply]').addEventListener('click', () => {
                const open = row.querySelector('[data-day-open]').checked;
                const source = slotsOf(row);
                const targets = [...days.querySelectorAll('input:checked')].map((i) => hoursForm.querySelector(`[data-day="${i.value}"]`));
                for (const target of targets) {
                    target.querySelector('[data-day-open]').checked = open;
                    write(target, source.map((s) => s && { ...s }));
                    render(target);
                }
                close();
                changed(row, targets.length ? `Horaires du ${row.dataset.label.toLowerCase()} appliqués à ${targets.map((t) => t.dataset.label.toLowerCase()).join(', ')}.` : '');
            });
            row.append(pop);
            menu.setAttribute('aria-expanded', 'true');
            pop.querySelector('input, button')?.focus();
        });
    }
    // Un clic ailleurs désélectionne.
    document.addEventListener('pointerdown', (event) => {
        if (selected && !event.target.closest('[data-day]')) { const row = selected.row; selected = null; render(row); }
    });
    // Recette : état « créneau sélectionné » demandé par le serveur.
    if (initialActive) select(initialActive.row, initialActive.index, true);

    // Note sous les horaires : compteur, gras, aperçu, interrupteur.
    const note = hoursForm.querySelector('[data-note]');
    const noteActive = hoursForm.querySelector('#note-active');
    const max = 300;
    const gras = (text) => text.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c])).replace(/\*\*([^*]+?)\*\*/g, '<strong>$1</strong>');
    const refreshNote = () => {
        const length = note.value.trim().length;
        const count = hoursForm.querySelector('[data-note-count]');
        count.textContent = `${length}/${max}`;
        count.classList.toggle('is-over', length > max);
        const error = hoursForm.querySelector('[data-note-error]');
        error.hidden = length <= max;
        if (length > max) hoursForm.querySelector('[data-note-error-text]').textContent = `Texte trop long : ${length} caractères pour ${max} au plus. Raccourcissez-le de ${length - max} caractères.`;
        note.toggleAttribute('aria-invalid', length > max);
        // Trop long : l'aperçu garde la dernière version valide.
        if (length <= max) hoursForm.querySelector('[data-note-preview-text]').innerHTML = gras(note.value.trim());
        hoursForm.querySelector('[data-note-preview]').hidden = !noteActive.checked;
        hoursForm.querySelector('[data-note-hidden]').hidden = noteActive.checked;
        hoursForm.querySelector('[data-note-help]').textContent = noteActive.checked ? 'Affichée sur le site, sous les horaires.' : 'Masquée : le texte reste enregistré ici.';
    };
    note.addEventListener('input', refreshNote);
    noteActive.addEventListener('change', refreshNote);
    hoursForm.querySelector('[data-bold]').addEventListener('click', () => {
        const { selectionStart: a, selectionEnd: b, value } = note;
        const inner = value.slice(a, b) || 'texte en gras';
        note.value = `${value.slice(0, a)}**${inner}**${value.slice(b)}`;
        note.focus();
        note.setSelectionRange(a + 2, a + 2 + inner.length);
        note.dispatchEvent(new Event('input', { bubbles: true }));
    });
}

// Tri générique ([data-sortable] > [data-sort-item], poignée [data-sort-handle]) :
// souris ou doigt ; au clavier, Espace pour saisir, flèches, Espace pour
// poser, Échap pour annuler. Le formulaire reçoit « input » à chaque dépôt.
for (const list of document.querySelectorAll('[data-sortable]')) {
    const live = list.closest('form')?.querySelector('[data-sort-live]');
    const nameOf = (item) => item.dataset.name || item.querySelector('input')?.value || 'La ligne';
    const say = (text) => { if (live) live.textContent = text; };
    const position = (item) => { const items = [...list.querySelectorAll(':scope > [data-sort-item]:not([hidden])')]; return `${items.indexOf(item) + 1} sur ${items.length}`; };
    const dropped = () => list.closest('form')?.dispatchEvent(new Event('input', { bubbles: true }));
    let grabbed = null; let originNext = null;
    list.addEventListener('keydown', (event) => {
        const handle = event.target.closest('[data-sort-handle]');
        if (!handle) return;
        const item = handle.closest('[data-sort-item]');
        if (event.key === ' ' || event.key === 'Enter') {
            event.preventDefault();
            if (grabbed === item) { item.classList.remove('is-grabbed'); grabbed = null; say(`${nameOf(item)} posé en position ${position(item)}.`); dropped(); }
            else { grabbed = item; originNext = item.nextElementSibling; item.classList.add('is-grabbed'); say(`${nameOf(item)} saisi. Flèches pour déplacer, Espace pour poser, Échap pour annuler.`); }
        } else if (grabbed === item && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
            event.preventDefault();
            let sibling = event.key === 'ArrowUp' ? item.previousElementSibling : item.nextElementSibling;
            while (sibling && sibling.hidden) sibling = event.key === 'ArrowUp' ? sibling.previousElementSibling : sibling.nextElementSibling;
            if (sibling?.matches('[data-sort-item]')) { event.key === 'ArrowUp' ? sibling.before(item) : sibling.after(item); }
            handle.focus();
            say(`${nameOf(item)} : position ${position(item)}.`);
        } else if (grabbed === item && event.key === 'Escape') {
            event.preventDefault(); event.stopPropagation();
            list.insertBefore(item, originNext);
            item.classList.remove('is-grabbed'); grabbed = null;
            handle.focus();
            say('Déplacement annulé.');
        }
    });
    let dragged = null; let start = null;
    list.addEventListener('pointerdown', (event) => {
        const handle = event.target.closest('[data-sort-handle]');
        if (!handle) return;
        dragged = handle.closest('[data-sort-item]');
        start = dragged.nextElementSibling;
        dragged.classList.add('is-dragging');
        handle.setPointerCapture(event.pointerId);
    });
    list.addEventListener('pointermove', (event) => {
        if (!dragged) return;
        const over = document.elementFromPoint(event.clientX, event.clientY)?.closest('[data-sort-item]');
        if (!over || over === dragged || over.parentElement !== list) return;
        const r = over.getBoundingClientRect();
        if (event.clientY < r.top + r.height / 2) over.before(dragged); else over.after(dragged);
    });
    const drop = () => {
        if (!dragged) return;
        dragged.classList.remove('is-dragging');
        if (dragged.nextElementSibling !== start) { say(`${nameOf(dragged)} déplacé en position ${position(dragged)}.`); dropped(); }
        dragged = null;
    };
    list.addEventListener('pointerup', drop);
    list.addEventListener('pointercancel', drop);
}

// Suppléments : ajouter une ligne (focus sur le nom), retirer sans
// confirmation mais annulable jusqu'à l'enregistrement.
const suppForm = document.querySelector('[data-supplements-form]');
if (suppForm) {
    const rows = suppForm.querySelector('[data-supp-rows]');
    const add = suppForm.querySelector('[data-supp-add]');
    const template = suppForm.querySelector('[data-supp-template]');
    const notice = document.querySelector('[data-removed]');
    let next = rows.children.length;
    let lastRemoved = null;
    const visible = () => [...rows.children].filter((r) => !r.hidden);
    const refresh = () => {
        add.hidden = false;
        add.disabled = visible().length >= Number(rows.dataset.max);
        for (const button of suppForm.querySelectorAll('[data-supp-remove], [data-supp-toggle]')) button.hidden = false;
    };
    // Lignes dépliables (v2) : résumé « 4 éléments · champignons, … » à jour,
    // repliées à l'ouverture (dépliées sans JavaScript pour rester saisissables).
    const svgIcon = (d) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
    const CHEV = svgIcon('<path d="m6 9 6 6 6-6"></path>');
    const PLUS = svgIcon('<path d="M12 5v14M5 12h14"></path>');
    const summarize = (group) => {
        const toggle = group.querySelector('[data-supp-toggle]');
        const items = group.querySelector('[data-supp-items]');
        const values = [...items.querySelectorAll('[data-itemlist] input')].map((i) => i.value.trim()).filter(Boolean);
        const open = !items.hidden;
        toggle.setAttribute('aria-expanded', String(open));
        toggle.classList.toggle('is-open', open);
        const name = group.querySelector('[data-supp-name]').value.trim() || 'Nouveau supplément';
        if (values.length === 0 && !open) {
            toggle.innerHTML = `${PLUS}<span>Ajouter des éléments (facultatif)</span>`;
            toggle.setAttribute('aria-label', `${name} : ajouter des éléments (facultatif)`);
            return;
        }
        const count = `${values.length} ${values.length > 1 ? 'éléments' : 'élément'}`;
        toggle.innerHTML = `${CHEV}<b>${count}</b><span></span>`;
        toggle.querySelector('span').textContent = open ? '' : values.join(', ');
        toggle.setAttribute('aria-label', `${name}, ${count}, ${open ? 'développé' : 'réduit'}`);
    };
    const setOpen = (group, open) => {
        group.querySelector('[data-supp-items]').hidden = !open;
        summarize(group);
    };
    const wire = (group) => {
        setOpen(group, group.hasAttribute('data-open'));
        group.querySelector('[data-supp-toggle]').addEventListener('click', () => {
            const items = group.querySelector('[data-supp-items]');
            setOpen(group, items.hidden);
            if (!items.hidden) items.querySelector('[data-itemlist] input')?.focus();
        });
        group.querySelector('[data-supp-items]').addEventListener('input', () => summarize(group));
        group.querySelector('[data-supp-items]').addEventListener('click', () => setTimeout(() => summarize(group)));
        group.querySelector('[data-supp-name]').addEventListener('input', () => summarize(group));
    };
    // La ligne vide de secours (sans JavaScript) laisse place au bouton.
    for (const row of rows.querySelectorAll('[data-fallback]')) if (![...row.querySelectorAll('input')].some((i) => i.value.trim())) row.remove();
    add.addEventListener('click', () => {
        const row = template.content.firstElementChild.cloneNode(true);
        const index = String(next);
        for (const el of row.querySelectorAll('[name]')) el.name = el.name.replace('__i__', index);
        for (const el of row.querySelectorAll('[id], [aria-controls]')) {
            if (el.id) el.id = el.id.replace('__i__', index);
            if (el.hasAttribute('aria-controls')) el.setAttribute('aria-controls', el.getAttribute('aria-controls').replace('__i__', index));
        }
        // La liste d'éléments du gabarit cloné : son propre gabarit de ligne aussi.
        for (const t of row.querySelectorAll('template')) for (const el of t.content.querySelectorAll('[name]')) el.name = el.name.replace('__i__', index);
        next += 1;
        rows.append(row);
        row.querySelectorAll('[data-itemlist]').forEach(initItemlist);
        wire(row);
        refresh();
        row.querySelector('[data-supp-name]').focus();
        suppForm.dispatchEvent(new Event('input', { bubbles: true }));
    });
    rows.querySelectorAll('[data-supp]').forEach(wire);
    rows.addEventListener('click', (event) => {
        const button = event.target.closest('[data-supp-remove]');
        if (!button) return;
        const row = button.closest('[data-sort-item]');
        row.hidden = true;
        for (const input of row.querySelectorAll('input')) input.disabled = true;
        lastRemoved = row;
        const name = row.querySelector('[data-supp-name]').value.trim() || 'Le nouveau supplément';
        notice.querySelector('[data-removed-text]').textContent = `${name} sera retiré à l’enregistrement.`;
        notice.hidden = false;
        refresh();
        const neighbour = visible()[0] ? (row.nextElementSibling?.hidden === false ? row.nextElementSibling : visible().at(-1)) : null;
        (neighbour?.querySelector('[data-supp-name]') ?? add).focus();
        suppForm.dispatchEvent(new Event('input', { bubbles: true }));
    });
    notice.querySelector('[data-removed-undo]').addEventListener('click', () => {
        if (!lastRemoved) return;
        lastRemoved.hidden = false;
        for (const input of lastRemoved.querySelectorAll('input')) input.disabled = false;
        lastRemoved.querySelector('[data-supp-name]').focus();
        lastRemoved = null;
        notice.hidden = true;
        refresh();
        suppForm.dispatchEvent(new Event('input', { bubbles: true }));
    });
    // Prix modifié : repère discret sur la ligne.
    rows.addEventListener('input', (event) => {
        const price = event.target.closest('[data-supp-price]');
        if (price) price.closest('[data-sort-item]').classList.toggle('is-changed', price.value !== price.defaultValue);
    });
    refresh();
}

// Liens et coordonnées : lien masqué (ligne atténuée, pastille), « Tester »
// sur l'adresse saisie, avertissement si plus aucun moyen de commander.
const linksForm = document.querySelector('[data-links-form]');
if (linksForm) {
    const noOrder = document.querySelector('[data-no-order]');
    const refresh = () => {
        for (const row of linksForm.querySelectorAll('[data-linkrow]')) {
            const sw = row.querySelector('[data-link-switch]');
            if (sw) {
                row.classList.toggle('is-off', !sw.checked);
                row.querySelector('[data-off-badge]').hidden = sw.checked;
            }
            const source = row.querySelector('[data-test-source]');
            const test = row.querySelector('[data-test-link]');
            if (source && test) {
                const ok = /^https:\/\/\S+$/.test(source.value.trim());
                test.hidden = !ok;
                if (ok) test.href = source.value.trim();
            }
        }
        const order = linksForm.querySelector('[data-link-switch="order"]');
        const phone = linksForm.querySelector('[data-link-switch="phone"]');
        noOrder.hidden = order.checked || phone.checked;
    };
    linksForm.addEventListener('input', refresh);
    linksForm.addEventListener('change', refresh);
    refresh();
}

// Carte PDF (CNT-06) : envoi dès le choix du fichier (ou le dépôt), avec barre
// de progression et « Annuler ». Sans JavaScript, le bouton « Envoyer » suffit.
function setupPdfForm(form) {
    if (!form) return;
    const input = form.querySelector('input[type=file]');
    const zone = form.querySelector('[data-dropzone]');
    const card = form.querySelector('[data-pdf-progress]');
    const bar = card.querySelector('.ui-progress');
    const status = card.querySelector('[data-pdf-status]');
    form.querySelector('[data-pdf-submit]').hidden = true;
    let request = null;
    const reset = () => { request = null; card.hidden = true; zone.hidden = false; input.value = ''; };
    // Plus de 10 Mo : refus immédiat, avec le message exact du serveur
    // (« Titre. Détail » comme MenuPdfController), sans rien envoyer.
    const tooBig = (file) => {
        const [title, ...rest] = form.dataset.pdfTooBig
            .replace('%s', file.name).replace('%s', (file.size / 1048576).toFixed(1).replace('.', ','))
            .split('. ');
        const alert = form.closest('[data-page="menu-pdf"]').querySelector('template[data-pdf-alert]').content.firstElementChild.cloneNode(true);
        alert.dataset.error = 'menu-pdf';
        alert.querySelector('.ui-alert-title').textContent = `${title}.`;
        alert.querySelector('.ui-alert-desc').textContent = rest.join('. ');
        document.querySelector('[data-error="menu-pdf"]')?.remove();
        form.closest('[data-page="menu-pdf"]').querySelector('.ui-page-head').after(alert);
        input.value = '';
    };
    const send = (file) => {
        if (!file) return;
        if (file.size > Number(form.dataset.pdfMax)) { tooBig(file); return; }
        document.querySelector('[data-error="menu-pdf"]')?.remove();
        const data = new FormData(form);
        data.set('pdf', file, file.name);
        card.querySelector('[data-pdf-name]').textContent = file.name;
        zone.hidden = true;
        card.hidden = false;
        request = new XMLHttpRequest();
        request.open('POST', form.action);
        request.upload.addEventListener('progress', (event) => {
            if (!event.lengthComputable) return;
            const percent = Math.round(event.loaded / event.total * 100);
            bar.setAttribute('aria-valuenow', String(percent));
            bar.firstElementChild.style.width = `${percent}%`;
            status.textContent = `${sizeLabel(file.size)} · envoi en cours, ${percent} %`;
        });
        // La réponse est la page de l'écran (après redirection, ou refus en 422) :
        // on remplace le contenu de l'écran, sans toucher à l'adresse (celle de
        // l'envoi, POST seulement, donnerait une 405 au rechargement). Autre
        // page (session expirée → connexion) : on y va.
        request.addEventListener('load', () => {
            const doc = new DOMParser().parseFromString(request.responseText, 'text/html');
            const fresh = doc.querySelector('[data-page="menu-pdf"]');
            const page = document.querySelector('[data-page="menu-pdf"]');
            if (!fresh || !page) { location.href = request.responseURL; return; }
            for (const old of document.querySelectorAll('[data-toast]')) old.remove();
            page.replaceWith(fresh);
            for (const toast of doc.querySelectorAll('[data-toast]')) {
                fresh.after(toast);
                setTimeout(() => toast.remove(), 6000);
            }
            setupPdfForm(fresh.querySelector('[data-pdf-form]'));
        });
        request.addEventListener('error', reset);
        request.send(data);
    };
    input.addEventListener('change', () => send(input.files[0]));
    form.querySelector('[data-pdf-cancel]').addEventListener('click', () => { request?.abort(); reset(); });
    zone.addEventListener('dragover', (event) => { event.preventDefault(); zone.classList.add('is-over'); });
    zone.addEventListener('dragleave', () => zone.classList.remove('is-over'));
    zone.addEventListener('drop', (event) => { event.preventDefault(); zone.classList.remove('is-over'); send(event.dataTransfer.files[0]); });
}
document.querySelectorAll('[data-pdf-form]').forEach(setupPdfForm);

// Catégories de la carte (tiroir) : ajouter (focus sur le titre, 8 au plus),
// retirer une catégorie vide (case cochée : la ligne disparaît, « Annuler »
// du tiroir la rend), corbeille atténuée d'une catégorie non vide : la note
// dit quoi faire. Ordre : tri générique ([data-sortable]).
const catForm = document.querySelector('[data-categories-form]');
if (catForm) {
    const rows = catForm.querySelector('[data-cat-rows]');
    const add = catForm.querySelector('[data-cat-add]');
    const help = catForm.querySelector('[data-cat-help]');
    const template = catForm.querySelector('[data-cat-template]');
    const max = Number(catForm.dataset.max);
    let next = rows.children.length;
    const refresh = () => {
        const count = [...rows.querySelectorAll('[data-cat]')].filter((r) => !r.hidden).length;
        add.hidden = false;
        if (count >= max) add.setAttribute('aria-disabled', 'true'); else add.removeAttribute('aria-disabled');
        help.textContent = count >= max
            ? `${max} catégories sur ${max} : supprimez une catégorie vide pour en ajouter une autre.`
            : `${count} ${count > 1 ? 'catégories' : 'catégorie'} sur ${max} au plus. Une catégorie ne peut être supprimée que si elle est vide.`;
    };
    add.addEventListener('click', () => {
        if (add.getAttribute('aria-disabled') === 'true') return;
        const row = template.content.firstElementChild.cloneNode(true);
        const index = String(next++);
        for (const el of row.querySelectorAll('[name]')) el.name = el.name.replace('__i__', index);
        for (const el of row.querySelectorAll('[id], [aria-controls], [aria-describedby]')) {
            for (const attr of ['id', 'aria-controls', 'aria-describedby']) if (el.hasAttribute(attr)) el.setAttribute(attr, el.getAttribute(attr).replace('__i__', index));
        }
        rows.append(row);
        refresh();
        row.querySelector('[data-cat-label]').focus();
        catForm.dispatchEvent(new Event('input', { bubbles: true }));
    });
    rows.addEventListener('change', (event) => {
        const box = event.target.closest('[data-cat-remove]');
        if (!box) return;
        const row = box.closest('[data-cat]');
        row.hidden = box.checked;
        refresh();
        const visible = [...rows.querySelectorAll('[data-cat]')].filter((r) => !r.hidden);
        (visible.find((r) => r.compareDocumentPosition(row) & Node.DOCUMENT_POSITION_PRECEDING) ?? visible.at(-1))?.querySelector('[data-cat-label]')?.focus() ?? add.focus();
    });
    rows.addEventListener('click', (event) => {
        const blocked = event.target.closest('[data-cat-blocked]');
        if (!blocked) return;
        const note = document.getElementById(blocked.getAttribute('aria-controls'));
        if (note) note.hidden = false;
    });
    rows.addEventListener('input', (event) => {
        const label = event.target.closest('[data-cat-label]');
        if (label) label.closest('[data-cat]').dataset.name = label.value.trim();
    });
    refresh();
}

// Toasts : ils disparaissent seuls.
for (const el of document.querySelectorAll('[data-toast]')) {
    setTimeout(() => el.remove(), 6000);
}
