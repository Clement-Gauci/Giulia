# Design system — Giulia (miroir Claude Design)

Miroir local **fidèle** du design de la pizzeria **Giulia** (Gorges), dont la
**source de vérité vit sur Claude Design**. Ce dossier est une copie 1:1 de
l'arborescence distante, versionnée dans le dépôt, qui sert de référence pour
porter le design dans l'app Symfony (`templates/`, `assets/`).

> 📌 **Dashboard : la référence est dans les artefacts claude.ai** (index, design system,
> canevas ; voir « Dashboard » plus bas) et `dashboard/` n'en est que l'export généré.
> **Site public :** depuis le 2026-11-18, ce dossier local est la référence du design. Claude Design
> en version autonome ferme le **14 décembre 2026** : les nouvelles maquettes sont
> conçues **directement ici** (fichiers HTML statiques, sans runtime `x-dc`), et la
> synchro pull ci-dessous ne sert plus qu'à rapatrier d'éventuelles retouches faites
> d'ici là côté Claude Design — sans jamais écraser un fichier conçu localement ni
> ramener un fichier listé dans `retired` de `.sync/manifest.json`.

## Projet Claude Design relié

| | |
|---|---|
| **Nom** | Giulia |
| **projectId** | `6472f33c-5a17-42ab-a1f9-8c7cdabd2622` |
| **URL** | https://claude.ai/design/p/6472f33c-5a17-42ab-a1f9-8c7cdabd2622 |
| **Type** | `PROJECT_TYPE_PROJECT` (projet classique — **pas** un design-system) |

## Sens de la synchronisation : **unidirectionnel** (pull only)

Claude Design → miroir local → app. **On ne pousse jamais** vers Claude Design :
le projet est un projet classique (pas un design-system, donc `write_files` est
de toute façon impossible), et la source de vérité reste côté Claude Design.

Accès via l'outil **`DesignSync`** (MCP `claude_design`,
`https://api.anthropic.com/v1/design/mcp`, auth `/design-login` — déjà active
sur ce poste via la connexion claude.ai).

### Re-synchroniser (mise à jour du design)

1. `DesignSync list_files` sur le projectId → comparer à `.sync/manifest.json`
   (repérer ajouts / suppressions / renommages).
2. `DesignSync get_file` sur **chaque** fichier concerné. Les résultats
   volumineux sont persistés dans `…/<session>/tool-results/toolu_*.txt`, les
   petits reviennent inline (donc journalisés dans le `.jsonl` de session).
3. **Extraire le `content` par décodage JSON, jamais à la main** (échappements
   `\"` / `\uXXXX`). Pour les binaires, `content` est en **base64**
   (`isBase64:true`) → `base64_decode` avant écriture. Voir le script
   `scratchpad/extract2.php` de la session d'import (à recréer dans la même
   commande Bash, le scratchpad se vide entre les tours).
4. Contrôles post-écriture : pages `.dc.html` → commencent par `<!DOCTYPE html>`
   et finissent par `</html>` ; binaires → octets magiques (PNG `\x89PNG`,
   JPEG `\xFF\xD8`, PDF `%PDF`) + flag `truncated:false`.
5. Régénérer `.sync/manifest.json` (empreintes sha1).
6. **Lire intégralement** la source de chaque page touchée avant de porter :
   ne jamais supposer qu'un bloc (header/footer/horaires…) est « juste recoloré ».

> ⚠️ **Plafond `get_file` = 256 Kio** de contenu (soit ~192 Kio après
> `base64_decode`). Au-delà, le fichier revient **tronqué** (`truncated:true`) et
> donc corrompu. Voir « Fichiers non rapatriés » plus bas.

## Contenu du miroir

Arborescence **identique** au projet distant (les pages se référencent en
relatif : `assets/…`, `./support.js`, `Nos pizzas.dc.html`), donc le miroir
reste cohérent tel quel.

