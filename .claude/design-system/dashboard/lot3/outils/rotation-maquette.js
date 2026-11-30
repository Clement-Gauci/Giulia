(() => {
  const ccw = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>';
  const cw = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/></svg>';
  const css = document.createElement('style');
  css.textContent = `.ui-crop-tools { display: flex; align-items: flex-end; gap: 12px; }
  .ui-crop-tools > .ui-field { flex: 1; min-width: 0; }
  .ui-crop-rotate { display: flex; gap: 4px; }
  .ui-crop-rotate .ui-icon-btn { width: 44px; height: 44px; border: 1px solid var(--ui-input); background: var(--ui-background); }
  @media (min-width: 640px) { .ui-crop-rotate .ui-icon-btn { width: 40px; height: 40px; } }
  .ui-crop img { transition: rotate .2s ease; }`;
  document.head.appendChild(css);
  const zoom = document.querySelector('[data-crop-zoom]').closest('.ui-field');
  const wrap = document.createElement('div'); wrap.className = 'ui-crop-tools';
  zoom.before(wrap); wrap.appendChild(zoom);
  wrap.insertAdjacentHTML('beforeend', `<div class="ui-crop-rotate" role="group" aria-label="Rotation"><button class="ui-icon-btn" type="button" aria-label="Tourner à gauche (90°)" data-crop-rotate="-90">${ccw}</button><button class="ui-icon-btn" type="button" aria-label="Tourner à droite (90°)" data-crop-rotate="90">${cw}</button></div>`);
  const area = document.querySelector('[data-crop-area]');
  area.setAttribute('aria-label', area.getAttribute('aria-label') + ', R pour tourner');
  const desc = document.querySelector('[data-crop-desc]');
  if (window.__ROT) {
    document.querySelector('[data-crop-img]').style.rotate = `${window.__ROT}deg`; document.querySelector("[data-crop-img]").style.transformOrigin = "50% 50%";
    document.querySelectorAll('.sf-toolbar').forEach((e) => e.remove());
  }
  return 'ok';
})()
