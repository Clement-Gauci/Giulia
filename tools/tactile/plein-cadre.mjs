// Recette des photos envoyées en plein cadre (pizza-photo--plein) : Chrome sans interface.
// Prérequis : au moins une photo carrée envoyée par le dashboard (public/media/pizzas)
// sur une pizza de la carte et du carrousel de l'accueil.
// Usage : node tools/tactile/plein-cadre.mjs http://127.0.0.1:8799 [port-devtools]
// Vérifie en 375, 768 et 1280 :
//  - carte et carrousel : le centre de la photo est AU-DESSUS du verre (la pizza est
//    centrée là où on la voit) et la photo ne passe que 0 à 50 px sous son bord ;
//  - fiche : la photo remplit son cadre.
// Code de sortie 1 si une vérification échoue.
import { spawn } from 'node:child_process';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const base = process.argv[2] ?? 'http://127.0.0.1:8799';
const port = Number(process.argv[3] ?? 9334);
const profile = mkdtempSync(join(tmpdir(), 'giulia-plein-'));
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
ws.addEventListener('message', (m) => { const d = JSON.parse(m.data); if (d.id && waiting.has(d.id)) { waiting.get(d.id)(d); waiting.delete(d.id); } });
const send = (method, params = {}) => new Promise((r) => { const id = ++seq; waiting.set(id, r); ws.send(JSON.stringify({ id, method, params })); });
const evaluate = async (expression) => (await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true })).result?.result?.value;
const open = async (path) => { await send('Page.navigate', { url: base + path }); await sleep(1200); };

// Pour chaque photo pleine d'une carte ou tuile : [nom, centre de l'image − haut du verre, recouvrement].
const tiles = (cls) => evaluate(`[...document.querySelectorAll('.${cls} .pizza-photo--plein')].map((p) => {
    const card = p.closest('.${cls}'), img = p.querySelector('img').getBoundingClientRect(), glass = card.querySelector('.glass-panel').getBoundingClientRect();
    return [card.getAttribute('href').split('/').pop(), Math.round(img.top + img.height / 2 - glass.top), Math.round(img.bottom - glass.top)];
})`);

for (const w of [375, 768, 1280]) {
    await send('Emulation.setDeviceMetricsOverride', { width: w, height: 900, deviceScaleFactor: 1, mobile: w < 600 });
    for (const [path, cls, label] of [['/nos-pizzas', 'pizza-tile', 'carte'], ['/', 'pizza-card', 'carrousel']]) {
        await open(path);
        const found = await tiles(cls);
        check(found.length > 0, `${label} ${w} : au moins une photo pleine (sinon envoyer une photo depuis le dashboard)`);
        for (const [slug, centre, over] of found) {
            check(centre < 0 && over >= 0 && over <= 50, `${label} ${w} ${slug} : centre ${-centre} px au-dessus du verre, ${over} px sous son bord`);
        }
    }
    await open('/nos-pizzas');
    const slug = await evaluate(`document.querySelector('.pizza-tile .pizza-photo--plein')?.closest('a').getAttribute('href')`);
    if (slug) {
        await open(slug);
        const [ph, im] = await evaluate(`[document.querySelector('.pizza-hero__photo'), document.querySelector('.pizza-hero__photo img')].map((e) => { const r = e.getBoundingClientRect(); return [Math.round(r.width), Math.round(r.height)]; })`);
        check(Math.abs(ph[0] - im[0]) <= 1 && Math.abs(ph[1] - im[1]) <= 1, `fiche ${w} : photo ${im.join('×')} dans un cadre ${ph.join('×')}`);
    }
}

ws.close(); chrome.kill(); await sleep(300);
try { rmSync(profile, { recursive: true, force: true }); } catch {}
console.log(failures ? `${failures} échec(s)` : 'Tout est conforme.');
process.exit(failures ? 1 : 0);
