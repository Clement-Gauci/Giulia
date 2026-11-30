// Test tactile réel du dashboard (recette, base vide) : Chrome sans interface,
// émulation tactile et vrais événements touch par le protocole DevTools.
// Usage : node tools/tactile/tactile.mjs http://127.0.0.1:8799 [port-devtools]
// Code de sortie 1 si une vérification échoue.
import { spawn } from 'node:child_process';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const base = process.argv[2] ?? 'http://127.0.0.1:8799';
const port = Number(process.argv[3] ?? 9333);
const profile = mkdtempSync(join(tmpdir(), 'giulia-tactile-'));
const chrome = spawn('google-chrome-stable', ['--headless=new', '--disable-gpu', '--no-sandbox', `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`, 'about:blank'], { stdio: 'ignore' });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
let failures = 0;
const check = (ok, label) => { console.log(`${ok ? '✔' : '✖'} ${label}`); if (!ok) failures += 1; };

let target;
for (let i = 0; i < 50 && !target; i++) {
    try { target = (await (await fetch(`http://127.0.0.1:${port}/json/list`)).json()).find((t) => t.type === 'page'); } catch { await sleep(200); }
}
const ws = new WebSocket(target.webSocketDebuggerUrl);
await new Promise((r) => ws.addEventListener('open', r));
let seq = 0; const waiting = new Map();
ws.addEventListener('message', (m) => {
    const d = JSON.parse(m.data);
    if (d.id && waiting.has(d.id)) { waiting.get(d.id)(d); waiting.delete(d.id); }
    // « Quitter la page ? » (formulaire modifié par un test précédent) : accepté.
    if (d.method === 'Page.javascriptDialogOpening') ws.send(JSON.stringify({ id: ++seq, method: 'Page.handleJavaScriptDialog', params: { accept: true } }));
});
const send = (method, params = {}) => new Promise((r) => { const id = ++seq; waiting.set(id, r); ws.send(JSON.stringify({ id, method, params })); });
const evaluate = async (expression) => (await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true })).result?.result?.value;
const touch = (type, x, y) => send('Input.dispatchTouchEvent', { type, touchPoints: type === 'touchEnd' ? [] : [{ x, y }] });
// Geste : appui en (x0,y0), attente `hold` ms, puis déplacement vers (x1,y1) en `steps` étapes.
const swipe = async (x0, y0, x1, y1, hold = 0, steps = 12) => {
    await touch('touchStart', x0, y0);
    if (hold) await sleep(hold);
    for (let i = 1; i <= steps; i++) { await touch('touchMove', x0 + ((x1 - x0) * i) / steps, y0 + ((y1 - y0) * i) / steps); await sleep(16); }
    await touch('touchEnd');
    await sleep(400);
};
const open = async (path) => {
    await send('Page.enable');
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 800, deviceScaleFactor: 2, mobile: true });
    await send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 5 });
    await send('Page.navigate', { url: base + path });
    await sleep(1500);
};
const center = (selector) => evaluate(`(() => { const r = document.querySelector(${JSON.stringify(selector)}).getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; })()`);

// 1. Pizzas : un balayage vertical sur une ligne fait défiler la page, sans rien déplacer.
await open('/admin/_recette/pizzas/liste');
const order = () => evaluate(`[...document.querySelectorAll('[data-row]')].map((r) => r.dataset.row).join(',')`);
const before = await order();
const [rx, ry] = await center('[data-row] .ui-row-main');
await evaluate('window.scrollTo(0, 0)');
await swipe(rx, ry + 200, rx, ry - 150);
check((await evaluate('window.scrollY')) > 100, `Pizzas : la page défile quand le doigt part d'une ligne (scrollY ${await evaluate('Math.round(window.scrollY)')})`);
check((await order()) === before, 'Pizzas : l’ordre des pizzas est inchangé');

