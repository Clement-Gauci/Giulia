// Maquettes du lot 3, construites dans les vrais écrans (coquille, CSS et composants réels).
(() => {
  const I = {
    up: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 15-6-6-6 6"/></svg>',
    down: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>',
    sort: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 16 4 4 4-4M7 20V4M21 8l-4-4-4 4M17 4v16"/></svg>',
    plus: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
    pen: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>',
    trash: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/></svg>',
    grip: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/></svg>',
    x: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>',
    chev: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>',
    chevr: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>',
    list: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>',
    info: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>',
    clock: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>',
  };
  // CSS proposé pour le lot 3 (à intégrer au design system si validé)
  const CSS = `

  .ui-reorder-btn { white-space: nowrap; }
  .ui-reorder-bar { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 12px 10px 14px; border-radius: var(--ui-radius-lg); background: var(--ui-hue-terracotta-bg); color: var(--ui-foreground); }
  .ui-reorder-bar p { margin: 0; font-size: 14px; line-height: 20px; }
  .ui-reorder-bar p b { display: block; font-weight: 600; }
  .ui-reorder-bar p span { color: var(--ui-muted-foreground); }
  .ui-row-move { display: none; gap: 2px; }
  .ui-row-move .ui-icon-btn { width: 44px; height: 44px; }
  .ui-row-move .ui-icon-btn[aria-disabled="true"] { opacity: .3; }
  .is-reordering .ui-row { grid-template-columns: 32px 40px minmax(0, 1fr) auto !important; }
  .is-reordering .ui-row .ui-handle { display: grid !important; }
  .is-reordering .ui-row-switch, .is-reordering .ui-row-price, .is-reordering .ui-row-desc { display: none !important; }
  .is-reordering .ui-row-move { display: flex; }
  .is-reordering .ui-row-main { pointer-events: none; }
  .is-reordering .ui-row .ui-tag, .is-reordering .ui-row .ui-badge { display: none; }
  .is-reordering .ui-row.is-moved { background: var(--ui-hue-terracotta-bg); transition: background .6s; }
  .ui-kind { display: inline-flex; align-items: center; gap: 6px; height: 22px; padding: 0 8px; border-radius: 999px; font-size: 12px; font-weight: 500; white-space: nowrap; }
  .ui-kind::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
  .ui-kind--closed { color: var(--ui-hue-prune); background: var(--ui-hue-prune-bg); }
  .ui-kind--special { color: #3f6435; background: var(--ui-hue-sauge-bg); }
  .ui-daterow-title { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 8px; }
  .ui-choice { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; padding: 4px; border-radius: var(--ui-radius-md); background: var(--ui-muted); }
  .ui-choice button { height: 40px; border: 0; border-radius: 6px; background: none; font: 500 14px/20px var(--font-ui); color: var(--ui-muted-foreground); }
  .ui-choice button[aria-pressed="true"] { background: var(--ui-background); color: var(--ui-foreground); box-shadow: var(--ui-shadow-xs); }
  .ui-slots { display: grid; gap: 8px; } .ui-slots-fieldset { border: 0; padding: 0; margin: 0; min-width: 0; display: grid; gap: 8px; } .ui-slot .ui-input { min-width: 0; padding: 0 8px; }
  .ui-slot { display: grid; grid-template-columns: minmax(0,1fr) auto minmax(0,1fr) 44px; align-items: center; gap: 8px; }
  .ui-slot span { color: var(--ui-muted-foreground); font-size: 14px; }
  .ui-minitrack { position: relative; height: 24px; border-radius: 6px; background: repeating-linear-gradient(90deg, var(--ui-muted) 0 1px, transparent 1px 12.5%), var(--ui-canvas); border: 1px solid var(--ui-border); }
  .ui-minitrack i { position: absolute; top: 3px; bottom: 3px; border-radius: 4px; background: linear-gradient(180deg, #5e8c51, var(--ui-hue-sauge)); }
  .ui-minitrack-axis { display: flex; justify-content: space-between; font: 500 11px/16px var(--font-ui-mono); color: var(--ui-muted-foreground); margin-top: 2px; }
  .ui-cat { display: grid; grid-template-columns: 32px 1fr 44px; gap: 8px 8px; align-items: start; padding: 12px 0; border-top: 1px solid var(--ui-border); }
  .ui-cat:first-child { border-top: 0; }
  .ui-cat-fields { display: grid; gap: 8px; }
  .ui-cat-meta { grid-column: 2 / 4; font-size: 13px; color: var(--ui-muted-foreground); margin-top: -2px; }
  .ui-cat .ui-icon-btn[aria-disabled="true"] { opacity: .35; }
  .ui-inline-note { grid-column: 2 / 4; display: flex; gap: 8px; padding: 10px 12px; border-radius: var(--ui-radius-md); background: var(--ui-warning-subtle); color: #7a2e0e; font-size: 13px; line-height: 18px; }
  .ui-inline-note svg { flex: none; width: 16px; height: 16px; color: var(--ui-warning); margin-top: 1px; }
  .ui-suppgroup { border-top: 1px solid var(--ui-border); }
  .ui-suppgroup:first-child { border-top: 0; }
  .ui-suppgroup-row { display: grid; grid-template-columns: 32px 1fr 104px 44px; gap: 8px; align-items: center; padding: 10px 12px 10px 4px; }
  .ui-suppgroup-toggle { grid-column: 2 / 5; display: flex; align-items: center; gap: 8px; min-height: 40px; padding: 0 8px 0 0; border: 0; background: none; font: 400 14px/20px var(--font-ui); color: var(--ui-muted-foreground); text-align: left; }
  .ui-suppgroup-toggle svg { width: 16px; height: 16px; flex: none; color: var(--ui-foreground); }
  .ui-suppgroup-toggle b { font-weight: 500; color: var(--ui-foreground); white-space: nowrap; flex: none; }
  .ui-suppgroup-toggle span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .ui-suppgroup-toggle.is-open svg { transform: rotate(180deg); }
  .ui-suppgroup-items { padding: 0 12px 14px 40px; }
  .ui-suppgroup-items .ui-itemlist { margin: 0; }
  .ui-suppgroup-none { grid-column: 2 / 5; font-size: 13px; color: var(--ui-muted-foreground); padding: 0 0 2px; }
  @media (min-width: 640px) { .ui-slot { grid-template-columns: 140px auto 140px 44px; justify-content: start; } .ui-cat { grid-template-columns: 32px 1fr 1fr 44px; align-items: center; } .ui-cat-fields { display: contents; } .ui-cat-meta { grid-column: 2 / 4; margin: 0; } .ui-inline-note { grid-column: 2 / 5; } .ui-suppgroup-row { grid-template-columns: 32px 1fr 120px 44px; } }
  `;
  const style = () => { const s = document.createElement('style'); s.textContent = CSS; document.head.appendChild(s); };
  const content = () => document.querySelector('.ui-content-narrow');
  const killOverlays = () => document.querySelectorAll('.ui-overlay, .ui-dialog, .ui-sheet, .ui-savebar, .ui-toast').forEach((e) => e.remove());
  const nav = (label) => document.querySelectorAll('.ui-sidebar a, .ui-nav a, nav a').forEach((a) => { if (a.textContent.trim() === 'Fermetures') a.lastChild.textContent = label; });
  const row = (box, boxSub, title, kind, desc) => `<div class="ui-daterow"><span class="ui-datebox"><b>${box}</b><span>${boxSub}</span></span><span class="ui-daterow-main"><span class="ui-daterow-title">${title}${kind === 'f' ? '<span class="ui-kind ui-kind--closed">Fermé</span>' : '<span class="ui-kind ui-kind--special">Horaires spéciaux</span>'}</span><span class="ui-daterow-desc">${desc}</span></span><span class="ui-daterow-actions"><a class="ui-icon-btn" href="#" aria-label="Modifier">${I.pen}</a><a class="ui-icon-btn" href="#" aria-label="Supprimer">${I.trash}</a></span></div>`;
  const closuresList = () => {
    const c = content(); const icon = c.querySelector('.ui-page-icon').outerHTML;
    c.innerHTML = `<div class="ui-page-head" data-hue="p"><div><h1>${icon}Fermetures et jours spéciaux</h1><p>Jours fermés (congés, jours fériés) ou jours aux horaires différents : le site les affiche à la place des horaires habituels.</p></div><a class="ui-btn ui-btn--primary" href="#">${I.plus}Ajouter un jour</a></div>
    <section class="ui-list"><div class="ui-list-head"><h2>À venir</h2><span>3</span></div>
    ${row('24', 'déc.', 'Jeu. 24 décembre', 's', '10:00 – 14:30 · Réveillon')}
    ${row('25', 'déc.', 'Du ven. 25 au sam. 26 décembre', 'f', '2 jours · réouverture le dimanche 27 décembre · Noël')}
    ${row('1er', 'janv.', 'Ven. 1er janvier 2027', 's', '18:00 – 22:00 · Jour de l’an')}
    </section>
    <section class="ui-list"><div class="ui-list-head"><h2>Passés</h2><span>1 · effacés 30 jours après la fin</span></div>
    <div class="ui-daterow is-past"><span class="ui-datebox"><b>11</b><span>nov.</span></span><span class="ui-daterow-main"><span class="ui-daterow-title">Mer. 11 novembre<span class="ui-kind ui-kind--closed">Fermé</span></span><span class="ui-daterow-desc">1 jour · Armistice</span></span><span class="ui-daterow-actions"><a class="ui-icon-btn" href="#" aria-label="Modifier">${I.pen}</a><a class="ui-icon-btn" href="#" aria-label="Supprimer">${I.trash}</a></span></div></section>`;
  };
  const dialog = (special) => {
    const d = document.querySelector('.ui-dialog');
    d.innerHTML = `<h2 id="f-title">${special ? 'Jour aux horaires spéciaux' : 'Nouveau jour fermé'}</h2>
    <div class="ui-choice" role="group" aria-label="Ce jour-là"><button type="button" aria-pressed="${!special}">Fermé</button><button type="button" aria-pressed="${special}">Horaires spéciaux</button></div>
    <div class="ui-grid-2"><label class="ui-field"><span class="ui-label">Du</span><input class="ui-input" type="date" value="${special ? '2026-12-24' : '2026-12-25'}"></label><label class="ui-field"><span class="ui-label">Au (inclus)</span><input class="ui-input" type="date" value="${special ? '2026-12-24' : '2026-12-26'}"></label></div>
    ${special ? `<fieldset class="ui-slots-fieldset"><span class="ui-label-row"><span class="ui-label">Créneaux</span><span class="ui-help">1 à 4</span></span>
      <div class="ui-slots"><div class="ui-slot"><input class="ui-input" type="time" value="10:00" aria-label="Ouverture"><span>à</span><input class="ui-input" type="time" value="14:30" aria-label="Fermeture"><button class="ui-icon-btn" type="button" aria-label="Retirer ce créneau" aria-disabled="true" style="opacity:.35">${I.x}</button></div></div>
      <button class="ui-btn ui-btn--ghost ui-btn--sm" type="button" style="justify-self:start">${I.plus}Ajouter un créneau</button>
      <div aria-hidden="true"><div class="ui-minitrack"><i style="left:41.7%;width:18.75%"></i></div><div class="ui-minitrack-axis"><span>0h</span><span>6h</span><span>12h</span><span>18h</span><span>24h</span></div></div></fieldset>` : ''}
    <label class="ui-field"><span class="ui-label-row"><span class="ui-label">Motif</span><span class="ui-help">Interne, jamais affiché</span></span><input class="ui-input" type="text" value="${special ? 'Réveillon' : 'Noël'}"></label>
    <div class="ui-preview"><span class="ui-preview-label">Ce jour-là, le site affichera</span><div class="ui-preview-box">${special ? '<b>Horaires exceptionnels</b> · jeu. 24 déc. : 10h – 14h30' : '<b>En congés</b> · réouverture le dimanche 27 décembre'}</div></div>
    <div class="ui-dialog-actions"><a class="ui-btn ui-btn--outline" href="#">Annuler</a><button class="ui-btn ui-btn--primary" type="button">${special ? 'Ajouter le jour' : 'Ajouter la fermeture'}</button></div>`;
  };
  const catRow = (title, sub, n, msg) => `<div class="ui-cat"><button class="ui-handle" type="button" aria-label="Déplacer ${title}">${I.grip}</button><div class="ui-cat-fields"><input class="ui-input" type="text" value="${title}" aria-label="Titre" placeholder="Titre de la catégorie"><input class="ui-input" type="text" value="${sub}" aria-label="Surtitre" placeholder="Surtitre (facultatif)"></div><button class="ui-icon-btn" type="button" aria-label="Supprimer ${title}"${n ? ' aria-disabled="true"' : ''}>${I.trash}</button><span class="ui-cat-meta">${n === 0 ? 'Aucune pizza' : n + ' pizzas'}</span>${msg ? `<div class="ui-inline-note" role="status">${I.info}<span>${msg}</span></div>` : ''}</div>`;
  const items = (arr) => `<ul class="ui-itemlist">${arr.map((v) => `<li class="ui-item"><button class="ui-handle" type="button" aria-label="Déplacer ${v}">${I.grip}</button><input class="ui-input" type="text" value="${v}" aria-label="Élément"><button class="ui-icon-btn" type="button" aria-label="Retirer ${v}">${I.x}</button></li>`).join('')}<li><button class="ui-btn ui-btn--ghost ui-btn--sm" type="button">${I.plus}Ajouter un élément</button></li></ul>`;
  const supp = (name, price, els, open) => `<div class="ui-suppgroup"><div class="ui-suppgroup-row"><button class="ui-handle" type="button" aria-label="Déplacer ${name}">${I.grip}</button><input class="ui-input" type="text" value="${name}" aria-label="Nom"><span class="ui-affix"><input class="ui-input" type="text" value="${price}" aria-label="Prix"><span class="ui-affix-text">€</span></span><button class="ui-icon-btn" type="button" aria-label="Retirer ${name}">${I.x}</button>
    ${els.length ? `<button class="ui-suppgroup-toggle${open ? ' is-open' : ''}" type="button" aria-expanded="${open}">${I.chev}<b>${els.length} élément${els.length > 1 ? 's' : ''}</b><span>${open ? '' : els.join(', ')}</span></button>` : `<button class="ui-suppgroup-toggle" type="button" aria-expanded="false">${I.plus}<span>Ajouter des éléments (facultatif)</span></button>`}</div>
    ${open ? `<div class="ui-suppgroup-items">${items(els)}</div>` : ''}</div>`;
  window.MOCK = {
    style, killOverlays,
    closuresList() { style(); killOverlays(); nav('Fermetures et jours spéciaux'); closuresList(); },
    closuresClosed() { style(); nav('Fermetures et jours spéciaux'); closuresList(); dialog(false); },
    closuresSpecial() { style(); nav('Fermetures et jours spéciaux'); closuresList(); dialog(true); },
    pizzasHead() {
      style(); killOverlays();
      const h = document.querySelector('.ui-page-head'); const a = h.querySelector('a.ui-btn');
      const wrap = document.createElement('div'); wrap.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap';
      wrap.innerHTML = `<a class="ui-btn ui-btn--outline" href="#">${I.list}Catégories</a>`; a.before(wrap); wrap.appendChild(a);
    },
    categories(withMsg) {
      this.pizzasHead();
      const sheet = document.createElement('div');
      sheet.innerHTML = `<a class="ui-overlay" href="#" aria-label="Fermer" tabindex="-1"></a><section class="ui-sheet" role="dialog" aria-modal="true" aria-labelledby="cat-t"><div class="ui-sheet-head"><div><h2 id="cat-t">Catégories de la carte</h2><p>Titre et surtitre affichés sur la page « Nos pizzas », dans cet ordre.</p></div><a class="ui-icon-btn" href="#" aria-label="Fermer">${I.x}</a></div>
      <div class="ui-sheet-body"><div>
      ${catRow('Base sauce tomate', 'Base San Marzano', 7, withMsg ? 'Elle contient 7 pizzas : déplacez-les d’abord dans une autre catégorie (ouvrez chaque pizza, champ « Catégorie »), puis supprimez-la.' : '')}
      ${catRow('Base crème fraîche', 'Base crème & mozzarella', 4)}
      ${catRow('Base spéciale', 'Pesto, crème de truffe, pistache', 4)}
      ${catRow('Pizzas du chef', '', 0)}
      </div><button class="ui-btn ui-btn--ghost ui-btn--sm" type="button" style="margin-top:4px">${I.plus}Ajouter une catégorie</button><p class="ui-help" style="margin:4px 0 0">4 catégories sur 8 au plus. Une catégorie ne peut être supprimée que si elle est vide.</p></div>
      <div class="ui-sheet-foot"><span></span><a class="ui-btn ui-btn--outline" href="#">Annuler</a><button class="ui-btn ui-btn--primary" type="button">Enregistrer</button></div></section>`;
      document.querySelector('.ui-main').appendChild(sheet);
    },
    supplements() {
      style(); killOverlays();
      const c = content(); const icon = c.querySelector('.ui-page-icon').outerHTML;
      c.innerHTML = `<div class="ui-page-head" data-hue="a"><div><h1>${icon}Suppléments</h1><p>Un supplément = un nom et un prix, avec, si besoin, la liste des choix possibles (légumes, fromages…). Glissez pour changer l’ordre.</p></div></div>
      <section class="ui-list"><div class="ui-list-head"><h2>Suppléments</h2><span>5 · communs à toutes les pizzas</span></div><div>
      ${supp('Œuf', '1,50', [], false)}
      ${supp('Légumes', '2,00', ['champignons', 'olives taggiasche', 'pommes de terre cuisinées', 'tomates séchées'], true)}
      ${supp('Fromages', '2,50', ['gorgonzola', 'chèvre cendré', 'taleggio', 'scamorza fumée', 'stracciatella'], false)}
      ${supp('Viandes', '3,00', ['jambon', 'jambon de Parme', 'spianata piquante', 'poulet', 'guanciale', 'boulettes de bœuf'], false)}
      ${supp('Burrata', '4,00', [], false)}
      </div><div style="padding:8px 12px 12px"><button class="ui-btn ui-btn--ghost ui-btn--sm" type="button">${I.plus}Ajouter un supplément</button></div></section>`;
    },

    closuresSpecialTwo() { style(); nav('Fermetures et jours spéciaux'); closuresList(); dialog(true);
      const sl = document.querySelector('.ui-slots'); const first = sl.querySelector('.ui-slot');
      first.querySelectorAll('input')[0].value = '12:00'; first.querySelectorAll('input')[1].value = '14:00';
      first.querySelector('.ui-icon-btn').removeAttribute('aria-disabled'); first.querySelector('.ui-icon-btn').style.opacity = '';
      const two = first.cloneNode(true); two.querySelectorAll('input')[0].value = '18:00'; two.querySelectorAll('input')[1].value = '22:00'; sl.appendChild(two);
      document.querySelector('.ui-minitrack').innerHTML = '<i style="left:50%;width:8.33%"></i><i style="left:75%;width:16.67%"></i>';
      document.querySelector('.ui-preview-box').innerHTML = '<b>Horaires exceptionnels</b> · jeu. 24 déc. : 12h – 14h · 18h – 22h'; },
    closuresSpecialError() { this.closuresSpecialTwo();
      const two = document.querySelectorAll('.ui-slot')[1]; two.querySelectorAll('input')[0].value = '13:30';
      two.querySelectorAll('input').forEach((i) => i.setAttribute('aria-invalid', 'true'));
      const e = document.createElement('span'); e.className = 'ui-error'; e.innerHTML = I.info + 'Ce créneau chevauche le précédent (12:00 – 14:00).'; two.after(e);
      document.querySelector('.ui-minitrack').innerHTML = '<i style="left:50%;width:8.33%"></i><i style="left:56.25%;width:35.4%;background:#c8463a"></i>';
      const a = document.createElement('div'); a.className = 'ui-alert ui-alert--destructive'; a.setAttribute('role', 'alert');
      a.innerHTML = I.info + '<div class="ui-alert-title">1 créneau à corriger.</div><div class="ui-alert-desc">Le jour spécial n’est pas enregistré.</div>';
      document.querySelector('.ui-choice').after(a); },
    closuresConflict() { style(); nav('Fermetures et jours spéciaux'); closuresList(); dialog(true);
      document.querySelectorAll('.ui-grid-2 input')[0].value = '2026-12-25'; document.querySelectorAll('.ui-grid-2 input')[1].value = '2026-12-25';
      document.querySelectorAll('.ui-grid-2 input').forEach((i) => i.setAttribute('aria-invalid', 'true'));
      const a = document.createElement('div'); a.className = 'ui-alert ui-alert--destructive'; a.setAttribute('role', 'alert');
      a.innerHTML = I.info + '<div class="ui-alert-title">Ces dates chevauchent une fermeture.</div><div class="ui-alert-desc">Du ven. 25 au sam. 26 décembre est déjà fermé. Modifiez cette fermeture, ou choisissez d’autres dates.</div>';
      document.querySelector('.ui-choice').after(a);
      document.querySelector('.ui-preview').remove(); },
    closuresEmpty() { style(); killOverlays(); nav('Fermetures et jours spéciaux'); closuresList();
      document.querySelectorAll('.ui-list').forEach((l) => l.remove());
      const e = document.createElement('div'); e.className = 'ui-empty';
      e.innerHTML = '<span class="ui-empty-icon">' + I.clock + '</span><h2 style="margin:0;font-size:16px">Aucun jour fermé ni horaire spécial à venir</h2><p style="margin:0;max-width:44ch;color:var(--ui-muted-foreground)">Ajoutez vos congés, jours fériés ou soirées aux horaires différents : le site les affichera le moment venu.</p>';
      content().appendChild(e); },
    categoriesNew() { this.categories(false);
      const last = [...document.querySelectorAll('.ui-cat')].pop(); const inp = last.querySelector('input');
      inp.value = ''; inp.setAttribute('aria-invalid', 'true'); inp.placeholder = 'Titre de la catégorie';
      const e = document.createElement('span'); e.className = 'ui-error'; e.style.gridColumn = '2 / 4'; e.innerHTML = I.info + 'Saisissez le titre de la catégorie.';
      last.querySelector('.ui-cat-meta').before(e); },
    categoriesMax() { this.categories(false);
      const box = document.querySelector('.ui-cat').parentElement;
      ['Pizzas blanches|', 'Calzones|Chaussons', 'Focaccias|', 'Desserts|Pizzas sucrées'].forEach((x) => { const [t, s] = x.split('|'); box.insertAdjacentHTML('beforeend', catRow(t, s, 2)); });
      const b = [...document.querySelectorAll('.ui-sheet-body .ui-btn')].pop(); b.setAttribute('aria-disabled', 'true'); b.style.opacity = '.5';
      const p = document.querySelector('.ui-sheet-body .ui-help'); p.textContent = '8 catégories sur 8 : supprimez une catégorie vide pour en ajouter une autre.'; },
    supplementsCollapsed() { this.supplements(); document.querySelectorAll('.ui-suppgroup-items').forEach((e) => e.remove());
      const t = document.querySelectorAll('.ui-suppgroup-toggle')[1]; t.classList.remove('is-open'); t.setAttribute('aria-expanded', 'false'); t.querySelector('span').textContent = 'champignons, olives taggiasche, pommes de terre cuisinées, tomates séchées'; },
    supplementsAdd() { this.supplements();
      const li = document.querySelector('.ui-suppgroup-items .ui-itemlist li:last-child');
      li.insertAdjacentHTML('beforebegin', `<li class="ui-item"><button class="ui-handle" type="button" aria-label="Déplacer">${I.grip}</button><input class="ui-input" type="text" value="" placeholder="Élément" aria-label="Élément 5" style="border-color:var(--ui-ring);outline:2px solid var(--ui-ring);outline-offset:2px"><button class="ui-icon-btn" type="button" aria-label="Retirer">${I.x}</button></li>`);
      document.querySelector('.ui-main').insertAdjacentHTML('beforeend', '<div class="ui-savebar" role="region" aria-label="Modifications"><span>Modifications non enregistrées</span><a class="ui-btn ui-btn--ghost ui-btn--sm" href="#">Annuler</a><button class="ui-btn ui-btn--primary ui-btn--sm" type="button">Enregistrer</button></div>'); },

    pizzasReorderButton() { style(); killOverlays();
      const seg = document.querySelector('.ui-toolbar .ui-segmented');
      seg.insertAdjacentHTML('afterend', `<button class="ui-btn ui-btn--outline ui-btn--sm ui-reorder-btn" type="button">${I.sort}Réordonner</button>`); },
    pizzasReorder() { style(); killOverlays();
      const tb = document.querySelector('.ui-toolbar');
      tb.outerHTML = `<div class="ui-reorder-bar" role="region" aria-label="Réordonner la carte"><p><b>Réordonner la carte</b><span>Flèches ou poignée, dans chaque catégorie. Enregistré à chaque déplacement.</span></p><button class="ui-btn ui-btn--primary ui-btn--sm" type="button">Terminé</button></div>`;
      document.querySelector('.ui-main').classList.add('is-reordering');
      document.querySelectorAll('[data-rows]').forEach((body) => { const rows = [...body.querySelectorAll('.ui-row')];
        rows.forEach((r, i) => { const n = r.dataset.name;
          r.insertAdjacentHTML('beforeend', `<span class="ui-row-move"><button class="ui-icon-btn" type="button" aria-label="Monter ${n}"${i === 0 ? ' aria-disabled="true"' : ''}>${I.up}</button><button class="ui-icon-btn" type="button" aria-label="Descendre ${n}"${i === rows.length - 1 ? ' aria-disabled="true"' : ''}>${I.down}</button></span>`); }); });
      const moved = document.querySelectorAll('.ui-row')[2]; if (moved) moved.classList.add('is-moved');
      const al = document.querySelector('.ui-alert--warning'); if (al) al.remove(); },
    // Site public : encadré « Horaires exceptionnels » sous le tableau des horaires
    publicBox(variant) {
      const h = document.querySelector('#contact.hours, .hours'); if (!h) return 'pas de bloc horaires';
      const s = document.createElement('style');
      s.textContent = `.hours__special { margin: 14px 0 6px; padding: 12px 14px; border-radius: 14px; background: var(--warm-bg); border: 1px solid var(--warm-border); }
        .hours__special-title { display: flex; align-items: center; gap: 8px; margin: 0 0 6px; font-family: var(--font-title); font-weight: 700; font-size: 11.5px; letter-spacing: 2px; text-transform: uppercase; color: var(--warm-strong); }
        .hours__special-title svg { width: 15px; height: 15px; flex: none; }
        .hours__special-row { display: flex; justify-content: space-between; gap: 12px; padding: 4px 0; font-size: 15px; }
        .hours__special-day { color: var(--warm-strong); font-weight: 600; }
        .hours__special-val { color: var(--ink); font-weight: 600; text-align: right; }
        .hours__row--special .hours__day, .hours__row--special .hours__val { color: var(--warm-strong); font-weight: 600; }
        .hours__row--special .hours__day small { display: block; font-weight: 500; font-size: 12px; color: var(--warm-text); }`;
      document.head.appendChild(s);
      const rows = h.querySelectorAll('.hours__row'); const last = rows[rows.length - 1];
      if (variant === 'B') {
        const r = document.createElement('div'); r.className = 'hours__row hours__row--special';
        r.innerHTML = '<span class="hours__day">Jeu. 24 déc.<small>horaires exceptionnels</small></span><span class="hours__val">10h – 14h30</span>';
        const r2 = r.cloneNode(true); r2.querySelector('.hours__day').innerHTML = 'Ven. 25 et sam. 26 déc.<small>fermeture exceptionnelle</small>'; r2.querySelector('.hours__val').textContent = 'Fermé';
        last.after(r); r.after(r2);
      } else {
        const b = document.createElement('div'); b.className = 'hours__special';
        b.innerHTML = `<p class="hours__special-title">${I.clock}Horaires exceptionnels</p><div class="hours__special-row"><span class="hours__special-day">Jeu. 24 déc.</span><span class="hours__special-val">10h – 14h30</span></div><div class="hours__special-row"><span class="hours__special-day">Ven. 25 et sam. 26 déc.</span><span class="hours__special-val">Fermé</span></div>`;
        last.after(b);
      }
      h.scrollIntoView({ block: 'start', behavior: 'instant' });
      return 'ok';
    },
  };
})();
