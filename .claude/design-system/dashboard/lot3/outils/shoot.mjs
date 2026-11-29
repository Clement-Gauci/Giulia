// Capture des maquettes du lot 3 : node shoot.mjs <base_dashboard> <base_site> <outdir>
import { spawn } from 'node:child_process';
import { mkdtempSync, readFileSync, existsSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const [dash, site, out] = process.argv.slice(2);
const MOCKJS = readFileSync(join(dirname(fileURLToPath(import.meta.url)), 'mocks.js'), 'utf8');
const D = '/admin/_recette/';
const JOBS = [
  ['cnt04-liste-375', dash + D + 'fermetures/liste', 390, 844, 'MOCK.closuresList()'],
  ['cnt04-ferme-375', dash + D + 'fermetures/ajout', 390, 844, 'MOCK.closuresClosed()'],
  ['cnt04-special-375', dash + D + 'fermetures/ajout', 390, 980, 'MOCK.closuresSpecial()'],
  ['cnt04-liste-1280', dash + D + 'fermetures/liste', 1280, 760, 'MOCK.closuresList()'],
  ['cnt04-special-1280', dash + D + 'fermetures/ajout', 1280, 860, 'MOCK.closuresSpecial()'],
  ['pub-accueil-A-375', site + '/', 390, 844, "MOCK.publicBox('A')", true],
  ['pub-accueil-B-375', site + '/', 390, 844, "MOCK.publicBox('B')", true],
  ['pub-contact-A-375', site + '/contact', 390, 844, "MOCK.publicBox('A')", true],
  ['pub-accueil-A-1280', site + '/', 1280, 800, "MOCK.publicBox('A')", true],
  ['pub-contact-A-1280', site + '/contact', 1280, 800, "MOCK.publicBox('A')", true],
  ['cnt01-tete-375', dash + D + 'pizzas/liste', 390, 600, 'MOCK.pizzasHead()'],
  ['cnt01-categories-375', dash + D + 'pizzas/liste', 390, 1000, 'MOCK.categories(false)'],
  ['cnt01-categories-msg-375', dash + D + 'pizzas/liste', 390, 1000, 'MOCK.categories(true)'],
  ['cnt01-categories-1280', dash + D + 'pizzas/liste', 1280, 800, 'MOCK.categories(true)'],
  ['cnt07-375', dash + D + 'supplements/liste', 390, 1250, 'MOCK.supplements()'],
  ['cnt07-1280', dash + D + 'supplements/liste', 1280, 900, 'MOCK.supplements()'],
];
const HIDE = "document.querySelectorAll('.sf-toolbar, [id^=sfwdt], .sf-minitoolbar, .cookie-zone, .cookie-banner, aside[aria-label=Cookies]').forEach((e) => e.remove())";
const profile = mkdtempSync(join(tmpdir(), 'lot3-'));
const chrome = spawn('google-chrome-stable', ['--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--force-color-profile=srgb', '--lang=fr-FR', '--accept-lang=fr-FR', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank'], { stdio: 'ignore', env: { ...process.env, LANG: 'fr_FR.UTF-8', LC_ALL: 'fr_FR.UTF-8', LANGUAGE: 'fr' } });
async function port() { const f = join(profile, 'DevToolsActivePort'); for (let i = 0; i < 100; i++) { if (existsSync(f)) { const p = readFileSync(f, 'utf8').split('\n')[0]; if (p) return p; } await sleep(100); } }
class Page { constructor(ws) { this.ws = ws; this.id = 0; this.p = new Map(); this.w = []; ws.addEventListener('message', (ev) => { const m = JSON.parse(ev.data); if (m.id && this.p.has(m.id)) { const { res, rej } = this.p.get(m.id); this.p.delete(m.id); m.error ? rej(new Error(m.error.message)) : res(m.result); } else if (m.method) this.w = this.w.filter((x) => !(x.method === m.method && (x.res(m.params), true))); }); }
  send(method, params = {}) { const id = ++this.id; this.ws.send(JSON.stringify({ id, method, params })); return new Promise((res, rej) => this.p.set(id, { res, rej })); }
  once(method) { return new Promise((res) => this.w.push({ method, res })); }
  async eval(e) { const r = await this.send('Runtime.evaluate', { expression: e, awaitPromise: true, returnByValue: true }); if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description); return r.result.value; } }
try {
  const p = await port();
  for (const [name, url, w, h, call, isSite] of JOBS) {
    const t = await (await fetch(`http://127.0.0.1:${p}/json/new?about:blank`, { method: 'PUT' })).json();
    const ws = new WebSocket(t.webSocketDebuggerUrl); await new Promise((r) => ws.addEventListener('open', r));
    const page = new Page(ws);
    try {
      await page.send('Page.enable');
      await page.send('Emulation.setDeviceMetricsOverride', { width: w, height: h, deviceScaleFactor: 2, mobile: w < 640 });
      await page.send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }, { name: 'prefers-color-scheme', value: 'light' }] });
      const l = page.once('Page.loadEventFired'); await page.send('Page.navigate', { url }); await l; await sleep(900);
      await page.eval("document.documentElement.style.scrollBehavior='auto'");
      await page.eval(HIDE); await page.eval(MOCKJS + ';true');
      const r = await page.eval(call + ";'ok'");
      await page.eval('document.fonts.ready.then(()=>true)'); await sleep(isSite ? 500 : 300);
      const shot = await page.send('Page.captureScreenshot', { format: 'png' });
      writeFileSync(join(out, name + '.png'), Buffer.from(shot.data, 'base64'));
      console.log('ok', name, r);
    } catch (e) { console.error('ÉCHEC', name, e.message); }
    ws.close();
  }
} finally { chrome.kill(); await sleep(200); rmSync(profile, { recursive: true, force: true }); }
