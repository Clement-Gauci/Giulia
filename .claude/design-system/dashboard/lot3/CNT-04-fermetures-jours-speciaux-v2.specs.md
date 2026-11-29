# CNT-04 v2 Fermetures et jours spéciaux — specs et checklist d'acceptation

**Statut : Validé v2 le 29/11/2026** (Clément, choix 1A, « c'est parfait »). Remplace CNT-04 v1 (Fermetures).
Planche validée : https://claude.ai/artifact/DN9yTGtNazqxmGef8ZTFTH. États de référence : `etats/CNT04v2-*.webp`
(375 et 1280). Les maquettes sont construites dans le vrai écran v1 : mêmes classes, seul le contenu change.

## À livrer

- `../components.css` à jour (section « Lot 3 » : `.ui-kind`, `.ui-choice`, `.ui-slots`, `.ui-slot`, `.ui-minitrack`).
- Écran `/admin/fermetures` renommé **« Fermetures et jours spéciaux »** (titre de page et entrée du menu, rubrique prune,
  même icône). Bouton principal **« Ajouter un jour »**.
- Description : « Jours fermés (congés, jours fériés) ou jours aux horaires différents : le site les affiche à la place
  des horaires habituels. »

## Données (un jour spécial)

| Champ | Règle |
|---|---|
| Type | `fermé` (existant) ou `horaires` |
| Du, Au (inclus) | dates ; Au ≥ Du ; même date pour un seul jour |
| Créneaux (type `horaires`) | **1 à 4**, chacun « de HH:MM à HH:MM » ; mêmes règles que CNT-03 : ≥ 30 min, pas de chevauchement entre créneaux, pas de passage après minuit |
| Motif | facultatif, 120 caractères, interne, jamais affiché |

- Une période ne peut pas chevaucher une autre période (fermée ou spéciale).
- Les jours spéciaux **remplacent** les horaires habituels de ces dates : statut « Ouvert / Fermé » du site, accueil du
  dashboard, encadré public « Horaires exceptionnels » (voir `PUB-horaires-exceptionnels.specs.md`).
- Effacés 30 jours après la fin, comme les fermetures.

## Liste

- Une seule liste « À venir » puis « Passés », triée par date. Chaque ligne : vignette de date, titre (« Jeu. 24 décembre »
  ou « Du ven. 25 au sam. 26 décembre »), **pastille de type** : `ui-kind--closed` « Fermé » (prune) ou
  `ui-kind--special` « Horaires spéciaux » (vert sauge, texte #3f6435, 6,4:1), puis la description :
  - fermé : « N jours · réouverture le … · motif » (inchangé) ;
  - horaires spéciaux : « 10:00 – 14:30 · 18:00 – 22:00 · motif ».
- Vide : état vide « Aucun jour fermé ni horaire spécial à venir » + phrase d'aide (état B).

## Fenêtre d'ajout ou de modification

- En tête, le **choix** `.ui-choice` (deux boutons pleine largeur, `aria-pressed`) : **Fermé** | **Horaires spéciaux**.
  Titre de la fenêtre : « Nouveau jour fermé » / « Jour aux horaires spéciaux » (« Modifier … » en édition).
- Du / Au (inclus), comme en v1.
- Type « Horaires spéciaux » (choix 1A) : fieldset **Créneaux** (aide « 1 à 4 ») ; une ligne `.ui-slot` par créneau :
  `input type="time"` « Ouverture » · « à » · `input type="time"` « Fermeture » · bouton croix « Retirer ce créneau »
  (désactivé s'il ne reste qu'un créneau). **« Ajouter un créneau »** ajoute une ligne (18:00 – 22:00 par défaut ; masqué
  à 4). Sous les lignes, la **frise d'aperçu** `.ui-minitrack` de 0h à 24h, en lecture seule (`aria-hidden`), mise à jour
  en direct ; un créneau en erreur y est rouge. **Aucun glisser.**
- Motif (inchangé).
- Aperçu « Ce jour-là, le site affichera » (`.ui-preview`, `aria-live="polite"`) :
  - fermé : « **En congés** · réouverture le dimanche 27 décembre » (inchangé) ;
  - horaires : « **Horaires exceptionnels** · jeu. 24 déc. : 12h – 14h · 18h – 22h » (format du site).
- Boutons : Annuler · « Ajouter la fermeture » / « Ajouter le jour » (« Enregistrer » en édition).

## Erreurs

- Créneau (état F) : message sous la ligne, champs `aria-invalid` : « Ce créneau chevauche le précédent (12:00 – 14:00). »,
  « Un créneau dure au moins 30 minutes. », « L'heure de fermeture doit être après l'ouverture (pas de passage après
  minuit). » ; alerte récapitulative en tête « N créneau(x) à corriger. Le jour spécial n'est pas enregistré. »
- Chevauchement de dates (état G) : alerte en tête « **Ces dates chevauchent une fermeture.** Du ven. 25 au sam. 26
  décembre est déjà fermé. Modifiez cette fermeture, ou choisissez d'autres dates. » (« … un jour spécial » selon le
  type), Du et Au `aria-invalid`, aperçu masqué.
- Focus sur le premier champ en erreur.

## États (planche `etats/`)

A liste · B vide · C ajout fermé · D ajout horaires (1 créneau) · E deux créneaux · F erreur de créneau · G chevauchement
d'une fermeture. 375 et 1280 pour chacun.

## Checklist d'acceptation

- [ ] Titre, menu et bouton renommés ; pastilles « Fermé » / « Horaires spéciaux » dans la liste.
- [ ] Le choix Fermé / Horaires spéciaux bascule la fenêtre sans perdre les dates ni le motif.
- [ ] 1 à 4 créneaux, champs d'heure natifs (clavier du téléphone), frise d'aperçu à jour, aucun glisser.
- [ ] Règles des créneaux et des dates appliquées, messages exacts ci-dessus.
- [ ] Aperçu au format du site ; le site, l'accueil du dashboard et l'encadré public respectent les horaires spéciaux.
- [ ] Champs à 44 px en mobile, focus visible, tout faisable au clavier.