// 2. Horaires : balayage (même en diagonale) sur un créneau = défilement, créneau intact.
await open('/admin/_recette/horaires/base');
const slot = () => evaluate(`(() => { const r = document.querySelector('[data-day="2"]'); return r.querySelector('[data-slot="1"] [data-from]').value + '-' + r.querySelector('[data-slot="1"] [data-to]').value; })()`);
const initial = await slot();
await evaluate(`document.querySelector('[data-day="2"]').scrollIntoView({ block: 'center' }); window.scrollBy(0, 0)`);
await sleep(300);
let [bx, by] = await center('[data-day="2"] .hx-block[data-index="1"]');
const y0 = await evaluate('window.scrollY');
await swipe(bx, by, bx + 60, by - 200);
check((await evaluate('window.scrollY')) > y0 + 50, `Horaires : un balayage en diagonale sur un créneau fait défiler la page`);
check((await slot()) === initial, `Horaires : le créneau n'a pas bougé (${initial} → ${await slot()})`);

// 3. Horaires : appui long (400 ms) puis glisser = le créneau se déplace, la page ne défile pas.
await evaluate(`document.querySelector('[data-day="2"]').scrollIntoView({ block: 'center' })`);
await sleep(300);
[bx, by] = await center('[data-day="2"] .hx-block[data-index="1"]');
const y1 = await evaluate('window.scrollY');
await swipe(bx, by, bx - 40, by, 400);
const moved = await slot();
check(moved !== initial, `Horaires : après un appui long, le créneau suit le doigt (${initial} → ${moved})`);
check(Math.abs((await evaluate('window.scrollY')) - y1) < 5, 'Horaires : pendant la saisie, la page ne défile pas');

// 4. Horaires : un toucher bref sélectionne le créneau (champs d'heure visibles).
await open('/admin/_recette/horaires/base');
await evaluate(`document.querySelector('[data-day="3"]').scrollIntoView({ block: 'center' })`);
await sleep(300);
[bx, by] = await center('[data-day="3"] .hx-block[data-index="0"]');
await touch('touchStart', bx, by); await sleep(60); await touch('touchEnd'); await sleep(400);
check(await evaluate(`!document.querySelector('[data-day="3"] [data-slot="0"]').hidden`), 'Horaires : un toucher bref ouvre les champs d’heure du créneau');

// 5. Horaires en mobile : l'étiquette d'un créneau trop étroit est masquée, jamais coupée.
const tight = await evaluate(`[...document.querySelectorAll('.hx-block')].filter((b) => b.getBoundingClientRect().width < 74).map((b) => [getComputedStyle(b.querySelector('.hx-block-label')).display, b.title])`);
check(tight.length > 0 && tight.every(([display, title]) => display === 'none' && title !== ''), `Horaires : ${tight.length} créneau(x) étroit(s), étiquette masquée, heure en title`);

// 6. Pizzas en mobile : mode « Réordonner » au doigt, flèches de 44 px, ligne inerte.
await open('/admin/_recette/pizzas/liste');
const [sx, sy] = await center('[data-reorder-start]');
await touch('touchStart', sx, sy); await sleep(60); await touch('touchEnd'); await sleep(400);
check(await evaluate(`document.querySelector('[data-pizza-lists]').classList.contains('is-reordering') && !document.querySelector('[data-reorder-bar]').hidden`), 'Pizzas : « Réordonner » au doigt ouvre le mode');
const sizes = await evaluate(`[...document.querySelectorAll('[data-row]')].slice(0, 3).map((r) => { const b = r.querySelector('[data-move="bas"]').getBoundingClientRect(); return [Math.round(b.width), Math.round(b.height)]; })`);
check(sizes.every(([w, h]) => w >= 44 && h >= 44), `Pizzas : flèches visibles et de 44 px en mobile (${JSON.stringify(sizes)})`);
check(await evaluate(`getComputedStyle(document.querySelector('[data-row] .ui-row-main')).pointerEvents === 'none' && getComputedStyle(document.querySelector('[data-row] .ui-row-switch')).display === 'none'`), 'Pizzas : en mode tri, la fiche ne s’ouvre pas et l’interrupteur est masqué');
await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
await sleep(200);
check(await evaluate(`!document.querySelector('[data-pizza-lists]').classList.contains('is-reordering')`), 'Pizzas : Échap quitte le mode');

