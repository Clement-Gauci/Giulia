# CNT-04 Fermetures exceptionnelles v1 — specs et checklist d'acceptation

**Statut : Lot 1 validé le 28/11/2026 (2A ajout en petite fenêtre, 3A passées gardées 30 jours).** Référence visuelle : https://claude.ai/artifact/Rqx5U7bv9ma8qaBX4Z35G5#page-lot1. Planche statique : `CNT-04-fermetures-v1.html`.

## À livrer

- `../tokens.css` et `../components.css` à jour, recopiés dans `assets/styles/` sans réécriture.
- Coquille **Application** niveau B (voir ACC-02 et CNT-01) : entrée de la rubrique active, icône de rubrique dans le titre.
- Composants communs de CNT-01 réutilisés tels quels (voir « Patterns communs » de `CNT-01-pizzas-v1.specs.md`).

## Données

Une fermeture : **du** (date), **au** (date, incluse), **motif** (interne, jamais affiché). Pendant une fermeture, le site
affiche « En congés » et la date de réouverture (lendemain de « au », première ouverture des horaires).

## Comportements

- Liste « À venir » (la fermeture en cours en tête, badge « En cours »), puis « Passées ». Les fermetures terminées
  depuis plus de **30 jours** sont effacées automatiquement (règle de sobriété déjà en place) ; la liste l’indique.
- Ligne : bloc date (jour, mois), titre « Du jeu. 24 au sam. 26 décembre », description « 3 jours · réouverture le
  dimanche 27 décembre · motif », boutons Modifier et Supprimer (icônes avec `aria-label`).
- Fermeture en cours : alerte avertissement en tête « Le site affiche « En congés » jusqu’au … » + réouverture.
- **Ajout / modification en petite fenêtre (2A)** : Du, Au (inclus), Motif (« Interne, jamais affiché »), aperçu
  « En congés · réouverture le … » calculé en direct. Erreurs : « au » avant « du », chevauchement avec une autre
  fermeture (alerte qui la nomme).
- Suppression : `alertdialog` « Supprimer la fermeture du … au … ? Le site affichera les horaires habituels ces jours-là. »
- Vide : « Aucune fermeture prévue. Le site suit les horaires habituels… » + bouton d’ajout.

## Checklist d'acceptation (recette visuelle)

Captures à **375px** et **1280px** comparées à la planche (`tools/recette.py`), écarts classés bloquant ou mineur.

- [ ] États A à G de la planche ; vide quand la base n’a aucune fermeture.
- [ ] Réouverture calculée avec les horaires (ex. mardi 10:00 après un lundi fermé).
- [ ] Chevauchement refusé avec un message qui nomme l’autre fermeture.
- [ ] Purge à 30 jours reflétée dans la liste des passées.
- [ ] Mobile 375px et ordinateur 1280px conformes à la planche.
- [ ] Couleur de la rubrique dans la navigation et le titre ; aucune couleur hors `tokens.css`.
- [ ] Focus visible, parcours complet au clavier, libellés et messages reliés aux champs.
