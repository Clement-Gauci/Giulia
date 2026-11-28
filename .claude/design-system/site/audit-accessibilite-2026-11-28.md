# Audit d'accessibilité du site public — 28/11/2026

Audit **en lecture seule** (aucune modification du site). Fait par giulia-designer.

- **Site audité** : https://giulia-pizza-gorges.fr, en production le 28/11 vers 02:00. Le site de dev local renvoyait une 500 (base de dev non migrée).
- **Pages** : accueil, contact, nos pizzas, une pizza (margherita), mentions légales. Chacune en **375 px** (mobile) et en **1280 px**.
- **Outils** :
  - axe-core 4.10.2 (WCAG 2.0, 2.1 et 2.2 A/AA, bonnes pratiques), injecté dans Chrome sans interface.
  - Contrôles maison : contrastes recalculés, vrai parcours clavier (touche Tab) avec capture du focus, tailles des cibles tactiles, textes de remplacement, titres, repères, arbre d'accessibilité de Chrome (ce que lit un lecteur d'écran) sur l'accueil et la page contact.
- **Hors périmètre** : test avec un vrai lecteur d'écran (VoiceOver, NVDA) et zoom à 200 % / 400 %. À faire à la main avant de clore.

Les numéros de critère renvoient au RGAA 4.1 et aux WCAG 2.2, qui ont le même niveau AA.

## Synthèse

| Gravité | Nombre | Sujet |
|---|---|---|
| Important | 3 | contrastes de textes secondaires, liens des mentions légales indiscernables, aucun repère `main` |
| Moyen | 3 | icônes SVG annoncées « image », bandeau cookies en fin de tabulation, cibles tactiles du pied de page |
| Mineur | 5 | anneau de focus par défaut non harmonisé, compteur lu dans le libellé, « Photo à venir » lu avant le nom, pas de lien d'évitement, focus des champs sans anneau |

Ce qui va bien :
- `lang="fr"` ;
- zoom non bloqué (`viewport` sans `maximum-scale`) ;
- un seul `h1` par page et des titres bien hiérarchisés ;
- aucun `tabindex` positif ;
- ordre de tabulation logique (marque, navigation, contenu, pied de page) ;
- noms de liens explicites (« Appeler le restaurant 02 85 52 87 42 », cartes de pizzas avec nom et ingrédients) ;
- formulaire de contact avec des libellés reliés ;
- photo principale avec un texte de remplacement utile ;
- carte avec un nom accessible.

## Écarts

### 1. Contrastes insuffisants des textes secondaires — important (RGAA 3.2, WCAG 1.4.3)

| Élément | Couleur actuelle | Ratio | Pages | Proposition (ratio) |
|---|---|---|---|---|
| `.chip__k`, `.field__count`, `.form-hint` (11,5–12 px) | #a59b88 sur #fffdf8 | 2,7:1 | contact | `--text-soft` #6b6459 (5,75:1) |
| `.eyebrow__label` (11,5 px gras) | #8a9a82 sur #fffdf8 | 2,9:1 | pizza | #5e6e57 (5,37:1) ou `--green-deep` #4a6a3f (6,0:1) |
| `.cookie-banner__eyebrow` (11 px gras) | #a08d72 sur #fffdf8 | 3,2:1 | toutes | `--warm-text` #7a5a3c (6,2:1) |
| `.link-card__sub`, `.access__sub`, `.meta-chip__l`, `.supp__intro`, `.legal-row__k`, bouton « préférences » des cookies (`--text-muted`) | #8a8377 sur #fffdf8 | 3,7:1 | toutes | `--text-soft` #6b6459 (5,75:1) |
| statut en direct (« Ouvert… », `live_status`) | #8a6f57 sur #f0e7dc | 3,8:1 | toutes | #6e5642 (5,6:1) |
| `.legend__tag--sig` | #8a6f2f sur #f5ecd6 | 4,1:1 | nos pizzas | #6f5a24 (5,6:1) |

**Valeurs retenues pour l'avant / après (`avant-apres-a11y/index.html`)** : la même teinte que l'original, juste assez
foncée pour atteindre 4,6:1 sur la carte #fffdf8 ET sur le fond crème #f4ede0. Elles sont plus discrètes que les
propositions du tableau : `--text-muted` #706a60, #a59b88 → #726957, `--green-kicker` #606e59, `--sand` #786851,
statut fermé #7a624d, pastille signature #7f662b.

