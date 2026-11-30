import { spawn } from 'node:child_process'; import { mkdtempSync, readFileSync, existsSync, rmSync } from 'node:fs'; import { tmpdir } from 'node:os'; import { join } from 'node:path';
const sleep=(ms)=>new Promise(r=>setTimeout(r,ms));
const AXE=readFileSync('/srv/http/giulia-pizza-gorges.local/.claude/worktrees/design/.claude/design-system/tools/audit-a11y/vendor/axe.min.js','utf8');
const files=process.argv.slice(2);
const prof=mkdtempSync(join(tmpdir(),'ax-')); const ch=spawn('google-chrome-stable',['--headless=new','--disable-gpu','--remote-debugging-port=0',`--user-data-dir=${prof}`,'about:blank'],{stdio:'ignore'});
let p; for(let i=0;i<100;i++){const f=join(prof,'DevToolsActivePort'); if(existsSync(f)){p=readFileSync(f,'utf8').split('\n')[0]; if(p)break;} await sleep(100);}
for (const f of files) for (const w of [375,768,1280]) {
 const t=await (await fetch(`http://127.0.0.1:${p}/json/new?about:blank`,{method:'PUT'})).json(); const ws=new WebSocket(t.webSocketDebuggerUrl); await new Promise(r=>ws.addEventListener('open',r));
 let id=0; const pend=new Map(); ws.addEventListener('message',e=>{const m=JSON.parse(e.data); if(m.id&&pend.has(m.id)){pend.get(m.id)(m.result);pend.delete(m.id);}});
 const send=(method,params={})=>new Promise(r=>{const i=++id; pend.set(i,r); ws.send(JSON.stringify({id:i,method,params}));});
 const ev=async(e)=>(await send('Runtime.evaluate',{expression:e,awaitPromise:true,returnByValue:true})).result.value;
 await send('Emulation.setDeviceMetricsOverride',{width:w,height:860,deviceScaleFactor:1,mobile:w<640}); await send('Page.navigate',{url:'https://giulia-pizza-gorges.fr'+(process.env.P||'/')}); await sleep(2500);
 const css=f==='-'?'':readFileSync(f,'utf8');
 await ev(`(()=>{const s=document.createElement('style');s.textContent=${JSON.stringify(css)};document.head.appendChild(s);return 1})()`); await sleep(1500);
 await ev(AXE+';1');
 const r=await ev(`axe.run(document,{runOnly:['wcag2a','wcag2aa','wcag21a','wcag21aa','wcag22aa']}).then(r=>JSON.stringify(r.violations.map(v=>v.id+' ×'+v.nodes.length+' '+v.nodes.slice(0,3).map(n=>n.target.join(' ').slice(-40)+' '+(n.any[0]&&n.any[0].data&&n.any[0].data.contrastRatio||'')).join(' | '))))`);
 console.log(f, w, r); ws.close(); }
ch.kill(); await sleep(200); rmSync(prof,{recursive:true,force:true});
