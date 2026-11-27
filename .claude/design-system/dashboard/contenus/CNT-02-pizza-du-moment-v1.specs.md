# CNT-02 Pizza du moment v1 — specs et checklist d'acceptation

**Statut : Lot 1 validé le 28/11/2026 (1A barre d’enregistrement flottante).** Référence visuelle : https://claude.ai/artifact/Rqx5U7bv9ma8qaBX4Z35G5#page-lot1. Planche statique : `CNT-02-pizza-du-moment-v1.html`.

## À livrer

- `../tokens.css` et `../components.css` à jour, recopiés dans `assets/styles/` sans réécriture.
- Coquille **Application** niveau B (voir ACC-02 et CNT-01) : entrée de la rubrique active, icône de rubrique dans le titre.
- Composants communs de CNT-01 réutilisés tels quels (voir « Patterns communs » de `CNT-01-pizzas-v1.specs.md`).

## Données

| Champ | Règle |
|---|---|
| Afficher sur le site | interrupteur ; coupé = l’accueil du site montre la **pizza signature** (`MenuRepositoryInterface::signature()`) ; les champs restent enregistrés |
| Nom | obligatoire |
| Prix | obligatoire, « 16,90 € » |
| Accroche | facultative, 40 caractères, compteur ; affichée au-dessus du nom |
| Présentation | facultative, 400 caractères, compteur |
| Ingrédients | **liste éditable** (composant de CNT-01) |
| Végétarienne, Piquante | cases |
| Photo | facultative, composant d’envoi de CNT-01 (JPEG, PNG, WebP) |

Pas de dates, pas d’historique : une seule pizza du moment à la fois.

**Ajout du 28/11 (sans retour en validation)** : la section Photo est **en tête du formulaire**, juste après l’interrupteur
(cohérent avec le tiroir de CNT-01). Photo en place : vignette 160px, Remplacer, Recadrer, Supprimer, et à côté (ordinateur)
ou dessous (mobile) l’**aperçu du bloc « pizza du moment » de l’accueil du site** (registre `site-*` : carte crème,
surtitre « Pizza du moment · {accroche} », nom, présentation, prix), mis à jour en direct. Aide : « Facultative, mais
conseillée : c’est l’image du bloc pizza du moment de l’accueil du site. »

## Comportements

- **Enregistrement (choix 1A du lot 1)** : dès le premier changement, barre flottante « Modifications non enregistrées »
  avec Annuler et Enregistrer (`.ui-savebar`, `role="region"`). Quitter la page avec des changements : demander
  confirmation. Après enregistrement : toast.
- Pastille d’état dans l’en-tête : « En ligne » (succès) ou « Masquée » (neutre).
- Toast « Pizza du moment enregistrée. » avec le lien « Voir sur le site ».

## Checklist d'acceptation (recette visuelle)

Captures à **375px** et **1280px** comparées à la planche (`tools/recette.py`), écarts classés bloquant ou mineur.

- [ ] États A à G de la planche, dont G « avec photo » et l’aperçu du site.
- [ ] Interrupteur coupé : le site montre la signature ; les champs restent.
- [ ] Liste éditable des ingrédients identique à CNT-01.
- [ ] Mobile 375px et ordinateur 1280px conformes à la planche.
- [ ] Couleur de la rubrique dans la navigation et le titre ; aucune couleur hors `tokens.css`.
- [ ] Focus visible, parcours complet au clavier, libellés et messages reliés aux champs.
