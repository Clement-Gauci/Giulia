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

## Comportement

- Rotation cumulée modulo 360 (0, 90, 180, 270), appliquée **autour du centre de l'image**. Attention : le contrôleur
  actuel pose `transform-origin: 0 0` et `transform: translate() scale()` ; intégrer la rotation dans ce calcul
  (ou utiliser la propriété CSS `rotate` avec une origine au centre) pour que l'image ne sorte pas du cadre.
- À 90° et 270°, largeur et hauteur s'échangent : **recalculer le zoom minimal** pour que l'image couvre toujours tout
  le cadre (carré pour CNT-01, 4:3 pour CNT-02 : une photo paysage tournée devient portrait et doit remplir la largeur du
  4:3), puis recentrer et borner le déplacement comme aujourd'hui. Le zoom affiché repart à 100 % du nouveau minimum.
- Animation de 200 ms seulement si l'utilisateur n'a pas réduit les animations.
- **Annuler** rend l'angle d'avant l'ouverture ; **Appliquer** envoie l'angle avec le cadrage ; le serveur tourne
  l'original (sans perte, avant recadrage et redimensionnement) puis produit les variantes comme aujourd'hui.
- L'orientation EXIF reste appliquée d'abord (photos d'iPhone) : la rotation manuelle s'y ajoute.

## Checklist

- [ ] Deux boutons à droite du zoom, 44 px en mobile, conformes aux références, en carré et en 4:3.
- [ ] Quatre rotations successives ramènent à l'image d'origine ; l'image couvre toujours le cadre (aucun bord noir).
- [ ] R / Maj+R au clavier, annonce de l'angle, focus visible.
- [ ] Photo enregistrée tournée sur le site (vignette, fiche, bloc pizza du moment).
