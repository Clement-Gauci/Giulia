#!/usr/bin/env node
// Pilote Chrome sans interface par le protocole DevTools (Node 22+, sans dépendance).
// Usage : node capture.mjs <jobs.json>
// jobs.json : { "chrome": "google-chrome-stable", "cookies": [{name, value, domain, path}],
//               "jobs": [{ "url", "width", "height", "out", "steps": [...] }] }
// Étapes possibles (dans l'ordre) :
//   {"fill": "<sélecteur>", "value": "…"}   remplit un champ (événements input et change)
//   {"click": "<sélecteur>"}                 clic DOM sur l'élément
//   {"submit": "<sélecteur de formulaire>"}  envoie le formulaire sans validation du navigateur
//   {"waitFor": "<sélecteur>", "timeout": ms} attend un élément (10 s par défaut)
//   {"goto": "<URL>"}                       ouvre une URL et attend son chargement
//   {"waitNav": true}                        attend le chargement de la page suivante
//   {"wait": ms}                             pause
//   {"eval": "<expression JS>"}              exécute du JS dans la page
//   {"focus": "<sélecteur>"}                 donne le focus (état « focus » des maquettes)
//   {"repeat": n, "steps": [...]}            répète un bloc d'étapes
// Les animations sont figées (prefers-reduced-motion: reduce) pour des captures stables.
import { spawn } from 'node:child_process';
import { mkdtempSync, readFileSync, writeFileSync, existsSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const cfg = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const profile = mkdtempSync(join(tmpdir(), 'recette-chrome-'));
const chrome = spawn(cfg.chrome || 'google-chrome-stable', [
  '--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--no-default-browser-check',
  '--force-color-profile=srgb', '--lang=fr-FR', '--ignore-certificate-errors', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank',
], { stdio: 'ignore', env: { ...process.env, LANG: 'fr_FR.UTF-8', LC_ALL: 'fr_FR.UTF-8', LANGUAGE: 'fr' } });

async function devtoolsPort() {
  const file = join(profile, 'DevToolsActivePort');
  for (let i = 0; i < 100; i++) {
    if (existsSync(file)) { const p = readFileSync(file, 'utf8').split('\n')[0]; if (p) return p; }
    await sleep(100);
  }
  throw new Error('Chrome ne répond pas (DevToolsActivePort absent).');
}

class Page {
  constructor(ws) { this.ws = ws; this.id = 0; this.pending = new Map(); this.waiters = [];
    ws.addEventListener('message', (ev) => {
      const m = JSON.parse(ev.data);
      if (m.id && this.pending.has(m.id)) { const { res, rej } = this.pending.get(m.id); this.pending.delete(m.id); m.error ? rej(new Error(m.error.message)) : res(m.result); }
      else if (m.method) this.waiters = this.waiters.filter((w) => !(w.method === m.method && (w.res(m.params), true)));
    }); }
  send(method, params = {}) { const id = ++this.id; this.ws.send(JSON.stringify({ id, method, params })); return new Promise((res, rej) => this.pending.set(id, { res, rej })); }
  once(method, timeout = 15000) { return new Promise((res, rej) => { const w = { method, res }; this.waiters.push(w); setTimeout(() => { this.waiters = this.waiters.filter((x) => x !== w); rej(new Error(`délai dépassé : ${method}`)); }, timeout); }); }
  async eval(expr) { const r = await this.send('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true }); if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || 'erreur JS'); return r.result.value; }
}

const q = (s) => JSON.stringify(s);
async function step(page, s) {
  if (s.repeat) { for (let i = 0; i < s.repeat; i++) for (const x of s.steps) await step(page, x); return; }
  if (s.fill) return page.eval(`(() => { const e = document.querySelector(${q(s.fill)}); if (!e) throw new Error('introuvable : ' + ${q(s.fill)}); e.focus(); e.value = ${q(s.value ?? '')}; e.dispatchEvent(new Event('input', {bubbles: true})); e.dispatchEvent(new Event('change', {bubbles: true})); })()`);
  if (s.focus) return page.eval(`document.querySelector(${q(s.focus)})?.focus()`);
  if (s.click) { const nav = s.nav ? page.once('Page.loadEventFired') : null; await page.eval(`(() => { const e = document.querySelector(${q(s.click)}); if (!e) throw new Error('introuvable : ' + ${q(s.click)}); e.click(); })()`); if (nav) await nav; return; }
  if (s.submit) { const nav = page.once('Page.loadEventFired'); await page.eval(`(() => { const f = document.querySelector(${q(s.submit)}); if (!f) throw new Error('introuvable : ' + ${q(s.submit)}); f.noValidate = true; f.requestSubmit ? f.requestSubmit() : f.submit(); })()`); return nav; }
  if (s.goto) { const nav = page.once('Page.loadEventFired', 30000); await page.send('Page.navigate', { url: s.goto }); return nav; }
  if (s.waitNav) return page.once('Page.loadEventFired');
  if (s.waitFor) { const t0 = Date.now(); while (!(await page.eval(`!!document.querySelector(${q(s.waitFor)})`))) { if (Date.now() - t0 > (s.timeout || 10000)) throw new Error('introuvable : ' + s.waitFor); await sleep(100); } return; }
  if (s.wait) return sleep(s.wait);
  if (s.eval) return page.eval(s.eval);
  throw new Error('étape inconnue : ' + JSON.stringify(s));
}

let code = 0;
try {
  const port = await devtoolsPort();
  for (const job of cfg.jobs) {
    const target = await (await fetch(`http://127.0.0.1:${port}/json/new?about:blank`, { method: 'PUT' })).json();
    const ws = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((r, j) => { ws.addEventListener('open', r); ws.addEventListener('error', j); });
    const page = new Page(ws);
    try {
      await page.send('Page.enable');
      await page.send('Emulation.setDeviceMetricsOverride', { width: job.width, height: job.height, deviceScaleFactor: 1, mobile: job.width < 640 });
      await page.send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }, { name: 'prefers-color-scheme', value: 'light' }] });
      await page.send('Emulation.setTimezoneOverride', { timezoneId: 'Europe/Paris' }).catch(() => {});
      for (const c of cfg.cookies || []) await page.send('Network.setCookie', c);
      const loaded = page.once('Page.loadEventFired', 30000);
      await page.send('Page.navigate', { url: job.url });
      await loaded;
      for (const s of job.steps || []) await step(page, s);
      await page.eval('document.fonts ? document.fonts.ready.then(() => true) : true');
      await sleep(job.settle ?? 300);
      const shot = await page.send('Page.captureScreenshot', { format: 'png', clip: { x: 0, y: 0, width: job.width, height: job.height, scale: 1 } });
      writeFileSync(job.out, Buffer.from(shot.data, 'base64'));
      console.log('ok', job.out);
    } catch (e) { code = 1; console.error('ÉCHEC', job.out, '—', e.message); }
    finally { ws.close(); await fetch(`http://127.0.0.1:${port}/json/close/${target.id}`).catch(() => {}); }
  }
} finally { chrome.kill(); await sleep(200); rmSync(profile, { recursive: true, force: true }); }
process.exit(code);
