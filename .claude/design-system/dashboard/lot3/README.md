# Lot 3 — validé le 29/11/2026 (1A 2A 3A 4A 5A)

Planche validée : https://claude.ai/artifact/DN9yTGtNazqxmGef8ZTFTH (`LOT3-planche-v0.html`).

| Livrable | Pour | Specs | États de référence | Plan de recette |
|---|---|---|---|---|
| CNT-04 v2 Fermetures et jours spéciaux | giulia-dashboard (+ métier) | `CNT-04-fermetures-jours-speciaux-v2.specs.md` | `etats/CNT04v2-*` | `tools/recette/CNT-04v2.json` |
| Encadré public « Horaires exceptionnels » | giulia-public-website | `PUB-horaires-exceptionnels.specs.md` | `etats/PUB-HX-*` | `tools/recette/PUB-horaires-exceptionnels.json` |
| CNT-01 Catégories | giulia-dashboard (+ métier) | `CNT-01-categories.specs.md` | `etats/CNT01-K-*` | `tools/recette/CNT-01-categories.json` |
| CNT-01 Réordonner sur téléphone (correctif) | giulia-dashboard | `CNT-01-reordonner.specs.md` | `etats/CNT01-R-*` | `tools/recette/CNT-01-categories.json` (R1, R2) |
| CNT-07 v2 Suppléments | giulia-dashboard (+ métier) | `CNT-07-supplements-v2.specs.md` | `etats/CNT07v2-*` | `tools/recette/CNT-07v2.json` |

- CSS : section « Lot 3 » de `../components.css` (`.ui-kind`, `.ui-choice`, `.ui-slots`, `.ui-slot`, `.ui-minitrack`,
  `.ui-cat`, `.ui-inline-note`, `.ui-suppgroup*`), à recopier avec `make design`. Le CSS de l'encadré public est dans sa
  spec (site public, hors design system du dashboard).
- États de référence : WebP 2×, 390 et 1280 px de large, construits dans les vrais écrans (outils `outils/mocks.js` et
  `outils/shoot.mjs`). Ils servent d'images de référence à `tools/recette.py` (clé `reference` des plans) :
  `python3 tools/recette.py tools/recette/CNT-04v2.json --out <dossier> --largeurs 390,1280`.
- Routes de démonstration proposées dans les plans (`/admin/_recette/fermetures/ajout-special`, etc.) : à créer par le dev,
  avec les données de démo indiquées dans chaque plan.