// 7. Suppléments v2 : déplier au doigt, ajouter un élément, résumé à jour.
await open('/admin/_recette/supplements/liste');
const legumes = await evaluate(`[...document.querySelectorAll('[data-supp]')].findIndex((g) => g.dataset.name === 'Légumes')`);
const sel = `[data-supp]:nth-child(${legumes + 1})`;
check(await evaluate(`document.querySelector('${sel} [data-supp-items]').hidden && document.querySelector('${sel} [data-supp-toggle]').getAttribute('aria-expanded') === 'false'`), 'Suppléments : replié à l’ouverture');
const tap = async (selector) => { await evaluate(`document.querySelector(${JSON.stringify(selector)}).scrollIntoView({ block: 'center' })`); await sleep(200); const [x, y] = await center(selector); await touch('touchStart', x, y); await sleep(60); await touch('touchEnd'); await sleep(300); };
await tap(`${sel} [data-supp-toggle]`);
check(await evaluate(`!document.querySelector('${sel} [data-supp-items]').hidden && document.querySelector('${sel} [data-supp-toggle]').getAttribute('aria-label').endsWith('développé')`), 'Suppléments : un toucher déplie « Légumes » (aria : développé)');
await tap(`${sel} [data-item-add]`);
const items = await evaluate(`document.querySelectorAll('${sel} [data-itemlist] input').length`);
check(items === 5, `Suppléments : « Ajouter un élément » ajoute un champ (${items} champs)`);
await evaluate(`(() => { const i = [...document.querySelectorAll('${sel} [data-itemlist] input')].at(-1); i.value = 'artichauts'; i.dispatchEvent(new Event('input', { bubbles: true })); })()`);
await tap(`${sel} [data-supp-toggle]`);
check(await evaluate(`document.querySelector('${sel} [data-supp-toggle] b').textContent === '5 éléments' && document.querySelector('${sel} [data-supp-toggle] span').textContent.endsWith('artichauts')`), 'Suppléments : replié, le résumé dit « 5 éléments … artichauts »');
check(await evaluate(`!document.querySelector('[data-savebar-bar]').hidden`), 'Suppléments : la barre d’enregistrement apparaît');

// 8. Fermetures et jours spéciaux : choix du type au doigt, créneaux, frise.
await open('/admin/_recette/fermetures/ajout');
const dates = await evaluate(`[document.querySelector('#du').value, document.querySelector('#au').value].join(' → ')`);
await tap('[data-kind-choice="special"]');
const state = await evaluate(`[document.querySelector('input[name=kind]').value, document.querySelector('[data-slots-fieldset]').hidden, document.querySelector('[data-closure-title]').textContent].join(' | ')`);
check(state === 'special | false | Jour aux horaires spéciaux', `Jours : « Horaires spéciaux » bascule la fenêtre (${state})`);
check(await evaluate(`[document.querySelector('#du').value, document.querySelector('#au').value].join(' → ')`) === dates, `Jours : les dates sont gardées (${dates})`);
check(await evaluate(`document.querySelector('[data-closure-submit]').textContent === 'Ajouter le jour'`), 'Jours : le bouton devient « Ajouter le jour »');
await tap('[data-slot-add]');
check(await evaluate(`document.querySelectorAll('[data-slot]:not([hidden])').length === 2 && document.querySelectorAll('[data-minitrack] i').length === 2`), 'Jours : « Ajouter un créneau » ajoute une ligne et un bloc à la frise');
await evaluate(`[...document.querySelectorAll('[data-slot]')].filter((s) => !s.hidden).at(-1).querySelector('[data-slot-remove]').id = 'retirer-dernier'`);
await tap('#retirer-dernier');
check(await evaluate(`document.querySelectorAll('[data-slot]:not([hidden])').length === 1 && document.querySelector('[data-slot]:not([hidden]) [data-slot-remove]').getAttribute('aria-disabled') === 'true'`), 'Jours : retirer un créneau ; le dernier « Retirer » est désactivé');
await tap('[data-kind-choice="closed"]');
check(await evaluate(`document.querySelector('[data-slots-fieldset]').hidden && document.querySelector('[data-slots-fieldset]').disabled`), 'Jours : retour à « Fermé », créneaux masqués et non envoyés');