Recommandation : **assombrir `--text-muted`** (ou l'aligner sur `--text-soft`), ce qui corrige d'un coup la moitié des cas, puis traiter les quatre couleurs restantes. Cela ne change presque rien visuellement : on garde la même teinte, plus foncée.

### 2. Liens des mentions légales indiscernables — important (RGAA 10.6, WCAG 1.4.1)

Dans `.legal-text`, les liens sont en #b3743f sans soulignement, au milieu d'un texte en #5f584d : seulement 1,8:1 entre les deux. On ne les distingue que par la couleur.

Correction : `text-decoration: underline` sur les liens dans un texte courant. Cela corrige aussi le contraste du lien avec le fond (3,8:1 avec #b3743f, ou 5,1:1 avec #9a5f2f).

### 3. Aucun repère `main`, `header` ni `footer` — important (RGAA 12.6, WCAG 1.3.1)

La seule région présente est `nav`, et axe signale le contenu hors région sur toutes les pages. Un utilisateur de lecteur d'écran ne peut donc pas sauter directement au contenu.

Correction :
- passer `.topbar` en `<header>`, le contenu en `<main>` et `.footer` en `<footer>` ;
- donner un `aria-label` aux deux `nav` (« Navigation principale » et « Pied de page »).

C'est une modification de balises seulement, sans effet visuel.

### 4. Anneau de focus par défaut, non harmonisé — mineur (rectifié le 28/11 après capture)

Le site n'a aucun style `:focus-visible` : c'est l'anneau par défaut de Chrome qui s'affiche. **Il est visible partout**,
y compris sur la carte sombre de la pizza du moment, où Chrome dessine un double anneau blanc et noir. La première
version de ce rapport le disait peu visible sur fond sombre ; la capture du vrai parcours clavier montre le contraire.
Le seul enjeu est donc l'harmonie et l'homogénéité entre navigateurs (Firefox et Safari dessinent autrement).

Proposition : `:focus-visible { outline: 2px solid var(--terracotta-link); outline-offset: 2px; }`, avec un anneau crème
dans la carte sombre, soit la même règle que dans le dashboard. Voir l'avant / après.

### 5. Icônes SVG annoncées « image » sans nom — moyen (RGAA 1.2, WCAG 1.1.1)

L'arbre d'accessibilité contient une vingtaine d'« image » vides par page : icônes des boutons, des cartes de liens, des horaires, du fil d'Ariane, etc. Un lecteur d'écran peut les annoncer une par une.

Correction : `aria-hidden="true"` (et `focusable="false"`) sur toutes les icônes décoratives. Celles qui ont un sens sont déjà doublées d'un texte.

### 6. Bandeau cookies en fin d'ordre de tabulation — moyen (RGAA 12.8, WCAG 2.4.3)

Le bandeau s'affiche dès l'arrivée, mais il est placé en fin de DOM. Au clavier, il faut traverser toute la page, une soixantaine d'arrêts sur « Nos pizzas », avant de pouvoir l'accepter ou le refuser.

Correction : placer le bandeau au début de `<body>`, sans en faire une modale. Son titre (`h2`) est déjà là pour s'y repérer.

### 7. Cibles tactiles du pied de page et des liens isolés — moyen (WCAG 2.5.8, niveau AA de la version 2.2)

Mesures en 375 px :
- liens du pied de page (Nos pizzas, Carte, Contact, Mentions légales, Cookies, Espace équipe) : 17 px de haut ;
- coordonnées des horaires : 18 px ;
- fil d'Ariane : 16 px ;
- lien « Commander en Click & Collect » de la carte vedette : 17 px.

Le minimum AA est de 24 × 24 px, ou un espacement équivalent. L'objectif confortable est de 44 px.

Correction : `padding-block` sur ces liens pour atteindre au moins 24 px, idéalement 44 px dans le pied de page en mobile. Les liens de navigation, à 33 px, passent le niveau AA.

### 8. Mineurs

- **Compteur lu dans le libellé** : le message s'annonce « Votre message 0/600 ».
  Sortir le compteur du `<label>`, le relier par `aria-describedby`, et ne l'annoncer (`aria-live="polite"`) qu'à l'approche de la limite.
- **« Photo à venir » lu avant le nom** sur les cartes de pizzas sans photo.
  Mettre `aria-hidden="true"` sur cette mention.
- **Pas de lien d'évitement** (« Aller au contenu »).
  Il devient utile une fois `main` en place : un lien visible au focus, en premier dans la page.
- **Focus des champs du formulaire** : `outline: none`, remplacé par une bordure terracotta (3,8:1, conforme) qui ne change que la couleur d'une bordure de 1 px.
  Ajouter un anneau de 2 px pour l'aligner sur le point 4.

## Recommandation

**Un seul lot pour giulia-public-website, sans changement visuel notable** :

- points 1 à 3, à corriger en priorité ;
- puis 4 à 6, qui sont du CSS et du balisage ;
- puis 7 et les mineurs.

Chaque correction est vérifiable avec le script d'audit, à relancer après déploiement. Seuls les points 1 et 4 changent un peu l'apparence (textes un peu plus foncés, anneau de focus) ; je suggère de les montrer à Clément avant de les mettre en ligne.
