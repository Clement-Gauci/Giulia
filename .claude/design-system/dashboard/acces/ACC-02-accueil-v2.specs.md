# ACC-02 Accueil v2 — specs et checklist d'acceptation

**Statut : Validé v2 le 28/11/2026** (Clément, choix C « Audacieux » : « là c'est parfait »). Remplace l'accueil v1
(`ACC-02-accueil-v1.html`, en production). Itération 1 refusée (« plat et basique »), archivée dans le canevas.
Référence visuelle : canevas « Dashboard · Accès », page « ACC-02 Accueil v2 »
(https://claude.ai/artifact/MY4nhKcUfrw5bqLfW3eyB2#page-acc02i2). Planche statique : `ACC-02-accueil-v2.html`.

## À livrer

- `../tokens.css` et `../components.css` à jour (couleurs de rubrique `ui-hue-*`, pattern Application, accueil
  `.ui-home`) : les recopier dans `assets/styles/`, sans réécrire le CSS.
- Gabarit `/admin` en classes `ui-*` uniquement, enveloppé dans `.ui.ui-app.ui-home`. La coquille (barre latérale,
  barre du haut, menu mobile) est le **pattern Application**, à réutiliser tel quel pour tous les écrans Contenus
  (sans `.ui-home`).
- Retirer les règles `gd-*` de l'accueil v1 une fois la v2 portée.

## Structure

```
div.ui.ui-app.ui-home(.is-menu-open)
├── header.ui-topbar                     < 1024px : bouton menu (aria-expanded), marque
├── div.ui-scrim                         voile du menu mobile, ferme le menu au clic
├── aside.ui-sidebar                     256px ≥ 1024px ; tiroir de 288px en mobile
│   ├── marque + bouton de fermeture (mobile)
│   ├── nav : Accueil · Carte (Pizzas, Suppléments, Pizza du moment, Carte PDF)
│   │         · Infos pratiques (Horaires, Fermetures, Annonce, Liens et coordonnées) · Réglages (Accès) · Voir le site
│   └── pied : avatar, adresse, « Connecté », bouton de déconnexion (POST + CSRF, aria-label)
└── main.ui-main > .ui-content (960px)
    ├── .ui-page-head : h1 « Bonjour » + adresse (36px), « Mettez à jour ce qu’affiche giulia-pizza-gorges.fr. », « Voir le site »
    ├── .ui-bento : a.ui-feature--today (3/5) + a.ui-feature--special (2/5) ; empilés < 1024px (2 colonnes dès 640px)
    └── 3 × section.ui-section > .ui-tiles : cartes de rubrique .ui-tile[data-hue]
```

Seuils : 640px (2 colonnes), 1024px (barre latérale, bento 3/5 + 2/5).

## Couleurs de rubrique (`data-hue`)

| Rubrique | `data-hue` | Token |
|---|---|---|
| Pizzas | `t` | `ui-hue-terracotta` |
| Suppléments, Annonce | `a` | `ui-hue-ambre` |
| Pizza du moment, Fermetures | `p` | `ui-hue-prune` |
| Carte PDF, Liens et coordonnées | `e` | `ui-hue-encre` |
| Horaires | `s` | `ui-hue-sauge` |
| Accès | `n` | `ui-hue-neutre` |

Icône d’Annonce : **bandeau d’annonce** (remplace le mégaphone le 28/11, voir CNT-05).
Même attribut sur l'entrée de navigation (icône colorée) et sur la carte (icône pleine, halo). Le texte reste en encre.

## Blocs vedettes : sources et états

**« Aujourd'hui »** (`a.ui-feature--today`, lien vers Horaires) — `OpeningStatus::compute($schedule, $now, $closures)`
(src/Opening/Domain), heure de Paris, et les créneaux du jour de `WeeklySchedule`.

| État | Étiquette | Titre | Texte | Frise |
|---|---|---|---|---|
| Ouvert ou ouvre plus tard aujourd'hui | « Aujourd’hui · {jour date} », point vert qui pulse | « Ouvert jusqu’à {fin du créneau en cours ou du dernier} » | « Midi 10:00 – 14:30 · soir 17:00 – 22:00. » + « Aucune fermeture exceptionnelle prévue. » ou la prochaine | créneaux du jour + repère de l'heure |
| Fermé aujourd'hui (aucun créneau) | point gris | « Fermé aujourd’hui » | « Fermé le {jour}, comme chaque semaine. Réouverture {jour} à {heure}. » ({jour} = « demain » si c'est le lendemain, accepté en recette le 28/11) | vide |
| En congés (fermeture exceptionnelle en cours) | « En congés · du … au … », classe `is-conges` (fond prune) | « En congés jusqu’au {date} » | « Le site affiche « En congés » et la réouverture le {date} à {heure}. » | vide |

Après la fermeture du dernier créneau, garder « Fermé · réouverture {jour} à {heure} » (même rendu que « Fermé aujourd’hui »).
La frise va de 8:00 à 24:00 ; `role="img"` avec un `aria-label` qui décrit les créneaux et l'heure.

**« Pizza du moment »** (`a.ui-feature--special`, lien vers Pizza du moment) — `SpecialRepositoryInterface::current()`.
- Une pizza du moment active : étiquette « Pizza du moment · {accroche} », nom, ingrédients (phrase courte), prix, pastille « En ligne ». Dégradé terracotta.
- Aucune active : **signature** via `MenuRepositoryInterface::signature()` ; classe `is-signature` (dégradé encre bleue),
  étiquette « Pizza signature · aucune pizza du moment active », pastille « Signature ».

## Rubriques

9 cartes, groupées comme la navigation. Une rubrique pas encore livrée : `aria-disabled="true"`, pastille « Bientôt »,
pas de lien. Une rubrique livrée : `a.ui-tile` vers son écran, survol qui soulève la carte, sans pastille.

## Mouvement

Pulsation du point « ouvert », dérive lente des lueurs du bloc « Aujourd'hui » (14 s), soulèvement au survol (200 ms).
Tout est coupé sous `prefers-reduced-motion: reduce` (déjà dans `components.css`).

## Accessibilité

- Un seul `h1` ; les blocs vedettes sont des liens avec `aria-label` complet ; `h2` dans chaque bloc.
- Texte blanc sur les blocs vedettes ≥ 4,5:1 : encre #1d2731 (15:1), prune #3b2a37 (13:1), terracotta #b05e2c au plus clair (4,8:1), encre bleue #4c6f8c (5,3:1) ; étiquettes et textes en blanc plein (pas de transparence).
- Icônes de rubrique : blanc sur teinte ≥ 3,5:1 ; teinte sur fond clair ≥ 3,1:1.
- Menu mobile : `aria-expanded` sur le bouton, focus dans le tiroir à l'ouverture, Échap et voile pour fermer.

## Checklist d'acceptation (recette visuelle)

Captures du vrai écran à **375px** et **1280px**, comparées à la planche ; écarts classés bloquant ou mineur.

- [ ] Bento : « Aujourd’hui » 3/5 et « Pizza du moment » 2/5 à 1280px ; empilés en mobile.
- [ ] Les 4 états du bloc « Aujourd’hui » (ouvert, fermé aujourd’hui, après fermeture, en congés) avec les vraies données.
- [ ] Bloc « Pizza du moment » : pizza active, puis repli sur la signature quand aucune n'est active.
- [ ] Couleurs de rubrique conformes au tableau, dans la navigation et sur les cartes.
- [ ] « Bonjour » + adresse à 36px, aucun prénom.
- [ ] Rubriques non livrées inactives avec « Bientôt » ; rubriques livrées cliquables.
- [ ] Déconnexion en POST avec CSRF, depuis le pied de barre latérale (et le menu mobile).
- [ ] Animations coupées avec « réduire les animations » activé.
- [ ] Focus clavier visible partout ; menu mobile utilisable au clavier.
- [ ] Aucune classe `gd-*`, aucune couleur hors `tokens.css`.
