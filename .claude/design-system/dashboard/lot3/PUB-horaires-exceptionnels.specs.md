# Site public — encadré « Horaires exceptionnels » — specs et checklist

**Statut : Validé le 29/11/2026** (Clément, choix 2A et 3A, « c'est parfait »). Pour giulia-public-website.
Planche : https://claude.ai/artifact/DN9yTGtNazqxmGef8ZTFTH. Références : `etats/PUB-HX-accueil-*.webp`,
`etats/PUB-HX-contact-*.webp` (375 et 1280, capturées sur la production avec l'encadré injecté).

## Où et quand

- Dans le bloc horaires (`#contact.hours`) de l'**accueil** et de la **page contact**, juste **après la dernière ligne
  `.hours__row`** et avant la note des grandes pizzas (`.note`).
- Affiché seulement s'il existe, **dans les 14 prochains jours** (aujourd'hui compris, heure de Paris), au moins un jour
  spécial : **horaires spéciaux ET fermetures** (choix 3A). Sinon, rien n'est rendu (aucun titre vide).
- Une ligne par période, dans l'ordre chronologique, 6 lignes au plus.
- Une fermeture **en cours** reste aussi annoncée par le statut « En congés » existant ; l'encadré liste les jours à venir
  et le jour en cours.

## Contenu

- Titre : icône horloge (15 px, `aria-hidden`) + « Horaires exceptionnels ».
- Ligne : à gauche la date, à droite la valeur.
  - Date : « Jeu. 24 déc. » ; période : « Ven. 25 et sam. 26 déc. » (2 jours) ou « Du lun. 28 déc. au dim. 3 janv. ».
  - Valeur : horaires au format du site (« 10h – 14h30 », plusieurs créneaux séparés par « · ») ou « Fermé ».

## Balisage et CSS (dans le style exact du site)

```html
<div class="hours__special" role="group" aria-labelledby="hx-title">
  <p class="hours__special-title" id="hx-title"><svg aria-hidden="true" …horloge…></svg>Horaires exceptionnels</p>
  <div class="hours__special-row"><span class="hours__special-day">Jeu. 24 déc.</span><span class="hours__special-val">10h – 14h30</span></div>
  <div class="hours__special-row"><span class="hours__special-day">Ven. 25 et sam. 26 déc.</span><span class="hours__special-val">Fermé</span></div>
</div>
```

```css
.hours__special { margin: 14px 0 6px; padding: 12px 14px; border-radius: 14px; background: var(--warm-bg); border: 1px solid var(--warm-border); }
.hours__special-title { display: flex; align-items: center; gap: 8px; margin: 0 0 6px; font-family: var(--font-title); font-weight: 700; font-size: 11.5px; letter-spacing: 2px; text-transform: uppercase; color: var(--warm-strong); }
.hours__special-title svg { width: 15px; height: 15px; flex: none; }
.hours__special-row { display: flex; justify-content: space-between; gap: 12px; padding: 4px 0; font-size: 15px; }
.hours__special-day { color: var(--warm-strong); font-weight: 600; }
.hours__special-val { color: var(--ink); font-weight: 600; text-align: right; }
```

Contrastes : `--warm-strong` #5f4326 sur `--warm-bg` #f6ece1 : 8,4:1 ; `--ink` #2a3138 : 11,6:1.
Si `--font-title` n'est pas défini sur ces pages, reprendre la police des surtitres du site (Bricolage Grotesque 700).

## Checklist

- [ ] Accueil et contact, 375 et 1280 : conforme aux références `etats/PUB-HX-*`.
- [ ] Absent quand aucun jour spécial ni fermeture dans les 14 jours ; présent dès qu'il y en a un.
- [ ] Jours spéciaux et fermetures mêlés, ordre chronologique, formats de date et d'heure exacts.
- [ ] Golden master : seul ce bloc change, uniquement quand il y a des données.
- [ ] Données structurées (schema.org `specialOpeningHoursSpecification`) mises à jour si elles existent.
