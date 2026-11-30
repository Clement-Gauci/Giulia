# CNT-01 Pizzas v1 — specs et checklist d'acceptation

**Statut : Validé v1 le 28/11/2026** (Clément : 1A tiroir latéral, 2A lignes par catégorie ; ingrédients en liste
éditable et diamètre facultatif demandés en commentaire). Correction du 28/11 : formats photo JPEG, PNG, WebP (pas de HEIC côté serveur). Premier écran de gestion : il fixe les **patterns
communs** réutilisés par tous les écrans Contenus (section dédiée plus bas).
Référence visuelle : canevas « Dashboard · Contenus », page « CNT-01 Pizzas »
(https://claude.ai/artifact/Rqx5U7bv9ma8qaBX4Z35G5#page-cnt01). Planche statique : `CNT-01-pizzas-v1.html`.

## À livrer

- `../tokens.css` et `../components.css` à jour : les recopier dans `assets/styles/`, sans réécrire le CSS.
- Route `/admin/pizzas`, dans la coquille **Application** (voir ACC-02), rubrique active « Pizzas ».
- Composants Twig dans `templates/admin/ui/` : liste triable, tiroir, interrupteur, liste éditable, envoi de photo,
  fenêtre de confirmation, toast, état vide, squelette. Ils servent ensuite à CNT-02 à CNT-08.

## Données (une pizza)

| Champ | Saisie | Règle |
|---|---|---|
| Nom | texte | obligatoire ; « Saisissez le nom de la pizza. » |
| Catégorie | liste déroulante | les 3 catégories de la carte, **fixes** (pas d'écran de gestion) |
| Prix | texte décimal + « € » | obligatoire, virgule ou point acceptés ; « Saisissez un prix, par exemple 14,50. » ; affichage « 14,50 € » |
| Diamètre | nombre + « cm » | **facultatif**, champ vide par défaut, placeholder « 33 » ; aide « Laissé vide, la pizza fait 33 cm. » ; vide en base = 33 cm ; la liste affiche le badge « 20 cm » seulement si différent de 33 |
| Ingrédients | **liste éditable** | une ligne par ingrédient, dans l'ordre d'affichage ; « Ajouter un ingrédient » ; croix pour retirer ; poignée pour réordonner |
| Végétarienne, Piquante | cases à cocher | tags affichés « Végé », « Piquante » |
| Allergènes | 14 cases INCO | Gluten, Crustacés, Œufs, Poissons, Arachides, Soja, Lait, Fruits à coque, Céleri, Moutarde, Graines de sésame, Anhydride sulfureux et sulfites, Lupin, Mollusques. Aucun coché : badge « Allergènes à renseigner » dans la liste et alerte dans le tiroir |
| En ligne sur le site | interrupteur | désactivée = masquée de la carte, conservée ici |
| Pizza signature | interrupteur | **une seule** : l'activer la retire de l'autre (aide « l'activer ici la retire de la Giulia ») |
| Photo | envoi | facultative ; voir « Envoi de photo » |

## États (planche)

L1 liste · C1 chargement · C2 erreur de chargement · C3 recherche sans résultat · E1 modifier (tiroir) · E2 nouvelle
pizza avec erreurs · P1 photo en cours d'optimisation · P2 recadrage carré · S1 confirmation de suppression ·
T1 pizza masquée (toast) · R1 réordonner. Mobile 390px et ordinateur 1280px pour chacun.

## Comportements

- **Liste** : une section par catégorie (titre, surtitre, nombre), ordre de la carte. Ligne : poignée, vignette 40px
  (icône si pas de photo), nom + badges (Signature, Végé, Piquante, diamètre ≠ 33, Allergènes à renseigner),
  ingrédients sur une ligne tronquée, prix, interrupteur. Clic sur la ligne : ouvre le tiroir.
- **Recherche** : nom et ingrédients, sans accents ni casse. **Filtre** : Toutes / En ligne / Masquées, avec compteurs.
- **Interrupteur « en ligne »** dans la liste : enregistré tout de suite, toast « {Nom} masquée sur le site. » ou
  « … de nouveau en ligne. » avec « Annuler » (5 s).
- **Réordonner** (correctif du 29/11) : en mobile, la poignée n'est visible qu'en **mode « Réordonner »** (bouton de la barre d'outils, flèches monter/descendre de 44 px) : voir `../lot3/CNT-01-reordonner.specs.md`. Sur ordinateur, glisser la poignée dans sa catégorie ; au clavier, poignée au focus, Espace pour saisir, flèches,
  Espace pour poser, Échap pour annuler ; annonce `aria-live` (« Diavola déplacée en position 4 sur 7 »). Enregistré
  au dépôt, toast discret.
- **Tiroir** (1A) : 560px à droite sur un voile, plein écran en mobile ; titre = nom de la pizza (« Nouvelle pizza »
  en création), sous-titre catégorie · « modifiée le … » ; corps qui défile ; pied fixe Supprimer (édition seulement),
  Annuler, Enregistrer / Créer la pizza. Échap ou voile = fermer ; si des modifications ne sont pas enregistrées,
  demander confirmation. La ligne éditée est marquée dans la liste.
- **Erreurs** : alerte récapitulative en tête du tiroir (« 2 champs à corriger. La pizza n'est pas enregistrée. ») et
  message sous chaque champ (`aria-invalid`, `aria-describedby`), focus sur le premier champ en erreur.
- **Suppression** : `alertdialog` « Supprimer la {Nom} ? » — « Elle disparaîtra de la carte du site, avec sa photo.
  Cette action est définitive. Pour la retirer temporairement, désactivez-la plutôt. » — Annuler / Supprimer la pizza.
- **Enregistrement** : toast « {Nom} enregistrée. », le tiroir se ferme.

## Envoi de photo (composant commun)

- Formats acceptés par le serveur : **JPEG, PNG et WebP**, de toute taille : aucune photo n'est refusée pour son poids ni faute de place (GD sur l'hébergement ne décode pas le HEIC).
  Glisser-déposer ou galerie (mobile : appareil photo ou galerie). Le HEIC n'est pris que si le navigateur le convertit
  avant l'envoi (iOS fournit du JPEG au champ fichier ; conversion par canvas quand le navigateur sait lire l'image) ;
  sinon, message clair : « Format non pris en charge. Exportez la photo en JPEG. »
- Pendant le traitement : vignette floutée, « Optimisation de la photo… », barre de progression, nom et poids.
- Traitement serveur : recadrage carré (centre par défaut), puis 760px et 380px en WebP (comme les photos actuelles).
- Photo en place : vignette 112px, « Carrée, 760 × 760 px, optimisée automatiquement », Remplacer, Recadrer, Supprimer.
- **Recadrer** : fenêtre avec l'image dans un carré, déplacement à la souris ou au doigt, zoom 100 à 300 %,
  Annuler / Appliquer ; au clavier, flèches pour déplacer et +/− pour zoomer.
- Seule erreur : « Format non pris en charge. Exportez la photo en JPEG. » Jamais de refus pour le poids ni faute de place
  (décision du 28/11 : à 85 Mo, le site fait le ménage automatiquement, voir SYS-01).

## Patterns communs (à réutiliser)

| Pattern | Où | Classes |
|---|---|---|
| Coquille Application, niveau B | tous les écrans | `.ui-app`, `.ui-sidebar` (entrées `data-hue`), `.ui-page-head[data-hue]` + `.ui-page-icon` |
| Liste triable | Pizzas, Suppléments | `.ui-list`, `.ui-list-head`, `.ui-row`, `.ui-handle`, `.ui-switch` |
| Tiroir d'édition | Pizzas (et tout formulaire long lié à une ligne) | `.ui-overlay`, `.ui-sheet`, `-head`, `-body`, `-foot` |
| Liste éditable | ingrédients (Pizzas, Pizza du moment) | `.ui-itemlist`, `.ui-item`, `.ui-item-add` |
| Envoi de photo | Pizzas, Pizza du moment | `.ui-dropzone`, `.ui-photo`, `.ui-progress`, `.ui-crop` |
| Confirmation | toute suppression | `.ui-dialog` (`role="alertdialog"`), bouton `.ui-btn--destructive` |
| Toast | tout enregistrement | `.ui-toast` (`role="status"`), action « Annuler » quand c'est réversible |
| États de liste | toutes les listes | `.ui-skeleton`, `.ui-empty` |

## Accessibilité

- Interrupteurs `role="switch"` + `aria-checked` + `aria-label` qui nomme la pizza.
- Tiroir et fenêtres : `role="dialog"` ou `alertdialog`, `aria-modal`, titre relié, focus piégé, retour du focus.
- Poignées : bouton avec `aria-label="Déplacer {Nom}"`, tri au clavier (voir Réordonner).
- Champs : libellés visibles ; 44px de haut en mobile, texte 16px (pas de zoom iOS).
- Couleur jamais seule : badges avec un mot, erreurs avec icône et texte.

- **Rotation** (ajout du 30/11) : deux boutons « Tourner à gauche / à droite (90°) » à côté du zoom, voir `../lot3/CROP-rotation.specs.md`.

## Checklist d'acceptation (recette visuelle)

Captures à **375px** et **1280px** comparées à `CNT-01-pizzas-v1.html` ; écarts classés bloquant ou mineur.

- [ ] Les 11 états atteignables et conformes, avec les vraies pizzas de la base.
- [ ] Icône terracotta de la rubrique dans le titre, entrée « Pizzas » active dans la barre latérale.
- [ ] Interrupteur de la liste : enregistrement immédiat, toast avec Annuler, compteurs à jour.
- [ ] Réordonner à la souris, au doigt et au clavier ; ordre repris sur le site.
- [ ] Tiroir 560px (plein écran en mobile), fermeture Échap et voile, confirmation si non enregistré.
- [ ] Ingrédients : ajout, retrait, réordonnancement ; ordre repris sur le site.
- [ ] Diamètre vide par défaut, placeholder 33, vide = 33 cm ; badge seulement si différent.
- [ ] Une seule signature ; activer la signature d'une pizza la retire de l'autre.
- [ ] Photo : JPEG, PNG, WebP ; HEIC converti par le navigateur quand il le peut, sinon message « Format non pris en charge » ; progression, recadrage carré, 760 et 380px en WebP.
- [ ] 14 allergènes, badge « Allergènes à renseigner » tant qu'aucun n'est coché.
- [ ] Suppression confirmée, toast après enregistrement.
- [ ] Focus visible partout, aucune couleur hors `tokens.css`.
