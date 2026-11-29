# CNT-07 Suppléments v2 — specs et checklist d'acceptation

**Statut : Validé v2 le 29/11/2026** (Clément, choix 5A, « c'est parfait »). Remplace CNT-07 v1. Le site public ne change pas.
Planche : https://claude.ai/artifact/DN9yTGtNazqxmGef8ZTFTH. Références : `etats/CNT07v2-*.webp` (375 et 1280).

## Données

- Un supplément = **nom** (obligatoire, 60 caractères) + **prix** (obligatoire, comme v1) + **liste d'éléments**
  facultative, **0 à 15** éléments ordonnés (60 caractères chacun). Exemple : Légumes, 2,00 € → champignons, olives
  taggiasche, pommes de terre cuisinées, tomates séchées. Œuf et Burrata : aucun élément.
- Le champ « détail » de la v1 disparaît : ses valeurs existantes sont reprises comme éléments (découpe sur « · » ou « , »).
- 30 suppléments au plus (inchangé).

## Présentation (choix 5A : lignes dépliables)

- Description : « Un supplément = un nom et un prix, avec, si besoin, la liste des choix possibles (légumes,
  fromages…). Glissez pour changer l'ordre. »
- Ligne `.ui-suppgroup-row` : poignée · Nom · Prix (€) · croix « Retirer ».
- Sous la ligne, le bouton `.ui-suppgroup-toggle` (`aria-expanded`, `aria-controls`) :
  - avec éléments, replié : chevron + « **5 éléments** » + aperçu tronqué « gorgonzola, chèvre cendré, … » ;
  - déplié : chevron retourné + « **4 éléments** », puis la liste éditable `.ui-suppgroup-items` (composant
    `.ui-itemlist` des ingrédients : poignée, champ, croix ; « Ajouter un élément » ; réordonner) ;
  - sans élément : « + Ajouter des éléments (facultatif) », qui déplie une liste vide avec un premier champ.
- Tous repliés à l'ouverture (état A) ; plusieurs peuvent être dépliés à la fois. Un supplément ajouté arrive déplié.
- À 15 éléments, « Ajouter un élément » disparaît et l'aide indique « 15 éléments au plus ».
- Retirer un élément ou un supplément : comme v1 (barre d'enregistrement, « Annuler le retrait » pour un supplément).
- Barre d'enregistrement flottante (1A) dès la première modification (état C).

## États (planche `etats/`)

A tous repliés · B « Légumes » déplié · C ajout d'un élément (barre d'enregistrement). 375 et 1280.

## Checklist d'acceptation

- [ ] Replié par défaut, résumé « N éléments · … » exact ; dépliage au toucher et au clavier (Entrée, Espace).
- [ ] Liste d'éléments : ajouter, retirer, réordonner (poignée seule au doigt), 15 au plus.
- [ ] Reprise des anciens détails en éléments ; site public inchangé (golden master identique).
- [ ] Cibles de 40 à 44 px en mobile ; focus visible ; lecteur d'écran : « Légumes, 4 éléments, réduit / développé ».
