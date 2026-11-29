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
const JOBS = [];
const add = (id, url, call, widths, hs = {}, site = false) => widths.forEach((w) => JOBS.push([`${id}-${w}`, url, w === 375 ? 390 : 1280, hs[w] || (w === 375 ? 844 : 800), call, site]));
add('CNT04v2-A-liste', dash + D + 'fermetures/liste', 'MOCK.closuresList()', [375, 1280]);
add('CNT04v2-B-vide', dash + D + 'fermetures/liste', 'MOCK.closuresEmpty()', [375, 1280]);
add('CNT04v2-C-ajout-ferme', dash + D + 'fermetures/ajout', 'MOCK.closuresClosed()', [375, 1280]);
add('CNT04v2-D-ajout-special', dash + D + 'fermetures/ajout', 'MOCK.closuresSpecial()', [375, 1280], { 375: 980, 1280: 860 });
add('CNT04v2-E-special-2-creneaux', dash + D + 'fermetures/ajout', 'MOCK.closuresSpecialTwo()', [375, 1280], { 375: 1040, 1280: 900 });
add('CNT04v2-F-erreur-creneau', dash + D + 'fermetures/ajout', 'MOCK.closuresSpecialError()', [375, 1280], { 375: 1180, 1280: 980 });
add('CNT04v2-G-erreur-fermeture', dash + D + 'fermetures/ajout', 'MOCK.closuresConflict()', [375, 1280], { 375: 980, 1280: 860 });
add('PUB-HX-accueil', site + '/', "MOCK.publicBox('A')", [375, 1280], {}, true);
add('PUB-HX-contact', site + '/contact', "MOCK.publicBox('A')", [375, 1280], {}, true);
add('CNT01-K-bouton', dash + D + 'pizzas/liste', 'MOCK.pizzasHead()', [375, 1280], { 375: 600 });
add('CNT01-K-categories', dash + D + 'pizzas/liste', 'MOCK.categories(false)', [375, 1280], { 375: 1000 });
add('CNT01-K-non-vide', dash + D + 'pizzas/liste', 'MOCK.categories(true)', [375, 1280], { 375: 1000 });
add('CNT01-K-nouvelle-erreur', dash + D + 'pizzas/liste', 'MOCK.categoriesNew()', [375, 1280], { 375: 1000 });
add('CNT01-K-maximum', dash + D + 'pizzas/liste', 'MOCK.categoriesMax()', [375, 1280], { 375: 1000 });
add('CNT01-R-bouton', dash + D + 'pizzas/liste', 'MOCK.pizzasReorderButton()', [375, 1280]);
add('CNT01-R-reordonner', dash + D + 'pizzas/liste', 'MOCK.pizzasReorder()', [375, 1280], { 375: 1000, 1280: 860 });
add('CNT07v2-A-replies', dash + D + 'supplements/liste', 'MOCK.supplementsCollapsed()', [375, 1280], { 375: 900, 1280: 800 });
add('CNT07v2-B-deplie', dash + D + 'supplements/liste', 'MOCK.supplements()', [375, 1280], { 375: 1250, 1280: 900 });
add('CNT07v2-C-ajout-element', dash + D + 'supplements/liste', 'MOCK.supplementsAdd()', [375, 1280], { 375: 1300, 1280: 940 });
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
