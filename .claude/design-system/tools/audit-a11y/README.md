# Audit d'accessibilité (lecture seule)

`node audit.mjs <url_de_base> <dossier_de_sortie>` : axe-core + contrôles maison (contrastes, tabulation, cibles,
images, titres, repères, arbre d'accessibilité) sur accueil, contact, nos pizzas, une pizza, mentions légales, en 375 et
1280 px. Variables : `PAGES=/,/contact`, `WIDTHS=1280`, `KBD=14` (parcours clavier réel avec captures du focus).

Prérequis : `vendor/axe.min.js` (axe-core 4.10.2, non versionné) :
`curl -o vendor/axe.min.js https://cdnjs.cloudflare.com/ajax/libs/axe-core/4.10.2/axe.min.js`
