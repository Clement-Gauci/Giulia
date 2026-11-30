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
| Photo | facultative, composant d’envoi de CNT-01 (JPEG, PNG, WebP), mais au **format 4:3** (voir plus bas) |

Pas de dates, pas d’historique : une seule pizza du moment à la fois.

**Ajout du 28/11 (sans retour en validation)** : la section Photo est **en tête du formulaire**, juste après l’interrupteur
(cohérent avec le tiroir de CNT-01). Photo en place : vignette 160 × 120 px, Remplacer, Recadrer, Supprimer, et à côté (ordinateur)
ou dessous (mobile) l’**aperçu du bloc « pizza du moment » de l’accueil du site** (registre `site-*` : carte crème,
surtitre « Pizza du moment · {accroche} », nom, présentation, prix), mis à jour en direct. Aide : « Facultative, mais
conseillée : c’est l’image du bloc pizza du moment de l’accueil du site. »

**Format 4:3 (28/11, sans retour en validation)** : la photo de la pizza du moment est en **4:3, 1000 × 750 px**
(format du bloc vedette de l'accueil du site), et non carrée comme les pizzas de la carte (CNT-01 reste en carré).
- Traitement serveur : recadrage 4:3 (centré par défaut), 1000 × 750 px, aide « Format 4:3, 1000 × 750 px, optimisée
  automatiquement. ».
- **Recadrer** : même fenêtre que CNT-01 (`.ui-crop`), mais cadre **4:3** au lieu du carré ; déplacement, zoom 100 à
  300 %, clavier identiques.
- Vignette 160 × 120 px ; aperçu du site : image 128 × 96 px (`.ui-site-preview img`, `object-fit: cover`).

## Comportements

- **Enregistrement (choix 1A du lot 1)** : dès le premier changement, barre flottante « Modifications non enregistrées »
  avec Annuler et Enregistrer (`.ui-savebar`, `role="region"`). Quitter la page avec des changements : demander
  confirmation. Après enregistrement : toast.
- Pastille d’état dans l’en-tête : « En ligne » (succès) ou « Masquée » (neutre).
- Toast « Pizza du moment enregistrée. » avec le lien « Voir sur le site ».

- **Rotation** (ajout du 30/11) : comme CNT-01, en 4:3, voir `../lot3/CROP-rotation.specs.md`.

## Checklist d'acceptation (recette visuelle)

- [ ] Photo en 4:3 (1000 × 750) : recadrage, vignette et aperçu en 4:3 ; les pizzas de la carte restent carrées.

Captures à **375px** et **1280px** comparées à la planche (`tools/recette.py`), écarts classés bloquant ou mineur.

- [ ] États A à G de la planche, dont G « avec photo » et l’aperçu du site.
- [ ] Interrupteur coupé : le site montre la signature ; les champs restent.
- [ ] Liste éditable des ingrédients identique à CNT-01.
- [ ] Mobile 375px et ordinateur 1280px conformes à la planche.
- [ ] Couleur de la rubrique dans la navigation et le titre ; aucune couleur hors `tokens.css`.
- [ ] Focus visible, parcours complet au clavier, libellés et messages reliés aux champs.
