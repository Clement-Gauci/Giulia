# CNT-01 Catégories de pizzas — specs et checklist d'acceptation

**Statut : Validé le 29/11/2026** (Clément, choix 4A, « c'est parfait »). Ajout à CNT-01 Pizzas v1.
Planche : https://claude.ai/artifact/DN9yTGtNazqxmGef8ZTFTH. Références : `etats/CNT01-K-*.webp` (375 et 1280).

## Accès

- En-tête de l'écran Pizzas : bouton contour **« Catégories »** (icône liste) **avant** « Ajouter une pizza ».
  En mobile, les deux boutons passent à la ligne sous la description (état `CNT01-K-bouton`).
- Ouvre un **tiroir latéral** (choix 4A), même composant que l'édition d'une pizza (`.ui-sheet`, 560 px, plein écran en
  mobile) : titre « Catégories de la carte », sous-titre « Titre et surtitre affichés sur la page « Nos pizzas », dans
  cet ordre. »

## Contenu du tiroir

- Une ligne `.ui-cat` par catégorie, dans l'ordre de la carte : poignée (réordonner, souris, doigt via la poignée seule,
  clavier comme les ingrédients) · **Titre** (obligatoire, 60 caractères) · **Surtitre** (facultatif, **60 caractères**,
  placeholder « Surtitre (facultatif) ») · corbeille · sous les champs « 7 pizzas » / « Aucune pizza ».
  Mobile : titre et surtitre l'un sous l'autre ; ordinateur : côte à côte.
- **« Ajouter une catégorie »** : nouvelle ligne en dernier, focus sur son titre.
- Aide sous la liste : « 4 catégories sur 8 au plus. Une catégorie ne peut être supprimée que si elle est vide. »
- Pied : Annuler · **Enregistrer** (tout est enregistré d'un coup ; quitter avec des modifications : confirmation, comme
  le tiroir des pizzas).

## Règles

- **8 catégories au plus** : à 8, « Ajouter une catégorie » est désactivé (`aria-disabled`) et l'aide devient « 8
  catégories sur 8 : supprimez une catégorie vide pour en ajouter une autre. » (état `maximum`).
- **Supprimer** seulement une catégorie **vide** (aucune pizza, en ligne ou masquée). Sinon la corbeille est atténuée
  (`aria-disabled="true"`, reste focusable) ; l'activer affiche sous la ligne la note `.ui-inline-note` (`role="status"`) :
  « Elle contient 7 pizzas : déplacez-les d'abord dans une autre catégorie (ouvrez chaque pizza, champ « Catégorie »),
  puis supprimez-la. » (état `non-vide`). Supprimer une catégorie vide la retire de la liste (Annuler possible tant que
  rien n'est enregistré).
- Longueurs (arbitrage du 29/11, taille des colonnes) : titre obligatoire, 60 caractères ; surtitre facultatif,
  60 caractères. Pas de compteur (décision du 30/11 : titres actuels de 23 caractères au plus, tiroir déjà dense) :
  `maxlength="60"` suffit. Sur le site, un surtitre vide
  masque sa ligne au-dessus du titre.
- Titre vide : « Saisissez le titre de la catégorie. » sous le champ, `aria-invalid` (état `nouvelle-erreur`).
  Titre en double : « Une autre catégorie porte déjà ce titre. »
- Le champ « Catégorie » du tiroir d'une pizza liste les catégories dans cet ordre. Une catégorie sans pizza en ligne
  n'apparaît pas sur le site. L'ordre et les textes sont repris sur « Nos pizzas » (titre de section et surtitre).
- Si une URL ou une ancre du site dépend du titre, elle reste stable (identifiant interne) : renommer ne casse aucun lien.

## États (planche `etats/`)

bouton · categories · non-vide · nouvelle-erreur · maximum. 375 et 1280.

## Checklist d'acceptation

- [ ] Bouton « Catégories » en tête de Pizzas ; tiroir conforme en 375 et 1280.
- [ ] Renommer titre et surtitre, réordonner, ajouter : repris sur « Nos pizzas » après enregistrement.
- [ ] Suppression refusée si la catégorie contient des pizzas, avec le message exact ; acceptée si vide.
- [ ] 8 au plus ; messages d'erreur exacts ; focus sur le premier champ en erreur.
- [ ] Tactile : la liste défile au doigt, seule la poignée sert à glisser.
