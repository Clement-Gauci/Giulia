// Audit d'accessibilité en lecture : node audit.mjs <base> <outdir>
import { spawn } from 'node:child_process';
import { mkdtempSync, readFileSync, writeFileSync, existsSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const AXE = readFileSync(join(HERE, 'vendor/axe.min.js'), 'utf8');
const [base, out] = process.argv.slice(2);
const PAGES = (process.env.PAGES || '/,/contact,/nos-pizzas,/nos-pizzas/margherita,/mentions-legales').split(',');
const WIDTHS = (process.env.WIDTHS || '375,1280').split(',').map(Number);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const profile = mkdtempSync(join(tmpdir(), 'a11y-chrome-'));
const chrome = spawn('google-chrome-stable', ['--headless=new', '--disable-gpu', '--hide-scrollbars', '--no-first-run',
  '--lang=fr-FR', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank'], { stdio: 'ignore' });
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

// Contrôles maison exécutés dans la page
const CHECKS = String.raw`(async () => {
  const lum = (r,g,b) => { const f = (c) => { c/=255; return c<=0.03928? c/12.92 : Math.pow((c+0.055)/1.055,2.4); }; return 0.2126*f(r)+0.7152*f(g)+0.0722*f(b); };
  const parse = (s) => { const m = s.match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[ ,\/]+/).filter(Boolean).map(Number); return {r:p[0],g:p[1],b:p[2],a:p.length>3?p[3]:1}; };
  const sel = (e) => { if (e.id) return '#'+e.id; let s = e.tagName.toLowerCase(); if (e.classList.length) s += '.'+[...e.classList].slice(0,2).join('.'); const p = e.parentElement; return (p && p !== document.body ? sel(p)+' > ' : '') + s; };
  const vis = (e) => { const r = e.getBoundingClientRect(); const cs = getComputedStyle(e); return r.width>0 && r.height>0 && cs.visibility!=='hidden' && cs.display!=='none' && +cs.opacity>0; };
  // tabulation
  const focusables = [...document.querySelectorAll('a[href],button,input,select,textarea,summary,[tabindex]')].filter(e => !e.disabled && e.tabIndex>=0 && vis(e) && e.type!=='hidden');
  const posTab = [...document.querySelectorAll('[tabindex]')].filter(e=>e.tabIndex>0).map(sel);
  const order = focusables.map(e => ({ sel: sel(e), name: (e.getAttribute('aria-label')||e.innerText||e.value||e.title||e.querySelector('img')?.alt||'').trim().replace(/\s+/g,' ').slice(0,60), y: Math.round(e.getBoundingClientRect().top+scrollY) }));
  // ordre visuel vs DOM : sauts vers le haut > 200 px
  const jumps = []; for (let i=1;i<order.length;i++) if (order[i].y < order[i-1].y - 200) jumps.push(order[i-1].sel+' → '+order[i].sel+' ('+order[i-1].y+'→'+order[i].y+')');
  // focus visible : comparer styles avant/après focus clavier simulé
  const noFocus = [];
  for (const e of focusables) { const before = getComputedStyle(e); const b = [before.outlineStyle, before.outlineWidth, before.boxShadow, before.backgroundColor, before.borderColor, before.textDecorationLine].join('|');
    e.focus({ focusVisible: true }); const a = getComputedStyle(e); const af = [a.outlineStyle, a.outlineWidth, a.boxShadow, a.backgroundColor, a.borderColor, a.textDecorationLine].join('|');
    const outlineOk = a.outlineStyle !== 'none' && parseFloat(a.outlineWidth) > 0;
    if (!outlineOk && b === af) noFocus.push(sel(e)); e.blur(); }
  // cibles tactiles
  const small = []; if (innerWidth < 640) for (const e of focusables) { const r = e.getBoundingClientRect(); const inline = getComputedStyle(e).display==='inline' && e.closest('p,li,dd,td'); if ((r.width<24||r.height<24) && !inline) small.push(sel(e)+' '+Math.round(r.width)+'×'+Math.round(r.height)); else if ((r.width<44||r.height<44) && !inline) small.push('(<44) '+sel(e)+' '+Math.round(r.width)+'×'+Math.round(r.height)); }
  // images
  const imgs = [...document.querySelectorAll('img,svg,[role=img]')].filter(vis).map(e => ({ sel: sel(e), alt: e.tagName==='IMG' ? e.getAttribute('alt') : (e.getAttribute('aria-label') || (e.getAttribute('aria-hidden')==='true' ? '(aria-hidden)' : null)), src: (e.currentSrc||'').split('/').pop() }));
  // titres et repères
  const heads = [...document.querySelectorAll('h1,h2,h3,h4,h5,h6')].map(h => h.tagName+' '+h.innerText.trim().replace(/\s+/g,' ').slice(0,70));
  const landmarks = [...document.querySelectorAll('header,nav,main,footer,aside,[role=banner],[role=navigation],[role=main],[role=contentinfo],[role=region]')].map(e => e.tagName.toLowerCase()+(e.getAttribute('aria-label')?' «'+e.getAttribute('aria-label')+'»':''));
  const skip = [...document.querySelectorAll('a[href^="#"]')].slice(0,3).map(a=>a.innerText.trim()+' → '+a.getAttribute('href'));
  return { lang: document.documentElement.lang, title: document.title, posTab, order, jumps, noFocus, small, imgs, heads, landmarks, skip, zoom: document.querySelector('meta[name=viewport]')?.content };
})()`;

const results = {};
try {
  const p = await port();
  for (const w of WIDTHS) for (const path of PAGES) {
    const t = await (await fetch(`http://127.0.0.1:${p}/json/new?about:blank`, { method: 'PUT' })).json();
    const ws = new WebSocket(t.webSocketDebuggerUrl); await new Promise((r) => ws.addEventListener('open', r));
    const page = new Page(ws);
    try {
      await page.send('Page.enable');
      await page.send('Emulation.setDeviceMetricsOverride', { width: w, height: w < 640 ? 812 : 800, deviceScaleFactor: 1, mobile: w < 640 });
      const l = page.once('Page.loadEventFired'); await page.send('Page.navigate', { url: base + path }); await l; await sleep(1200);
      await page.eval(AXE + ';true');
      const axe = await page.eval(`axe.run(document, { runOnly: ['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa','best-practice'], resultTypes: ['violations','incomplete'] }).then(r => ({ v: r.violations.map(x => ({ id: x.id, impact: x.impact, help: x.help, n: x.nodes.length, nodes: x.nodes.slice(0,6).map(n => ({ t: n.target.join(' '), s: n.failureSummary?.split('\\n').slice(1,3).join(' ') })) })), inc: r.incomplete.filter(x=>x.id==='color-contrast').map(x => ({ id: x.id, n: x.nodes.length, nodes: x.nodes.slice(0,8).map(n => n.target.join(' ')) })) }))`);
      const own = await page.eval(CHECKS);
      if (process.env.KBD) {
        const stops = [];
        for (let i = 0; i < +process.env.KBD; i++) {
          await page.send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
          await page.send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
          await sleep(60);
          const info = await page.eval(`(() => { const e = document.activeElement; if (!e || e === document.body) return null; document.documentElement.style.scrollBehavior='auto'; e.scrollIntoView({block:'center', behavior:'instant'}); const r = e.getBoundingClientRect(); const c = getComputedStyle(e); return { t: (e.innerText || e.getAttribute('aria-label') || e.name || e.id || '').trim().replace(/\s+/g,' ').slice(0,50), tag: e.tagName, outline: c.outlineStyle + ' ' + c.outlineWidth + ' ' + c.outlineColor, fv: e.matches(':focus-visible'), x: r.x, y: r.y, w: r.width, h: r.height }; })()`);
          if (!info) { stops.push(null); continue; }
          await sleep(40);
          const pad = 10; const clip = { x: Math.max(0, info.x - pad), y: Math.max(0, info.y - pad), width: Math.min(w, info.w + 2 * pad), height: Math.min(300, info.h + 2 * pad), scale: 1 };
          const sh = await page.send('Page.captureScreenshot', { format: 'png', clip });
          writeFileSync(join(out, `kbd-${w}${path.replace(/\//g, '_')}-${String(i).padStart(2, '0')}.png`), Buffer.from(sh.data, 'base64'));
          stops.push(info);
        }
        own.kbd = stops;
      }
      let ax = null;
      if (w === 375 && (path === '/' || path === '/contact')) {
        await page.send('Accessibility.enable');
        const tree = await page.send('Accessibility.getFullAXTree');
        ax = tree.nodes.filter(n => !n.ignored && n.role && !['generic','none','InlineTextBox','StaticText','LineBreak','paragraph','RootWebArea','list','listitem'].includes(n.role.value)).map(n => `${n.role.value}: ${(n.name?.value || '').replace(/\s+/g,' ').slice(0,80)}`);
      }
      const shot = await page.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
      writeFileSync(join(out, `${w}${path.replace(/\//g, '_') || '_'}.png`), Buffer.from(shot.data, 'base64'));
      results[`${w} ${path}`] = { axe, own, ax };
      console.log('ok', w, path, axe.v.length, 'violations');
    } catch (e) { console.error('ÉCHEC', w, path, e.message); }
    finally { ws.close(); }
  }
} finally { chrome.kill(); await sleep(200); rmSync(profile, { recursive: true, force: true }); }
writeFileSync(join(out, 'results.json'), JSON.stringify(results, null, 1));
