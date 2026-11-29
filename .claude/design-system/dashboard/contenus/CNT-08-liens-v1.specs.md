# CNT-08 Liens et coordonnées v1 — specs et checklist d'acceptation

**Statut : Lot 2 validé le 28/11/2026 (pattern Paramètres).** Référence visuelle : https://claude.ai/artifact/Rqx5U7bv9ma8qaBX4Z35G5#page-lot2. Planche statique : `CNT-08-liens-v1.html`.

## À livrer

- `../tokens.css` et `../components.css` à jour, recopiés dans `assets/styles/` sans réécriture.
- Coquille **Application** niveau B (voir ACC-02 et CNT-01) : entrée de la rubrique active, icône de rubrique dans le titre.
- Composants communs de CNT-01 réutilisés tels quels (voir « Patterns communs » de `CNT-01-pizzas-v1.specs.md`).

## Données (groupes)

- Réseaux sociaux : Instagram (instagram.com), Facebook (facebook.com).
- Commande et avis : lien de commande (foxorders.com), avis Google (g.page ou google.com), groupe WhatsApp anti-gaspi (chat.whatsapp.com).
- Venir et nous joindre : itinéraire (google.com/maps), téléphone, e-mail de contact, carte PDF (affichage seulement ; le fichier se remplace dans CNT-06).

## Comportements

- **Chaque lien a son interrupteur** : désactivé, il est masqué du site mais garde son adresse ; la ligne est atténuée,
  pastille « Masqué sur le site », champ toujours modifiable.
- Validation en ligne : https obligatoire et domaine attendu (indiqué sous le champ) ; message qui dit quoi copier.
- « Tester ↗ » ouvre le lien dans un nouvel onglet (`target="_blank" rel="noopener"`).
- **Téléphone et e-mail ne peuvent jamais être vidés** (mentions légales), seulement masqués : aide explicite.
- **Ajout du 28/11** : si le lien de commande **et** le téléphone sont tous deux désactivés, alerte d’avertissement non
  bloquante en tête : « Plus aucun moyen de commander n’apparaîtra sur le site. » (l’enregistrement reste possible).
- **Itinéraire désactivé** : le site utilise un lien Maps calculé depuis l’adresse officielle (aide explicite).
- **Enregistrement (choix 1A du lot 1)** : dès le premier changement, barre flottante « Modifications non enregistrées »
  avec Annuler et Enregistrer (`.ui-savebar`, `role="region"`). Quitter la page avec des changements : demander
  confirmation. Après enregistrement : toast.

## Mentions légales (ajout du 29/11, livré par le dev, sans nouvelle validation)

Section « Mentions légales » en dernier : **Directeur de la publication**, texte, **obligatoire**, **120 caractères** au plus,
sans interrupteur (toujours affiché dans les mentions légales du site). Aide : « Obligatoire : la personne responsable du
contenu du site, affichée dans les mentions légales. » Vide : erreur sous le champ, comme pour le téléphone et l'e-mail.

## Checklist d'acceptation (recette visuelle)

Captures à **375px** et **1280px** comparées à la planche (`tools/recette.py`), écarts classés bloquant ou mineur.

- [ ] États A à E de la planche, dont E (avertissement « plus aucun moyen de commander »).
- [ ] Interrupteur par lien, adresse conservée quand il est désactivé.
- [ ] Téléphone et e-mail impossibles à vider ; itinéraire de repli sur le site.
- [ ] « Tester » dans un nouvel onglet ; domaines vérifiés.
- [ ] Mobile 375px et ordinateur 1280px conformes à la planche.
- [ ] Couleur de la rubrique dans la navigation et le titre ; aucune couleur hors `tokens.css`.
- [ ] Focus visible, parcours complet au clavier, libellés et messages reliés aux champs.
