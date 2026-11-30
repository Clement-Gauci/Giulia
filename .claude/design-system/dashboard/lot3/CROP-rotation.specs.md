# Recadrage — rotation par pas de 90° (CNT-01 Pizzas et CNT-02 Pizza du moment) — specs

**Statut : ajout du 30/11/2026, sans nouvelle validation** (demande de Clément). Logique codée par giulia-dashboard.
Références : `etats/CNT01-P-rotation{0,90}-{375,1280}.webp` (carré) et `etats/CNT02-P-rotation{0,90}-{375,1280}.webp` (4:3),
construites dans la vraie fenêtre « Recadrer la photo ».

## Interface

- Sous la zone de recadrage, une seule rangée `.ui-crop-tools` : le champ **Zoom** à gauche (prend la place restante),
  puis le groupe `.ui-crop-rotate` (`role="group"`, `aria-label="Rotation"`) de deux `.ui-icon-btn` à droite.
  Choix : à côté du zoom, parce que ce sont deux réglages de l'image ; la rangée tient en 375 sans passer à la ligne.
- Boutons : **« Tourner à gauche (90°) »** (icône rotate-ccw) puis **« Tourner à droite (90°) »** (rotate-cw), mêmes tracés
  Lucide que le reste. 44 × 44 px en mobile, 40 × 40 à partir de 640 px, bordure `--ui-input` (contrôle 3:1).
- Zone de recadrage : `aria-label` complété par « , R pour tourner » ; au clavier, **R** tourne à droite, **Maj+R** à gauche.
- Annonce `aria-live` (celle du zoom) : « Photo tournée à 90° », « 180° », « 270° », « 0° ».

## Comportement (tel que développé, validé en recette le 30/11)

- Rotation **dans le navigateur** : l'image est redessinée tournée dans un canvas (PNG, sans perte), puis remplace
  l'image de la zone ; recentrage et ajustement au cadre refaits comme à l'ouverture. L'image couvre toujours le cadre,
  en carré comme en 4:3. L'orientation EXIF est appliquée d'abord (`createImageBitmap`, `imageOrientation: 'from-image'`).
- **Appliquer** envoie l'image déjà tournée, réencodée une seule fois en JPEG 0,9 par la chaîne d'envoi existante ;
  **Annuler** abandonne la rotation (rien n'est envoyé).
- Pas d'animation : l'image est remplacée, pas tournée en CSS.

## Checklist

- [ ] Deux boutons à droite du zoom, 44 px en mobile, conformes aux références, en carré et en 4:3.
- [ ] Quatre rotations successives ramènent à l'image d'origine ; l'image couvre toujours le cadre (aucun bord noir).
- [ ] R / Maj+R au clavier, annonce de l'angle, focus visible.
- [ ] Photo enregistrée tournée sur le site (vignette, fiche, bloc pizza du moment).
