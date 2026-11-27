# CNT-06 Carte PDF v1 — specs et checklist d'acceptation

**Statut : Lot 2 validé le 28/11/2026.** Référence visuelle : https://claude.ai/artifact/Rqx5U7bv9ma8qaBX4Z35G5#page-lot2. Planche statique : `CNT-06-carte-pdf-v1.html`.

## À livrer

- `../tokens.css` et `../components.css` à jour, recopiés dans `assets/styles/` sans réécriture.
- Coquille **Application** niveau B (voir ACC-02 et CNT-01) : entrée de la rubrique active, icône de rubrique dans le titre.
- Composants communs de CNT-01 réutilisés tels quels (voir « Patterns communs » de `CNT-01-pizzas-v1.specs.md`).

## Comportements

- Fichier en ligne : nom, poids, « en ligne depuis le … », bouton « Voir » (nouvel onglet).
- Remplacer : zone d’envoi « Choisir un PDF » (glisser-déposer), **PDF uniquement, 20 Mo au plus**. Le nouveau fichier
  remplace l’ancien **à la même adresse** (`/menu.pdf`) : les liens déjà partagés restent valables.
- Envoi : carte de fichier avec barre de progression et « Annuler ».
- Mauvais format ou trop lourd : alerte « Ce fichier n’est pas un PDF. … n’a pas été envoyé. Exportez la carte en PDF,
  20 Mo au plus. » ; rien n’est remplacé.
- Remplacée : la carte affiche le nouveau fichier, toast « Nouvelle carte en ligne. »
- L’affichage du lien vers la carte sur le site se règle dans CNT-08.

## Checklist d'acceptation (recette visuelle)

Captures à **375px** et **1280px** comparées à la planche (`tools/recette.py`), écarts classés bloquant ou mineur.

- [ ] États A à D de la planche.
- [ ] Même adresse après remplacement ; cache du navigateur contourné (version ou en-têtes).
- [ ] Mobile 375px et ordinateur 1280px conformes à la planche.
- [ ] Couleur de la rubrique dans la navigation et le titre ; aucune couleur hors `tokens.css`.
- [ ] Focus visible, parcours complet au clavier, libellés et messages reliés aux champs.