### Pages (`*.dc.html`) — composants « Design Comp »
| Fichier | Rôle |
|---|---|
| `Giulia.dc.html` | Accueil façon link-in-bio : statut ouvert/fermé **en direct** (fuseau Europe/Paris), pizza du moment, slider de pizzas auto, Click & Collect, liens (menu PDF, itinéraire, tél, avis Google, WhatsApp anti-gaspi, réseaux), horaires. Encart annonce (MOTD) paramétrable. |
| `Nos pizzas.dc.html` | Carte complète, 3 catégories (Les rouges / Les blanches / La signature), tags végé/piquant/signature. |
| `Pizza - La Fresca.dc.html` | Gabarit **fiche pizza** paramétrable (props + query string : `name`, `price`, `ingredients`, `allergens`, `signature`). |
| `Contact.dc.html` | Formulaire de contact (compose un `mailto:`), carte, horaires. |
| `Mentions légales.dc.html` | Mentions légales, champs éditeur/hébergeur en props (SIRET/RCS/TVA à compléter). Renvoie vers `Cookies.dc.html` (bouton « Gérer mes cookies »). |
| `Cookies.dc.html` | Bandeau de consentement cookies (RGPD), sur le thème « on aime les cookies » : préférences dépliables (essentiels / mesure d'audience / marketing), boutons « Tout accepter » / « Le strict nécessaire » / « Composer ma recette », et pastille « Gérer les cookies » réouvrable. |
| `Erreur.dc.html` | Page d'erreur paramétrable (prop `code` : 404/403/500/503), titre + message adaptés, CTA retour accueil / carte. |

### Dashboard — `dashboard/` (export pour le dev)

**La référence du dashboard est dans les artefacts claude.ai** (privés au compte de Clément) ;
ce dossier n'en est que l'export, **généré par `tools/export.py`, jamais édité à la main** :

| Artefact | Rôle |
|---|---|
| **Index design Giulia** — https://claude.ai/artifact/Jd7G1UWGHVYASp39ZoHMVz | Point d'entrée : tous les écrans (codes ACC-xx, CNT-xx), leur statut, leurs liens, le process et le **journal des décisions**. |
| **Design system « Giulia »** — https://claude.ai/artifact/Vd3m4A7Zki7CgZhhYhetxf | Fondations, composants, patterns. Dashboard v2 : tokens et classes `ui-*`, **shadcn/ui comme référence visuelle** (modèle, pas dépendance), validé le 2026-11-27. v1 « Clair premium » (`admin-*`, `gd-*`) gardée tant qu'elle est en production. Registre du site public (`site-*`, `gs-*`). |
| **Canevas « Dashboard · Contenus »** — https://claude.ai/artifact/Rqx5U7bv9ma8qaBX4Z35G5 | CNT-01 Pizzas (Validé v1, 28/11), lot 1 (CNT-02, 04, 05) et lot 2 (CNT-03, 07, 08, 06, ACC-04) à valider. |
| **Canevas « Dashboard · Accès »** — https://claude.ai/artifact/MY4nhKcUfrw5bqLfW3eyB2 | Une page par écran et par version, statut dans le nom de la page : ACC-01 Connexion v2 et ACC-02 Accueil v2 (Validé v2, 28/11), ACC-03 E-mail v2 (Validé v2, 28/11 : logo unique sur pastille, gabarit et aperçus dans `dashboard/acces/`), archives (v1, variantes et itérations, directions du 18/11). |

Organisation : **un canevas par module** (Accès, puis Contenus), **un code stable par écran**
(ACC-01 Connexion, ACC-02 Accueil, ACC-03 E-mail, ACC-04 Accès ; CNT-01 Pizzas … CNT-08 Liens et
coordonnées), repris par le dev dans ses commits. Statuts : À dessiner → Brouillon → À valider →
Validé vN (figé ; toute retouche ouvre vN+1 et une entrée au journal) → Développé (après recette
visuelle). Seuls les écrans **validés** sont exportés ici.

```
dashboard/
├── tokens.css        variables CSS (ui-*, ui-hue-*, admin-*, site-*) + classes de styles de texte
├── components.css    composants ui-* (v2) et gd-* (v1), règles « ordinateur » déjà en @media
├── acces/            module Accès : une planche par écran et par version
    ├── ACC-01-connexion-v2.html      /admin/connexion, 11 états, mobile et ordinateur (validé v2, à intégrer)
    ├── ACC-01-connexion-v2.specs.md  structure, textes exacts, accessibilité, checklist d'acceptation
    ├── ACC-01-connexion-v2.json      configuration de la planche pour tools/export.py
    ├── src/ConnexionV2.dc.html       copie du composant du canevas, source de la planche
    ├── ACC-02-accueil-v2.html        /admin, choix C : états ouvert, fermé, en congés, signature, menu mobile (validé v2)
    ├── ACC-02-accueil-v2.specs.md    sources des blocs vedettes, couleurs de rubrique, checklist d'acceptation
    ├── ACC-02-accueil-v2.json        configuration de la planche
    ├── src/AccueilValide.dc.html     composant du canevas, source de la planche
    ├── ACC-04-acces-v1.html          adresses autorisées : ajout, retrait, seule adresse (validé v1) + .specs.md, .json
    ├── src/Acces.dc.html             composant du canevas « Dashboard · Contenus » (lot 2)
    ├── ACC-01-connexion-v1.html      v1 en production jusqu'au portage de la v2 (archives)
    ├── ACC-02-accueil-v1.html        /admin v1, en production jusqu'au portage de la v2 (archives)
    ├── ACC-03-email-v2.html          gabarit e-mail du code, logo unique cid:giulia-logo (Validé v2, 28/11)
    ├── ACC-03-email-v2.txt           partie text/plain du même e-mail
    ├── ACC-03-email-v2-apercus.html  le gabarit en client mail, téléphone et mode sombre + logo sur fonds clair/sombre
    ├── ACC-03-email-v2.specs.md      specs et checklist
    └── ACC-03-email-v1*.{html,txt}   v1 (bascule encre / clair), archivée
├── contenus/          module Contenus (canevas « Dashboard · Contenus »)
    ├── CNT-01-pizzas-v1.html         /admin/pizzas : liste, tiroir, photo, suppression… (validé v1)
    ├── CNT-01-pizzas-v1.specs.md     données, comportements, patterns communs réutilisables, checklist
    ├── CNT-01-pizzas-v1.json         configuration de la planche
    ├── CNT-02-pizza-du-moment-v1.*   formulaire unique, interrupteur, photo (validé v1, lot 1)
    ├── CNT-04-fermetures-v1.*        liste datée, ajout en fenêtre, passées gardées 30 jours (validé v1, lot 1)
    ├── CNT-05-annonce-v1.*           message unique, programmation facultative, aperçu (validé v1, lot 1)
    ├── CNT-06-carte-pdf-v1.*         remplacement du PDF à la même adresse (validé v1, lot 2)
    ├── CNT-08-liens-v1.*             liens et coordonnées, un interrupteur par lien (validé v1, lot 2)
    ├── CNT-03-horaires-v2.*          frise 0–24 h, « Appliquer à… », note sous les horaires (validé v2)
    ├── CNT-07-supplements-v1.*       liste éditable : nom, prix, détail (validé v1)
    └── src/                          composants du canevas (sources des planches, y compris écrans en validation)
└── systeme/           module Système
    ├── SYS-01-sante-v1.*             /admin/systeme : santé du site, place, sauvegarde (validé v1)
    └── src/Systeme.dc.html
```

**Pour giulia-dashboard :** à chaque livraison, recopier `dashboard/tokens.css` et
`dashboard/components.css` dans `assets/` (le CSS ne se réécrit pas). Les planches montrent chaque
état, tailles réelles, avec une note de spec sous chaque cadre ; leur CSS embarqué est le même que
`components.css`, en `@container` pour que chaque cadre réagisse à sa largeur. Seuils : 640px
(et 1024px pour la barre latérale v1).

**Régénérer** (après une modification validée dans le design system ou le canevas) : récupérer
`project/tokens.json` et `project/components/bundle.css` du design system (Artifact `read` avec
`paths`) dans le scratchpad, puis :

```
python3 tools/export.py tokens     <scratch>/project/tokens.json            dashboard/tokens.css
python3 tools/export.py components <scratch>/project/components/bundle.css  dashboard/components.css
python3 tools/export.py screen     dashboard/acces/ACC-01-connexion-v2.json   # planche d'un écran validé
```

### Recette visuelle (étape 8 du process)

`tools/recette.py` compare le vrai écran, en dev, à sa maquette validée. Pour chaque état et chaque largeur
(375 et 1280px par défaut) : capture de la maquette, capture du vrai écran (Chrome sans interface piloté par
`tools/recette/capture.mjs`, Node 22+, sans dépendance), carte des différences en rouge (Pillow) et pourcentage
de pixels différents. Rapport : `<sortie>/index.html`, avec une colonne pour classer chaque écart (conforme,
mineur, bloquant). Animations figées, barre de débogage Symfony retirée, fuseau Europe/Paris.

```
python3 tools/recette.py tools/recette/ACC-01.json --out /tmp/recette-acc01                 # mode démonstration
python3 tools/recette.py tools/recette/ACC-01.json --out /tmp/recette-acc01 --mode parcours --etats A1,A2,B3
python3 tools/recette.py tools/recette/ACC-02.json --out /tmp/recette-acc02 --mode parcours --cookie PHPSESSID=…
```

Les plans `tools/recette/<CODE>.json` listent, état par état, comment l'atteindre :
- **mode démonstration** (`demo`) : une URL de dev, `/admin/_recette/<écran>/<état>`, qui rend le vrai gabarit
  dans l'état voulu avec des données et une horloge figées (route de dev seulement, à fournir par giulia-dashboard) ;
  c'est le seul moyen fiable pour les états liés au temps ou aux limiteurs (A3, B4, C1, accueil fermé ou en congés) ;
- **mode parcours** (`path` + `steps`) : le vrai parcours, rempli et cliqué par le pilote (états « code
  incorrect », « suspendue »…). Il crée de vraies demandes de code dans la base de dev : vider les limiteurs
  entre deux passages. `prerequis` dans chaque plan dit quoi préparer.

Le pourcentage est un indicateur, pas un verdict : on lit toujours les trois images.

**Aucune ressource externe dans l'export** : `tokens.css` et `components.css` ne contiennent ni `@import` ni URL
`http(s)` (le dashboard n'utilise que des polices auto-hébergées : Instrument Sans 400/500/600, Geist Mono 500) ; les
polices du site public (Bricolage Grotesque, DM Sans) ne figurent pas dans l'export du dashboard. `export.py` échoue
si l'un des deux fichiers en contient. Les planches de présentation, elles, chargent Google Fonts pour l'aperçu.

Les planches v1 (`*-v1.*`) ont été produites le 2026-11-18 par l'ancien script, puis déplacées
telles quelles le 2026-11-27 ; les écrans suivants passent par `export.py screen`.

### Maquettes retirées (2026-11-18)

L'ancien dashboard est **abandonné** au profit d'un dashboard simple (pizzas, pizza du
moment, horaires, fermetures exceptionnelles), sans création de compte (accès géré en
console). Les cinq fichiers suivants, arrivés à la synchro du 2026-09-19, sont donc
**sortis du miroir** et listés dans `retired` de `.sync/manifest.json` : une synchro pull
**ne doit pas les ramener**, même s'ils existent encore côté Claude Design.

- `Connexion.dc.html` — ancienne page de connexion OTP (panneau de marque + carte).
- `Dashboard.dc.html` — ancien tableau de bord à 9 sections.
- `Email - Accès dashboard.html` — e-mail d'ouverture de compte (plus de comptes à créer).
- `.image-slots.state.json` — sidecar du composant `<image-slot>` : sa seule image
  (slot `pizza-photo-regina`, dépôt accidentel sans rapport avec Giulia) servait
  l'ancien dashboard.
- `Email - Code de connexion.html` (version Claude Design) — remplacée par la maquette conçue
  localement, aujourd'hui `dashboard/acces/ACC-03-email-v2.html` : **ne pas la ramener** à la synchro.

Les trois incohérences qu'ils portaient sont tranchées : URL de connexion
`/admin/connexion` ; adresse longue « 1 rue de la Cité des Sports, Route de
Saint-Fiacre, 44190 Gorges », reportée le 2026-11-18 dans toutes les maquettes publiques
(textes, JSON-LD, lien d'itinéraire vers la fiche Google Maps, comme le site réel) ;
aucune mention de « commandes ».

### Runtime support (`*.js`)
| Fichier | Rôle |
|---|---|
| `support.js` | Runtime `dc-runtime` (rendu React de `<x-dc>` : `DCLogic`, `sc-if`, `sc-for`, interpolation `{{ }}`). Généré, ne pas éditer. |
| `image-slot.js` | Composant `<image-slot>` (emplacements image remplissables). Scaffold « omelette starter ». |

> Ces pages sont des **comps** du runtime Claude Design : elles ont besoin de
> `window.React`/`ReactDOM` injectés par l'hôte. Ouvertes seules dans un
> navigateur, elles ne s'hydratent pas — c'est normal. Elles servent de
> **spécification visuelle**, à porter en Twig/Stimulus côté Symfony.

### Ressources
- `assets/` — logos/icônes **utilisés** par les pages, les planches du dashboard et l'e-mail : `giulia-icon.png`
  (500×500), `giulia-wordmark.png` (1000×315), `giulia-logo.png` (1000×315) ;
  `giulia-logo-mail.png` (504×168, mot-signe encre sur pastille blanche arrondie, affiché 168×56, copie de
  `templates/access/emails/images/`), seule image de l'e-mail du code depuis le 28/11 (v2) ; et
  `giulia-wordmark-light.png` (1000×315, mot-signe clair), utilisé par l'e-mail v1 seulement (archive).
- `uploads/` — sources fournies : `logo.png` (1000×425, **le logo complet d'origine**,
  avec la baseline « PIZZERIA | TRATTORIA »), `logo.jpg` (1400×571),
  `icon-giulia-no-bg.png` (= `assets/giulia-icon.png`),
  `pasted-1789773758471-0.png` (1000×315, collé le 2026-09-19).

> ⚠️ **`assets/giulia-logo.png` a été écrasé le 2026-09-19** : il valait 1000×425 et
> portait la baseline « PIZZERIA | TRATTORIA » ; il est désormais **identique bit à bit
> à `uploads/pasted-1789773758471-0.png`** (1000×315) et ne montre plus que le mot
> « GIULIA » — soit un doublon visuel de `giulia-wordmark.png`. Plus aucune maquette
> ne s'en sert depuis que l'e-mail du code embarque `giulia-wordmark.png` en CID. Le logo complet d'origine reste disponible sous `uploads/logo.png`.

- `scraps/` — captures de la charte graphique (référence) : `charte-p3-1.png`,
  `charte-p4-2.png` (identique au précédent), `charte-p4-3.png`.

> Le projet distant expose aussi un fichier `.thumbnail` (miniature WebP de
> l'aperçu, ~10 Ko, régénérée à chaque édition côté Claude Design). C'est un
> artefact de la plateforme, pas un élément de design : il est **volontairement
> exclu du miroir** (voir `excluded` dans `.sync/manifest.json`).

## Tokens de design (extraits des comps)

**Typographie** (Google Fonts, chargées dans le `<helmet>` de chaque page)
- Titres : **Bricolage Grotesque** (500/600/700/800)
- Texte : **DM Sans** (400/500/600/700)

**Couleurs**
| Rôle | Hex |
|---|---|
| Fond crème | `#f4ede0` |
| Cartes | `#fffdf8` · `#fbf6ec` |
| Encre / panneaux sombres | `#2a3138` (hover `#20262c`, alt `#343b42`) |
| Textes | `#4a4339` · `#5f584d` · `#6b6459` · `#8a8377` |
| Accent terracotta | `#d3a273` · `#b3743f` (liens) · `#a08d72` |
| Vert (ouvert / végé) | `#5c8a49` · `#4a6a3f` · `#a9c39a` · `#9aab93` |
| Bleu | `#5786a0` |
| Rouge (piquant / erreur) | `#a24b32` |
| Bordures | `#e7ddca` · `#e0d5c1` · `#e2d8c5` |

## Données métier (embarquées dans les comps)

- **Giulia — Pizzeria napolitaine**, 1 rue de la Cité des Sports, Route de Saint-Fiacre, 44190 Gorges
  (à 5 min de Clisson, 25 min de Nantes)
- Tél **02 85 52 87 42** · **hello@giulia-pizza-gorges.fr**
- **Horaires** (Europe/Paris) : Mar–Jeu 10h–14h30 / 17h–21h30 · Ven–Sam
  10h–14h30 / 17h–22h · Dim 18h–21h30 · **Lun fermé**
- Vente **Click & Collect**, grandes pizzas à la demande (11h30–14h / 18h→ferm.),
  groupe **WhatsApp anti-gaspi** pour les invendus

## Fichiers non rapatriés (à télécharger manuellement)

Ces fichiers dépassent le plafond `get_file` de 256 Kio et reviennent tronqués.
Les récupérer depuis Claude Design (bouton de téléchargement du fichier) et les
déposer aux chemins indiqués :

- `scraps/charte-p1-0.png` — capture longue de la charte (1009×2070)
- `uploads/GAUCI CHARTE GRAPHIQUE.pdf` — charte graphique complète (PDF, 4 pages)

Purement **référence** : aucun de ces deux fichiers n'est requis par les pages.

## Métadonnées de synchro

`.sync/manifest.json` — inventaire horodaté (chemin, taille, sha1, type) +
liste des fichiers non rapatriés. Sert de base de comparaison à la prochaine synchro.

### Site public — pages techniques (`site/`)
- `site/maintenance.html` — page « Un instant… » servie en 503 par Apache pendant les mises en ligne (tant que
  `www/maintenance.html` existe). Autonome : CSS inline, polices système, mot-signe en PNG inline (data:), aucune
  ressource externe ni fichier d'assets ; < 7 Ko ; rechargement toutes les 15 s ; bouton d'appel ; `noindex`.
  À recopier telle quelle dans `deploy/www/` (giulia-dashboard).
