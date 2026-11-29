# CNT-01 Pizzas — réordonner la carte sur téléphone (mode « Réordonner ») — specs

**Statut : correctif de conception du 29/11/2026, sans nouvelle validation** (demande de giulia-master : les associés
sont surtout sur téléphone). Corrige un oubli de CNT-01 v1 : en mobile, la poignée était masquée
(`.ui-row .ui-handle { display: none }` sous 640 px) sans autre moyen de réordonner.
Références : `etats/CNT01-R-bouton-*.webp`, `etats/CNT01-R-reordonner-*.webp` (375 et 1280).

## Comportement

- Barre d'outils de la liste (recherche, filtres) : nouveau bouton contour petit **« Réordonner »** (icône flèches haut
  et bas), sur toutes les largeurs. En mobile, il passe à la ligne sous les filtres.
- Activé, la liste passe en **mode réordonner** (`.is-reordering` sur `.ui-main`) :
  - la barre d'outils est remplacée par `.ui-reorder-bar` (`role="region"`, `aria-label="Réordonner la carte"`) :
    « **Réordonner la carte** · Flèches ou poignée, dans chaque catégorie. Enregistré à chaque déplacement. » et le bouton
    principal **« Terminé »** ;
  - chaque ligne montre la **poignée** (y compris en mobile) et deux boutons de 44 px **« Monter {Nom} »** et
    **« Descendre {Nom} »** (`.ui-row-move`) ; le premier « Monter » et le dernier « Descendre » de chaque catégorie sont
    désactivés (`aria-disabled`) ;
  - l'interrupteur, le prix à droite, la description et les étiquettes sont masqués ; toucher la ligne n'ouvre pas la
    fiche (le mode sert à trier, sans fausse manipulation) ; le prix reste sous le nom ;
  - le filtre et la recherche sont remis à « Toutes » (on trie la carte entière).
- Chaque déplacement (flèche ou glisser de la poignée) est **enregistré aussitôt** ; la ligne déplacée est surlignée un
  court instant (`.is-moved`, fond terracotta clair) et une annonce `aria-live` dit « Giulia déplacée en position 3 sur 7 ».
  Après un déplacement à la flèche, le focus reste sur le même bouton de la même pizza.
- Le glisser se fait **uniquement par la poignée** (touch-action: none sur la poignée seule, la ligne défile au doigt).
- Hors de ce mode, l'écran est inchangé : sur ordinateur la poignée reste visible et le glisser direct fonctionne comme
  aujourd'hui ; en mobile la poignée reste masquée.
- « Terminé » quitte le mode ; Échap aussi.

## CSS

Section « Réordonner la carte en mobile » de `../components.css` : `.ui-reorder-btn`, `.ui-reorder-bar`, `.ui-row-move`,
`.is-reordering …`, `.is-moved`.

## Checklist

- [ ] Sur téléphone (375), « Réordonner » puis les flèches : l'ordre change, il est enregistré et repris sur le site.
- [ ] Glisser par la poignée au doigt en mode réordonner ; la page défile quand on balaie sur la ligne.
- [ ] Premier « Monter » et dernier « Descendre » désactivés ; annonce aria-live ; focus conservé.
- [ ] Interrupteur et ouverture de la fiche inactifs dans le mode ; « Terminé » et Échap en sortent.
