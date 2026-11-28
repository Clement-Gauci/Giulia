// Avant / après des corrections visuelles d'accessibilité : node avant-apres.mjs <base> <outdir>
import { spawn } from 'node:child_process';
import { mkdtempSync, readFileSync, writeFileSync, existsSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const [base, out] = process.argv.slice(2);
const CSS = readFileSync(process.env.CSS || new URL('../../site/avant-apres-a11y/apres.css', import.meta.url), 'utf8');
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const profile = mkdtempSync(join(tmpdir(), 'aa-chrome-'));
const chrome = spawn('google-chrome-stable', ['--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run',
  '--force-color-profile=srgb', '--lang=fr-FR', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank'], { stdio: 'ignore' });
async function port() { const f = join(profile, 'DevToolsActivePort'); for (let i = 0; i < 100; i++) { if (existsSync(f)) { const p = readFileSync(f, 'utf8').split('\n')[0]; if (p) return p; } await sleep(100); } throw new Error('chrome'); }
class Page {
  constructor(ws) { this.ws = ws; this.id = 0; this.p = new Map(); this.w = [];
    ws.addEventListener('message', (ev) => { const m = JSON.parse(ev.data);
      if (m.id && this.p.has(m.id)) { const { res, rej } = this.p.get(m.id); this.p.delete(m.id); m.error ? rej(new Error(m.error.message)) : res(m.result); }
      else if (m.method) this.w = this.w.filter((x) => !(x.method === m.method && (x.res(m.params), true))); }); }
  send(method, params = {}) { const id = ++this.id; this.ws.send(JSON.stringify({ id, method, params })); return new Promise((res, rej) => this.p.set(id, { res, rej })); }
  once(method, t = 30000) { return new Promise((res, rej) => { const x = { method, res }; this.w.push(x); setTimeout(() => rej(new Error(method)), t); }); }
  async eval(e) { const r = await this.send('Runtime.evaluate', { expression: e, awaitPromise: true, returnByValue: true }); if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || 'js'); return r.result.value; }
}
const tab = async (page, n) => { for (let i = 0; i < n; i++) { await page.send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 }); await page.send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 }); await sleep(30); } };

// jobs : pleine page + zooms (sélecteur, marge, action de focus)
const FULL = [['/', 'accueil'], ['/contact', 'contact'], ['/mentions-legales', 'mentions']];
const ZOOMS = [
  { id: 'statut', path: '/', sel: '[data-live-status-target="label"]', up: 1, pad: 16 },
  { id: 'marque', path: '/', sel: '.brand', pad: 12 },
  { id: 'liens', path: '/', sel: '.link-list', pad: 10 },
  { id: 'cookies', path: '/', sel: '.cookie-banner', pad: 8 },
  { id: 'formulaire', path: '/contact', sel: '.panel--form', pad: 8 },
  { id: 'focus-champ', path: '/contact', sel: '#contact_name', up: 1, pad: 26, tabTo: '#contact_name' },
  { id: 'focus-lien', path: '/', sel: 'nav.nav', pad: 16, tabTo: 'nav.nav a' },
  { id: 'focus-sombre', path: '/', sel: '.featured__cta', pad: 40, tabTo: '.featured__cta' },
  { id: 'mentions-texte', path: '/mentions-legales', sel: '.legal-list section:nth-of-type(2)', pad: 8 },
  { id: 'mentions-lignes', path: '/mentions-legales', sel: '.legal-list section:nth-of-type(1)', pad: 8 },
  { id: 'pizza-carte', path: '/nos-pizzas', sel: '.legend', pad: 10 },
];

async function open(p, path, w, scale, after) {
  const t = await (await fetch(`http://127.0.0.1:${p}/json/new?about:blank`, { method: 'PUT' })).json();
  const ws = new WebSocket(t.webSocketDebuggerUrl); await new Promise((r) => ws.addEventListener('open', r));
  const page = new Page(ws);
  await page.send('Page.enable');
  await page.send('Emulation.setDeviceMetricsOverride', { width: w, height: w < 640 ? 812 : 800, deviceScaleFactor: scale, mobile: w < 640 });
  await page.send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
  await page.send('Emulation.setTimezoneOverride', { timezoneId: 'Europe/Paris' }).catch(() => {});
  const l = page.once('Page.loadEventFired'); await page.send('Page.navigate', { url: base + path }); await l;
  await page.eval(`document.documentElement.style.scrollBehavior='auto'; document.fonts.ready.then(()=>true)`);
  if (after) await page.eval(`(()=>{const s=document.createElement('style');s.textContent=${JSON.stringify(CSS)};document.head.appendChild(s);return true})()`);
  await sleep(800);
  return { page, close: () => { ws.close(); return fetch(`http://127.0.0.1:${p}/json/close/${t.id}`).catch(() => {}); } };
}

try {
  const p = await port();
  if (!process.env.SKIPFULL) for (const [path, name] of FULL) for (const w of [375, 1280]) for (const after of [false, true]) {
    const { page, close } = await open(p, path, w, 1, after);
    const h = await page.eval('Math.ceil(document.documentElement.scrollHeight)');
    const shot = await page.send('Page.captureScreenshot', { format: 'jpeg', quality: 82, captureBeyondViewport: true, clip: { x: 0, y: 0, width: w, height: Math.min(h, 6000), scale: 1 } });
    writeFileSync(join(out, `${name}-${w}-${after ? 'apres' : 'avant'}.jpg`), Buffer.from(shot.data, 'base64'));
    console.log('ok', name, w, after); await close();
  }
  for (const z of ZOOMS) for (const after of [false, true]) {
    const { page, close } = await open(p, z.path, 1280, 2, after);
    if (z.tabTo) {
      for (let i = 0; i < 40; i++) { await tab(page, 1); if (await page.eval(`document.activeElement && document.activeElement.matches(${JSON.stringify(z.tabTo)})`)) break; }
    }
    const r = await page.eval(`(()=>{const e=document.querySelector(${JSON.stringify(z.sel)}); if(!e) return null; e.scrollIntoView({block:'center',behavior:'instant'}); let el=e; for(let i=0;i<(${z.up||0});i++) el=el.parentElement; const b=el.getBoundingClientRect(); return {x:b.x+scrollX,y:b.y+scrollY,w:b.width,h:b.height, c: getComputedStyle(document.querySelector('.brand__kicker')||document.body).color, m: getComputedStyle(document.documentElement).getPropertyValue('--sand')};})()`);
    if (!r) { console.log('absent', z.id); await close(); continue; }
    await sleep(150);
    const pad = z.pad || 8;
    const clip = { x: Math.max(0, r.x - pad), y: Math.max(0, r.y - pad), width: Math.min(1280, r.w + 2 * pad), height: Math.min(700, r.h + 2 * pad), scale: 1 };
    const shot = await page.send('Page.captureScreenshot', { format: 'png', clip });
    writeFileSync(join(out, `zoom-${z.id}-${after ? 'apres' : 'avant'}.png`), Buffer.from(shot.data, 'base64'));
    console.log('ok', z.id, after, r.c, r.m); await close();
  }
} finally { chrome.kill(); await sleep(200); rmSync(profile, { recursive: true, force: true }); }
