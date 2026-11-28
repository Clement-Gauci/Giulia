# CNT-05 Annonce v1 — specs et checklist d'acceptation

**Statut : Lot 1 validé le 28/11/2026 (1A barre d’enregistrement flottante).** Référence visuelle : https://claude.ai/artifact/Rqx5U7bv9ma8qaBX4Z35G5#page-lot1. Planche statique : `CNT-05-annonce-v1.html`.

## À livrer

- `../tokens.css` et `../components.css` à jour, recopiés dans `assets/styles/` sans réécriture.
- Coquille **Application** niveau B (voir ACC-02 et CNT-01) : entrée de la rubrique active, icône de rubrique dans le titre.
- Composants communs de CNT-01 réutilisés tels quels (voir « Patterns communs » de `CNT-01-pizzas-v1.specs.md`).

## Icône de la rubrique

**Bandeau d’annonce** (rectangle avec une barre en haut et deux lignes de texte), choisi par Clément le 28/11 à la place du
mégaphone (« on dirait un son »). Même tracé partout : barre latérale, pastille ambre du titre, carte de l’accueil.

## Données

Un seul message : **afficher** (interrupteur), **titre** (60 car.), **texte** (300 car.), **programmation**
facultative du … au … inclus. Sans dates, l’annonce reste affichée tant qu’elle est activée.

**Correction du 28/11 (sans nouvelle validation)** : le **texte** fait **300 caractères au maximum** (et non 200) et il est
**obligatoire quand l’annonce est active**, comme le titre. Annonce active et texte vide : message sous le champ
« Saisissez le texte de l’annonce. » (`aria-invalid`, `aria-describedby`), alerte récapitulative et focus sur le champ,
comme les autres erreurs. Compteur « n/300 » ; plus de mention « Facultatif ». Annonce inactive : titre et texte peuvent
rester vides.

## Comportements

- **Enregistrement (choix 1A du lot 1)** : dès le premier changement, barre flottante « Modifications non enregistrées »
  avec Annuler et Enregistrer (`.ui-savebar`, `role="region"`). Quitter la page avec des changements : demander
  confirmation. Après enregistrement : toast.
- Pastille d’en-tête : « En ligne », « Programmée · 1er – 31 déc. » ou « Inactive ».
- Aperçu du bandeau tel qu’affiché en haut de toutes les pages du site (encre, texte crème), mis à jour en direct ;
  inactive : « Aucune annonce : le haut du site reste vide. »
- Programmation : interrupteur « Afficher seulement entre deux dates » qui révèle Du / Au.

## Checklist d'acceptation (recette visuelle)

Captures à **375px** et **1280px** comparées à la planche (`tools/recette.py`), écarts classés bloquant ou mineur.

- [ ] États A à E de la planche.
- [ ] Compteurs de caractères (titre /60, texte /300), aperçu en direct.
- [ ] Annonce active : titre et texte obligatoires ; inactive : les deux peuvent rester vides.
- [ ] Programmation respectée côté site (fuseau Europe/Paris).
- [ ] Mobile 375px et ordinateur 1280px conformes à la planche.
- [ ] Couleur de la rubrique dans la navigation et le titre ; aucune couleur hors `tokens.css`.
- [ ] Focus visible, parcours complet au clavier, libellés et messages reliés aux champs.