// 9. Catégories (tiroir) : corbeille d'une catégorie non vide, ajout, retrait d'une vide.
await open('/admin/_recette/pizzas/categories');
await tap('[data-cat-rows] > [data-cat]:first-child [data-cat-blocked]');
check(await evaluate(`!document.querySelector('[data-cat-rows] > [data-cat]:first-child .ui-inline-note').hidden`), 'Catégories : la corbeille d’une catégorie non vide explique quoi faire');
await tap('[data-cat-add]');
check(await evaluate(`document.querySelectorAll('[data-cat-rows] > [data-cat]:not([hidden])').length === 5 && document.activeElement.matches('[data-cat-label]')`), 'Catégories : « Ajouter une catégorie » ajoute une ligne, focus sur son titre');
check(await evaluate(`document.querySelector('[data-cat-help]').textContent.startsWith('5 catégories sur 8')`), 'Catégories : l’aide compte les catégories');
await evaluate(`[...document.querySelectorAll('[data-cat-remove]')].at(-1).closest('label').id = 'retirer-cat'`);
await tap('#retirer-cat');
check(await evaluate(`document.querySelectorAll('[data-cat-rows] > [data-cat]:not([hidden])').length === 4`), 'Catégories : la corbeille d’une catégorie vide la retire de la liste');

