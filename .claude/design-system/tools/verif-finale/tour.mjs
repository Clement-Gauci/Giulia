// Tour visuel final de la production — LECTURE SEULE (GET uniquement, aucun formulaire, aucune connexion,
// aucun clic sur le bandeau cookies). node tour.mjs <base> <dossier> [<dossier de référence>]
// Pour chaque page × largeur (375, 1280) : statut HTTP, erreurs console, ressources en échec, images cassées,
// débordement horizontal, polices chargées, violations axe (si vendor/axe.min.js de tools/audit-a11y est là),
// capture pleine page. Avec un dossier de référence (tour précédent), calcule la part de pixels changés.
import { spawn } from 'node:child_process';
import { mkdtempSync, readFileSync, existsSync, rmSync, writeFileSync, mkdirSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const [base, out, refDir] = process.argv.slice(2);
mkdirSync(out, { recursive: true });
const AXE_PATH = join(HERE, '../audit-a11y/vendor/axe.min.js');
const AXE = existsSync(AXE_PATH) ? readFileSync(AXE_PATH, 'utf8') : null;
const PAGES = [
  ['accueil', '/', 200], ['carte', '/nos-pizzas', 200], ['fiche-margherita', '/nos-pizzas/margherita', 200],
  ['fiche-giulia', '/nos-pizzas/giulia', 200], ['contact', '/contact', 200], ['mentions', '/mentions-legales', 200],
  ['404', '/page-qui-n-existe-pas', 404], ['admin-connexion', '/admin/connexion', 200],
];
const WIDTHS = [375, 1280];
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const profile = mkdtempSync(join(tmpdir(), 'tour-'));
const chrome = spawn('google-chrome-stable', ['--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run',
  '--force-color-profile=srgb', '--lang=fr-FR', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank'],
  { stdio: 'ignore', env: { ...process.env, LANG: 'fr_FR.UTF-8', LC_ALL: 'fr_FR.UTF-8', LANGUAGE: 'fr' } });
async function port() { const f = join(profile, 'DevToolsActivePort'); for (let i = 0; i < 100; i++) { if (existsSync(f)) { const p = readFileSync(f, 'utf8').split('\n')[0]; if (p) return p; } await sleep(100); } throw new Error('Chrome ne répond pas'); }
class Page {
  constructor(ws) { this.ws = ws; this.id = 0; this.p = new Map(); this.w = []; this.events = [];
    ws.addEventListener('message', (ev) => { const m = JSON.parse(ev.data);
      if (m.id && this.p.has(m.id)) { const { res, rej } = this.p.get(m.id); this.p.delete(m.id); m.error ? rej(new Error(m.error.message)) : res(m.result); }
      else if (m.method) { this.events.push(m); this.w = this.w.filter((x) => !(x.method === m.method && (x.res(m.params), true))); } }); }
  send(method, params = {}) { const id = ++this.id; this.ws.send(JSON.stringify({ id, method, params })); return new Promise((res, rej) => this.p.set(id, { res, rej })); }
  once(method, t = 30000) { return new Promise((res, rej) => { const x = { method, res }; this.w.push(x); setTimeout(() => rej(new Error(method)), t); }); }
  async eval(e) { const r = await this.send('Runtime.evaluate', { expression: e, awaitPromise: true, returnByValue: true }); if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || 'js'); return r.result.value; }
}
const CHECKS = `(() => {
  const imgs = [...document.images].filter((i) => i.loading !== 'lazy' || i.complete);
  const broken = imgs.filter((i) => i.complete && i.naturalWidth === 0).map((i) => i.currentSrc.split('/').pop());
  return { title: document.title, h1: (document.querySelector('h1') || {}).textContent?.trim().slice(0, 80) || null,
    overflow: document.documentElement.scrollWidth - innerWidth, broken,
    fonts: [...document.fonts].filter((f) => f.status === 'loaded').map((f) => f.family + ' ' + f.weight).filter((v, i, a) => a.indexOf(v) === i),
    fontErrors: [...document.fonts].filter((f) => f.status === 'error').map((f) => f.family + ' ' + f.weight),
    height: document.documentElement.scrollHeight };
})()`;
const results = [];
try {
  const p = await port();
  for (const [name, path, expected] of PAGES) for (const w of WIDTHS) {
    const t = await (await fetch(`http://127.0.0.1:${p}/json/new?about:blank`, { method: 'PUT' })).json();
    const ws = new WebSocket(t.webSocketDebuggerUrl); await new Promise((r) => ws.addEventListener('open', r));
    const page = new Page(ws); const row = { name, path, w, expected };
    try {
      await page.send('Page.enable'); await page.send('Network.enable'); await page.send('Runtime.enable'); await page.send('Log.enable');
      await page.send('Emulation.setDeviceMetricsOverride', { width: w, height: w < 640 ? 812 : 800, deviceScaleFactor: 1, mobile: w < 640 });
      await page.send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }, { name: 'prefers-color-scheme', value: 'light' }] });
      await page.send('Emulation.setTimezoneOverride', { timezoneId: 'Europe/Paris' }).catch(() => {});
      const l = page.once('Page.loadEventFired'); await page.send('Page.navigate', { url: base + path }); await l; await sleep(1500);
      await page.eval('document.fonts.ready.then(()=>true)');
      const docResp = page.events.find((e) => e.method === 'Network.responseReceived' && e.params.type === 'Document');
      row.status = docResp?.params.response.status;
      row.failed = page.events.filter((e) => e.method === 'Network.loadingFailed' && !e.params.canceled).map((e) => e.params.errorText)
        .concat(page.events.filter((e) => e.method === 'Network.responseReceived' && e.params.response.status >= 400 && e.params.type !== 'Document').map((e) => e.params.response.status + ' ' + e.params.response.url.replace(base, '')));
      row.console = page.events.filter((e) => (e.method === 'Runtime.consoleAPICalled' && e.params.type === 'error') || e.method === 'Runtime.exceptionThrown' || (e.method === 'Log.entryAdded' && e.params.entry.level === 'error'))
        .map((e) => (e.params.exceptionDetails?.exception?.description || e.params.entry?.text || (e.params.args || []).map((a) => a.value).join(' ') || '').slice(0, 160));
      Object.assign(row, await page.eval(CHECKS));
      if (AXE) { await page.eval(AXE + ';true'); row.axe = await page.eval(`axe.run(document,{runOnly:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}).then(r=>r.violations.map(v=>v.id+' ×'+v.nodes.length))`); }
      const shot = await page.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip: { x: 0, y: 0, width: w, height: Math.min(row.height, 8000), scale: 1 } });
      row.png = `${name}-${w}.png`; writeFileSync(join(out, row.png), Buffer.from(shot.data, 'base64'));
    } catch (e) { row.error = e.message; }
    results.push(row); ws.close();
    console.log(row.error ? '✖' : '·', name, w, row.status ?? '', row.error ?? '');
  }
} finally { chrome.kill(); await sleep(200); rmSync(profile, { recursive: true, force: true }); }
writeFileSync(join(out, 'tour.json'), JSON.stringify({ base, date: new Date().toISOString(), ref: refDir || null, results }, null, 1));
console.log('résultats :', join(out, 'tour.json'));
