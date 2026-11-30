# Vérification finale de la production (lecture seule)

Uniquement des GET : aucun formulaire, aucune connexion, aucun clic sur le bandeau cookies. Aucune écriture en production.

1. Tour de référence avant la mise en ligne (déjà fait le 30/11 sur la production d'alors) :
   `node tools/verif-finale/tour.mjs https://giulia-pizza-gorges.fr <dossier-ref>`
2. Après la mise en ligne finale :
   `node tools/verif-finale/tour.mjs https://giulia-pizza-gorges.fr <dossier> <dossier-ref>`
   `python3 tools/verif-finale/rapport.py <dossier> <dossier-ref>` → rapport.md (✔/✖) et index.html (captures et différences)
3. Accessibilité : `node tools/audit-a11y/audit.mjs https://giulia-pizza-gorges.fr <dossier>` (5 pages, 375 et 1280,
   0 violation attendue). Le tour lance aussi axe (WCAG 2.2 AA) sur chaque page.

Pages : accueil, carte, deux fiches (margherita, giulia), contact, mentions, 404, connexion du dashboard (sans se
connecter). Critères : statut HTTP attendu, 0 erreur console, 0 ressource en échec, 0 image cassée, aucun débordement
horizontal, polices chargées, 0 violation axe. Les pixels changés par rapport à la référence sont à relire à l'œil
(changements attendus du lot : encadré « Horaires exceptionnels » s'il y a des jours spéciaux, couleurs déjà en ligne).
axe : `tools/audit-a11y/vendor/axe.min.js` (non versionné, voir tools/audit-a11y/README.md).