// 10. Recadrage : « Tourner à droite » au doigt. Mire 1200×900, moitié gauche
// rouge, droite bleue : après un quart de tour à droite, le rouge est en haut,
// le bleu en bas, et la photo envoyée garde le format imposé (carré ou 4:3).
const rotation = async (path, ratio, label) => {
    await open(path);
    await evaluate(`(async () => {
        const c = document.createElement('canvas'); c.width = 1200; c.height = 900;
        const g = c.getContext('2d'); g.fillStyle = '#ff0000'; g.fillRect(0, 0, 600, 900); g.fillStyle = '#0000ff'; g.fillRect(600, 0, 600, 900);
        const blob = await new Promise((r) => c.toBlob(r, 'image/png'));
        const input = document.querySelector('[data-photo-input]');
        const t = new DataTransfer(); t.items.add(new File([blob], 'mire.png', { type: 'image/png' }));
        input.files = t.files; input.dispatchEvent(new Event('change', { bubbles: true }));
    })()`);
    await sleep(800);
    await tap('[data-crop-open]:not([hidden])');
    await sleep(500);
    const sizes = await evaluate(`[...document.querySelectorAll('[data-crop-rotate]')].map((b) => { const r = b.getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height), b.getAttribute('aria-label')]; })`);
    check(sizes.length === 2 && sizes.every(([w, h]) => w >= 44 && h >= 44) && sizes[0][2] === 'Tourner à gauche (90°)' && sizes[1][2] === 'Tourner à droite (90°)', `${label} : boutons « Tourner » de 44 px avec aria-label (${JSON.stringify(sizes)})`);
    await tap('[data-crop-rotate="1"]');
    await sleep(600);
    const frame = await evaluate(`(() => { const i = document.querySelector('[data-crop-img]'); const f = document.querySelector('[data-crop-frame]').getBoundingClientRect(); const r = i.getBoundingClientRect(); return [i.naturalWidth, i.naturalHeight, Math.abs((r.left + r.right) / 2 - (f.left + f.right) / 2) < 2 && Math.abs((r.top + r.bottom) / 2 - (f.top + f.bottom) / 2) < 2 && r.left <= f.left + 1 && r.right >= f.right - 1 && r.top <= f.top + 1 && r.bottom >= f.bottom - 1]; })()`);
    check(await evaluate(`document.querySelector('[data-crop-live]').textContent`) === 'Photo tournée à 90°', `${label} : l’angle est annoncé (« Photo tournée à 90° »)`);
    check(frame[0] === 900 && frame[1] === 1200 && frame[2] === true, `${label} : image tournée (900×1200), centrée et couvrant le cadre (${JSON.stringify(frame)})`);
    await tap('[data-crop-apply]');
    await sleep(800);
    const out = await evaluate(`(async () => {
        const file = document.querySelector('[data-photo-input]').files[0];
        const b = await createImageBitmap(file); const c = document.createElement('canvas'); c.width = b.width; c.height = b.height;
        const g = c.getContext('2d'); g.drawImage(b, 0, 0);
        const px = (x, y) => { const d = g.getImageData(x, y, 1, 1).data; return d[0] > 200 && d[2] < 60 ? 'rouge' : d[2] > 200 && d[0] < 60 ? 'bleu' : 'autre'; };
        return [b.width, b.height, px(b.width / 2, 4), px(b.width / 2, b.height - 4), file.type];
    })()`);
    check(out[2] === 'rouge' && out[3] === 'bleu' && Math.abs(out[0] / out[1] - ratio) < 0.01 && out[4] === 'image/jpeg', `${label} : photo envoyée tournée, rouge en haut et bleu en bas, format ${ratio === 1 ? 'carré' : '4:3'} (${JSON.stringify(out)})`);
};
// Photo déjà enregistrée, recadrée de nouveau : elle se tourne aussi (aller-retour).
await open('/admin/_recette/pizzas/modifier');
await tap('[data-crop-open]:not([hidden])');
await sleep(800);
// Points aux quarts de l'image affichée (haut-gauche, haut-droit, bas-droit, bas-gauche), en RGB.
const corners = () => evaluate(`(() => { const i = document.querySelector('[data-crop-img]'); const c = document.createElement('canvas'); c.width = i.naturalWidth; c.height = i.naturalHeight; const g = c.getContext('2d'); g.drawImage(i, 0, 0); const a = Math.round(c.width / 4); const b = Math.round(c.height / 4); return [[a, b], [c.width - a, b], [c.width - a, c.height - b], [a, c.height - b]].map(([x, y]) => [...g.getImageData(x, y, 1, 1).data].slice(0, 3)); })()`);
const near = (p, q) => p.every((v, k) => Math.abs(v - q[k]) < 24);
const c0 = await corners();
await tap('[data-crop-rotate="-1"]');
await sleep(600);
const c1 = await corners();
// Quart de tour à gauche : l'ancien coin haut-droit devient le haut-gauche.
check(near(c1[0], c0[1]) && near(c1[3], c0[0]) && !c0.every((p, k) => near(p, c1[k])), `Recadrage : la photo en place tourne aussi (coins ${JSON.stringify(c0)} → ${JSON.stringify(c1)})`);
await evaluate(`document.querySelector('[data-crop-area]').focus(); document.querySelector('[data-crop-area]').dispatchEvent(new KeyboardEvent('keydown', { key: 'R', shiftKey: false, bubbles: true }))`);
await sleep(600);
const c2 = await corners();
check(!c0.every((p) => near(p, c0[0])) && c0.every((p, k) => near(p, c2[k])), 'Recadrage : R au clavier tourne à droite, et gauche puis droite remet la photo d’aplomb');
await evaluate(`document.querySelector('[data-crop-area]').dispatchEvent(new KeyboardEvent('keydown', { key: 'R', shiftKey: true, bubbles: true }))`);
await sleep(600);
check((await corners()).every((p, k) => near(p, c1[k])), 'Recadrage : Maj+R tourne à gauche');
await tap('[data-crop-cancel]');
await rotation('/admin/_recette/pizzas/modifier', 1, 'Recadrage pizza');
await rotation('/admin/_recette/pizza-du-moment/affichee', 4 / 3, 'Recadrage pizza du moment');

ws.close();
await new Promise((r) => { chrome.once('exit', r); chrome.kill(); });
try { rmSync(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 }); } catch { /* profil temporaire : le système le videra */ }
console.log(failures === 0 ? 'Tout est conforme.' : `${failures} échec(s).`);
process.exit(failures === 0 ? 0 : 1);
