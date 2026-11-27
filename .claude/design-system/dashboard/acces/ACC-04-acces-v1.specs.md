# ACC-04 Accès v1 — specs et checklist d'acceptation

**Statut : Validé le 28/11/2026 avec le lot 2 (présenté dans le canevas Contenus).** Référence visuelle : https://claude.ai/artifact/Rqx5U7bv9ma8qaBX4Z35G5#page-lot2. Planche statique : `ACC-04-acces-v1.html`.

## À livrer

- `../tokens.css` et `../components.css` à jour, recopiés dans `assets/styles/` sans réécriture.
- Coquille **Application** niveau B (voir ACC-02 et CNT-01) : entrée de la rubrique active, icône de rubrique dans le titre.
- Composants communs de CNT-01 réutilisés tels quels (voir « Patterns communs » de `CNT-01-pizzas-v1.specs.md`).

## Comportements

- Ajouter une adresse : champ e-mail + « Ajouter » ; l’adresse peut se connecter dès sa première demande de code,
  sans invitation ni mot de passe. Erreur « Cette adresse a déjà accès. »
- Liste : avatar, adresse, « Dernière connexion … » ; l’adresse connectée porte « Vous » et son bouton « Retirer » est
  désactivé (`title` explicatif).
- **On ne peut ni se retirer soi-même, ni retirer la dernière adresse** : seule adresse, message d’aide « ajoutez-en une
  autre avant de pouvoir retirer la vôtre ».
- Retirer : `alertdialog` « Retirer l’accès de … ? Cette adresse ne pourra plus se connecter et ses sessions ouvertes
  sont fermées immédiatement. » ; cela révoque aussi « Rester connecté ».
- Toast « … peut maintenant se connecter. »

## Checklist d'acceptation (recette visuelle)

Captures à **375px** et **1280px** comparées à la planche (`tools/recette.py`), écarts classés bloquant ou mineur.

- [ ] États A à E de la planche.
- [ ] Impossible de se retirer soi-même ou de retirer la dernière adresse (aussi côté serveur).
- [ ] Retrait = sessions et « Rester connecté » révoqués.
- [ ] Mobile 375px et ordinateur 1280px conformes à la planche.
- [ ] Couleur de la rubrique dans la navigation et le titre ; aucune couleur hors `tokens.css`.
- [ ] Focus visible, parcours complet au clavier, libellés et messages reliés aux champs.
