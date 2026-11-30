// Captures pleine page de l'accueil public, avec une feuille de direction injectée (lecture seule).
// node dir.mjs <url> <outdir> <nom> <css|-> [largeurs]
import { spawn } from 'node:child_process';
import { mkdtempSync, readFileSync, existsSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const [url, out, name, cssPath, widthsArg] = process.argv.slice(2);
const CSS = cssPath && cssPath !== '-' ? readFileSync(cssPath, 'utf8') : '';
const widths = (widthsArg || '375,1280').split(',').map(Number);
const profile = mkdtempSync(join(tmpdir(), 'dir-'));
const chrome = spawn('google-chrome-stable', ['--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run', '--force-color-profile=srgb', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank'], { stdio: 'ignore', env: { ...process.env, LANG: 'fr_FR.UTF-8', LC_ALL: 'fr_FR.UTF-8' } });
async function port() { const f = join(profile, 'DevToolsActivePort'); for (let i = 0; i < 100; i++) { if (existsSync(f)) { const p = readFileSync(f, 'utf8').split('\n')[0]; if (p) return p; } await sleep(100); } }
class Page { constructor(ws) { this.ws = ws; this.id = 0; this.p = new Map(); this.w = []; ws.addEventListener('message', (ev) => { const m = JSON.parse(ev.data); if (m.id && this.p.has(m.id)) { const { res, rej } = this.p.get(m.id); this.p.delete(m.id); m.error ? rej(new Error(m.error.message)) : res(m.result); } else if (m.method) this.w = this.w.filter((x) => !(x.method === m.method && (x.res(m.params), true))); }); }
  send(method, params = {}) { const id = ++this.id; this.ws.send(JSON.stringify({ id, method, params })); return new Promise((res, rej) => this.p.set(id, { res, rej })); }
  once(method) { return new Promise((res) => this.w.push({ method, res })); }
  async eval(e) { const r = await this.send('Runtime.evaluate', { expression: e, awaitPromise: true, returnByValue: true }); if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description); return r.result.value; } }
try {
  const p = await port();
  for (const w of widths) {
    const t = await (await fetch(`http://127.0.0.1:${p}/json/new?about:blank`, { method: 'PUT' })).json();
    const ws = new WebSocket(t.webSocketDebuggerUrl); await new Promise((r) => ws.addEventListener('open', r));
    const page = new Page(ws);
    await page.send('Page.enable');
    await page.send('Emulation.setDeviceMetricsOverride', { width: w, height: w < 640 ? 812 : 860, deviceScaleFactor: 2, mobile: w < 640 });
    await page.send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }, { name: 'prefers-color-scheme', value: 'light' }] });
    const l = page.once('Page.loadEventFired'); await page.send('Page.navigate', { url }); await l; await sleep(800);
    // Le bandeau cookies est retiré des captures (identique dans toutes les directions).
    await page.eval("document.querySelectorAll('.cookie-zone, .sf-toolbar').forEach(e=>e.remove()); document.documentElement.style.scrollBehavior='auto'; document.querySelectorAll('img[loading=lazy]').forEach(i=>i.loading='eager'); true");
    if (CSS) await page.eval(`(()=>{const s=document.createElement('style');s.id='direction';s.textContent=${JSON.stringify(CSS)};document.head.appendChild(s);return true})()`);
    await sleep(1200); await page.eval('document.fonts.ready.then(()=>true)');
    const h = await page.eval('Math.ceil(document.documentElement.scrollHeight)');
    const info = await page.eval('JSON.stringify({overflow: document.documentElement.scrollWidth - innerWidth, h: document.documentElement.scrollHeight})');
    const shot = await page.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true, clip: { x: 0, y: 0, width: w, height: Math.min(h, 7000), scale: 1 } });
    writeFileSync(join(out, `${name}-${w}.png`), Buffer.from(shot.data, 'base64'));
    console.log('ok', name, w, info);
    ws.close();
  }
} finally { chrome.kill(); await sleep(200); rmSync(profile, { recursive: true, force: true }); }
