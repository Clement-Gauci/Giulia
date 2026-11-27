# CNT-03 Horaires v2 — specs et checklist d'acceptation

**Statut : Validé v2 le 28/11/2026** (itération 1 refusée : « il faudrait beaucoup plus moderne » ; piste A « frise visuelle »
retenue, avec « Appliquer à… »). Ajout du 28/11 sans nouvelle validation : note affichée sous les horaires.
Référence visuelle : https://claude.ai/artifact/Rqx5U7bv9ma8qaBX4Z35G5#page-cnt03i2. Planche : `CNT-03-horaires-v2.html`.

## À livrer

- `../tokens.css` et `../components.css` à jour, recopiés dans `assets/styles/` sans réécriture.
- Coquille **Application** niveau B, entrée de la rubrique active, icône de rubrique dans le titre.
- Barre d’enregistrement flottante « Modifications non enregistrées » (choix 1A du lot 1), toast après enregistrement.

## Données et règles de validation

- 7 jours (lundi → dimanche), chacun **ouvert ou fermé** (interrupteur) et **0 à 2 créneaux**, heure de Paris.
- Un créneau = début et fin au **quart d’heure** (00, 15, 30, 45). Durée minimale 30 minutes.
- **Pas de chevauchement** entre les deux créneaux d’un jour (message : « Ce créneau chevauche celui de 10:00 – 14:30.
  Décalez son début après 14:30. »).
- **Pas de passage à minuit** : la fin est au plus 24:00 et toujours après le début (« La fermeture doit être après
  l’ouverture. »). Un service qui finit après minuit n’est pas prévu.
- Un jour ouvert sans créneau est refusé (« Ajoutez un créneau ou fermez ce jour. »). Jours fériés et congés : Fermetures.
- Erreur : bloc en rouge, message sous la ligne (`aria-describedby`), alerte récapitulative ; rien n’est enregistré.

## Frise (piste A)

- Axe 0 h → 24 h, repères toutes les 3 h ; une ligne par jour : interrupteur + nom, piste, menu « ⋯ ».
- Créneau = bloc sauge avec l’heure. **Souris** : glisser le bloc pour le déplacer, ses bords pour l’étirer ; bulle
  « 17:00 → 22:00 · 5 h » pendant le geste ; clic dans une zone vide = nouveau créneau d’une heure (si moins de 2).
- **Aimant au quart d’heure** pour tous les gestes.
- **Tactile** : piste de 44 px de haut en mobile, cibles de **44 px au moins** (le bloc entier pour déplacer, des zones de
  poignée de 22 px élargies à 44 par une marge invisible pour étirer) ; appui long pour saisir, retour haptique quand
  l’appareil le permet ; le défilement vertical de la page reste possible hors des blocs.
- **Clavier et saisie de repli** (le glisser n’est jamais le seul moyen) : chaque créneau est un `role="slider"` focalisable
  avec `aria-label` (« Vendredi, créneau 2 : 17:00 à 22:00 ») ; flèches ← → : déplacer de 15 min ; Maj + flèches : étirer
  la fin ; Alt + Maj + flèches : étirer le début ; Suppr : retirer ; Entrée : ouvrir les **champs d’heure** sous la ligne
  (`<input type="time" step="900">` début / fin + « Retirer »), toujours disponibles pour le créneau sélectionné.
  Annonce `aria-live` des nouvelles heures.
- **Appliquer à…** (menu de la ligne) : fenêtre « Appliquer les horaires du vendredi à… » avec les 6 autres jours à
  cocher, Annuler / Appliquer ; remplace les créneaux et l’état ouvert ou fermé des jours cochés.
- **Récapitulatif « Tel qu’affiché sur le site »** (encre profonde, comme les blocs vedettes de l’accueil) : statut du
  moment (« Ouvert · ferme à 22:00 »), semaine groupée (« Mar – Jeu … », « Lundi Fermé »), demain ; mis à jour en direct.
  À droite sur ordinateur, en tête en mobile.

## Note affichée sous les horaires (ajout du 28/11)

- Carte « Note affichée sous les horaires » sous la frise : interrupteur **Afficher la note** (masquée = texte conservé).
- Zone de texte, **300 caractères** au plus, compteur (rouge au-delà) ; bouton **« G »** (Gras) qui entoure la sélection de
  `**` — seul formatage possible ; le site rend `**…**` en gras et échappe tout le reste.
- **Aperçu en direct** tel que sur le site : encadré crème du site public (`site-card`, bordure `site-border`, icône
  d’information `site-link`), texte en gras rendu. Trop long : l’aperçu garde la dernière version valide.
- Texte actuel : « Nous proposons les **grandes pizzas à la demande**, de 11h30 à 14h00 et de 18h00 jusqu’à la fermeture. »

## États (planche)

A semaine type · B créneau sélectionné (poignées, bulle, champs de repli) · C « Appliquer à… » · D chevauchement ·
E enregistrés · F note masquée · G note trop longue. Mobile 390px et ordinateur 1280px.

## Checklist d'acceptation (recette visuelle)

- [ ] États A à G conformes, avec les vrais horaires.
- [ ] Glisser, étirer, ajouter : aimant au quart d’heure, bulle d’heure ; au doigt avec des cibles de 44 px.
- [ ] Tout faisable au clavier (flèches, Maj, Suppr, Entrée) et par les champs d’heure.
- [ ] Chevauchement, fin avant début et passage à minuit refusés avec le bon message.
- [ ] « Appliquer à… » copie les créneaux et l’état ouvert ou fermé.
- [ ] Récapitulatif identique au site (même calcul qu’`OpeningStatus`).
- [ ] Note : 300 caractères, gras seul formatage, aperçu fidèle, masquage sans perte du texte.
- [ ] Mobile 375px et ordinateur 1280px ; couleur sauge de la rubrique ; focus visible.
