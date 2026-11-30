# Site public — « Actuel responsive » : handoff

**Statut : validé par Clément le 30/11/2026** (« parfait, validé »), points ouverts 1 à 5 validés selon les
recommandations. Planche : https://claude.ai/artifact/FmeyraSU1ARgZ7EWExgHFE. Pour giulia-public-website.

Le thème actuel ne change PAS : couleurs, polices, composants, cartes et accessibilité (29/11) restent tels quels.
Seule la mise en page change.

## 1. Feuille de style

- `actuel-responsive.css` (ce dossier) : VERSION PRODUCTION, à ajouter après `app.css`, ou à fusionner en fin de
  `app.css`. Elle ne contient que de la mise en page : grilles, colonnes, largeurs, `position: sticky`.
- `directions/actuel-responsive.css` est la version maquette (`:has()`), conservée pour mémoire. Ne pas l'utiliser.
- Sélecteurs : garder l'id, `main#contenu.page--…`. La règle générale `main#contenu > *` contient un id : sans id, les
  sélecteurs de page perdraient face à elle (piège rencontré en maquette).

## 2. Paliers

| Palier | Largeur | Ce qui change |
|---|---|---|
| Mobile | < 720 px | **rien** (identique au pixel près, vérifié), sauf contact < 400 px (voir 5) |
| Tablette | ≥ 720 px | conteneur 760 px ; liens de l'accueil sur 2 colonnes ; carte en 2 colonnes ; fiche photo \| infos ; suppléments sur 2 colonnes |
| Ordinateur | ≥ 1000 px | conteneur 1040 px ; `main` en grille 7fr / 5fr ; carte en 3 colonnes ; carrousel à 4 cartes visibles |
| Grand écran | ≥ 1240 px | conteneur 1200 px au plus (contenu centré), gouttière 40 px |

Grille d'ordinateur (dans l'ordre du document, `grid-auto-flow: row dense`) :
- **accueil** : `.hero` \| `.featured`, puis `.slider` pleine largeur, puis `.cta`, `.cta-note`, `.divider`, `.link-list`
  à gauche, et `.hours` à droite (4 rangées, collée, voir 6) ;
- **carte** : en-tête, légende et catégories pleine largeur ; `.note` et `.cta` à gauche, `.hours` à droite ;
- **fiche** : fil d'Ariane et `.pizza-hero` (photo \| infos) pleine largeur ; `.meta-chips`, `.supp`, `.note`, `.cta`,
  `.back-cta` à gauche ; `.hours` à droite ;
- **contact** : en-tête et boutons pleine largeur ; `.panel--form` à gauche ; `.panel` (carte et accès) puis `.hours` à
  droite.

## 3. Classe de page (point ouvert 2)

Dans `base.html.twig` : `<main id="contenu" tabindex="-1" class="{% block page_class %}{% endblock %}">`, puis dans chaque
gabarit :
- `home/index.html.twig` : `page--accueil` ;
- `menu/index.html.twig` : `page--carte` ;
- `menu/show.html.twig` : `page--pizza` ;
- `contact/index.html.twig` : `page--contact`.

Les autres pages (mentions, 404) n'ont pas de classe : elles gardent la colonne unique, centrée à 760, 1040 puis 1200 px.
À vérifier sur ces pages : les blocs pleine largeur restent lisibles, et les paragraphes de texte (mentions) sont limités
à environ 75 caractères (`max-width: 70ch` sur `.legal-text` si nécessaire).

## 4. Photos : netteté sans alourdir le mobile (point ouvert 1)

`components/_pizza_photo.html.twig` sert `sm` (380 px) en vignette. Un `srcset` simple ferait télécharger 760 px aux
téléphones ×2 : le poids mobile augmenterait. Recommandation : un `<picture>` dont la `<source>` ne vaut que pour les
écrans larges ; le mobile garde exactement l'image d'aujourd'hui.

```twig
<picture>
  <source media="(min-width: 720px)"
          srcset="{{ photo_url('pizzas', pizza.photo, 'sm') }} 380w, {{ photo_url('pizzas', pizza.photo, 'main') }} 760w"
          sizes="(min-width: 1240px) 380px, (min-width: 1000px) 33vw, 50vw">
  <img src="{{ src }}" width="380" height="380" … alt="…">
</picture>
```

- Carte (`menu/index`) : comme ci-dessus.
- Carrousel de l'accueil : `media="(min-width: 1000px)"` (en dessous, les cartes gardent 236 px), `sizes="300px"`.
  Pour les images différées (`defer`), porter `data-srcset` sur la `<source>` et laisser `pizza_slider_controller`
  le recopier en `srcset` au même moment que `data-src` ; sans JavaScript, `<noscript>` inchangé.
- Fiche (`size: 'hero'`) : déjà en 760 px, rien à changer.
- Contrôle : en 375, mêmes fichiers et même poids téléchargés qu'aujourd'hui ; en 1280 ×2, les vignettes en 760 px.

## 5. Contact sous 400 px (point ouvert 4)

`@media (max-width: 399px) { .chips { grid-template-columns: 1fr; } }` : « Appeler » et « Écrire » empilés, l'adresse
e-mail tient sur une ligne. C'est le seul écart en mobile (+53 px de hauteur de page).

## 6. Horaires collés (point ouvert 5)

Accueil en ordinateur : `.hours` en `position: sticky; top: 16px`, désactivé si la fenêtre fait moins de 760 px de haut
(`@media (min-width: 1000px) and (max-height: 759px)`).

## 7. Point ouvert 3 (hors développement)

Cinq pizzas sans photo (« Photo à venir ») : à photographier ; le motif rayé reste en attendant.

## 8. Références et recette

- `references/` (WebP, échelle 1) : `<page>-375|768|1280|1440.webp` (cible) et `<page>-avant-1280.webp` (aujourd'hui),
  pour l'accueil, la carte, la fiche Giulia et le contact. Elles sont capturées sur la production du 30/11, avec la feuille
  injectée et sans le bandeau cookies.
- Recette (giulia-designer, sur la branche avant la mise en ligne) :
  - 375 : différence au pixel avec la production actuelle, 0 % attendu (sauf contact) ;
  - 768, 1280 et 1440 : comparaison aux références ;
  - axe : 0 violation sur 4 pages × 3 largeurs ;
  - aucun débordement horizontal de 375 à 1440 ;
  - poids des images en 375 identique à aujourd'hui.
- Golden master : le HTML change seulement par la classe de `<main>` et le `<picture>` des vignettes.
