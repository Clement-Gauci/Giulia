# CNT-06 Carte PDF v1 — specs et checklist d'acceptation

**Statut : Lot 2 validé le 28/11/2026.** Référence visuelle : https://claude.ai/artifact/Rqx5U7bv9ma8qaBX4Z35G5#page-lot2. Planche statique : `CNT-06-carte-pdf-v1.html`.

## À livrer

- `../tokens.css` et `../components.css` à jour, recopiés dans `assets/styles/` sans réécriture.
- Coquille **Application** niveau B (voir ACC-02 et CNT-01) : entrée de la rubrique active, icône de rubrique dans le titre.
- Composants communs de CNT-01 réutilisés tels quels (voir « Patterns communs » de `CNT-01-pizzas-v1.specs.md`).

## Comportements

- Fichier en ligne : nom, poids, « en ligne depuis le … », bouton « Voir » (nouvel onglet).
- Remplacer : zone d’envoi « Choisir un PDF » (glisser-déposer), **PDF uniquement, 10 Mo au plus** (plafond validé par Clément le 28/11 : c’est le **seul refus d’envoi** de tout le dashboard ; jamais de refus faute de place, voir SYS-01). Le nouveau fichier
  remplace l’ancien **à la même adresse** (`/menu.pdf`) : les liens déjà partagés restent valables.
- Envoi : carte de fichier avec barre de progression et « Annuler ».
- Mauvais format : alerte « Ce fichier n’est pas un PDF. … n’a pas été envoyé. Exportez la carte en PDF, puis renvoyez-la. »
- Plus de 10 Mo : alerte « Le PDF dépasse 10 Mo. Réduisez-le (export « taille réduite ») puis renvoyez-le. » ; rien n’est remplacé.
- Remplacée : la carte affiche le nouveau fichier, toast « Nouvelle carte en ligne. »
- L’affichage du lien vers la carte sur le site se règle dans CNT-08.

## Checklist d'acceptation (recette visuelle)

Captures à **375px** et **1280px** comparées à la planche (`tools/recette.py`), écarts classés bloquant ou mineur.

- [ ] États A à E de la planche, dont E (PDF de plus de 10 Mo).
- [ ] Même adresse après remplacement ; cache du navigateur contourné (version ou en-têtes).
- [ ] Mobile 375px et ordinateur 1280px conformes à la planche.
- [ ] Couleur de la rubrique dans la navigation et le titre ; aucune couleur hors `tokens.css`.
- [ ] Focus visible, parcours complet au clavier, libellés et messages reliés aux champs.
