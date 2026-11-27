# CNT-07 Suppléments v1 — specs et checklist d'acceptation

**Statut : Validé v1 le 28/11/2026** (Clément : « une liste où l’on peut rajouter des items comme les ingrédients »).
Référence visuelle : https://claude.ai/artifact/Rqx5U7bv9ma8qaBX4Z35G5#page-cnt03i2. Planche : `CNT-07-supplements-v1.html`.

## À livrer

- `../tokens.css` et `../components.css` à jour, recopiés dans `assets/styles/` sans réécriture.
- Coquille **Application** niveau B, entrée de la rubrique active, icône de rubrique dans le titre.
- Barre d’enregistrement flottante « Modifications non enregistrées » (choix 1A du lot 1), toast après enregistrement.

## Données

Liste ordonnée, communs à toutes les pizzas : **nom** (obligatoire), **prix** (obligatoire, « +2,50 € » sur le site),
**détail** facultatif (les choix possibles, séparés par « · »). Valeurs actuelles : Œuf 1,50 ; Légumes 2,00 ; Fromages 2,50 ;
Viandes 3,00 ; Burrata 4,00.

## Comportements

- **Liste éditable** (même composant que les ingrédients de CNT-01, à plusieurs champs) : une ligne = poignée, nom, prix (€),
  croix de retrait ; détail sur une seconde ligne. Pas de tiroir : on modifie directement dans la liste.
- « Ajouter un supplément » en bas : nouvelle ligne vide, focus sur le nom.
- Retirer : la ligne disparaît et une alerte rappelle « … sera retiré à l’enregistrement » ; **pas de confirmation**, c’est
  annulable jusqu’à l’enregistrement (Annuler de la barre).
- Réordonner : glisser la poignée ; au clavier comme CNT-01 (Espace, flèches, Espace).
- Erreurs : nom ou prix vide, prix invalide → message sous le champ, rien n’est enregistré.

## États (planche)

A liste · B prix modifié · C ajout · D retrait · E enregistrés. Mobile 390px et ordinateur 1280px.

## Checklist d'acceptation (recette visuelle)

- [ ] États A à E conformes, avec les 5 vrais suppléments.
- [ ] Ajout, retrait annulable, réordonnancement (souris, doigt, clavier) ; ordre repris sur le site.
- [ ] Barre d’enregistrement et toast ; couleur ambre de la rubrique ; focus visible.
