# SYS-01 Santé du site v1 — specs et checklist d'acceptation

**Statut : Validé v1 le 28/11/2026** (Clément : « validé, parfait » ; choix 1A). Écran `/admin/systeme` (lot L0-bis).
Référence visuelle : https://claude.ai/artifact/Rqx5U7bv9ma8qaBX4Z35G5#page-sys01. Planche statique : `SYS-01-sante-v1.html`.

## À livrer

- `../tokens.css` et `../components.css` à jour, recopiés dans `assets/styles/` sans réécriture.
- Coquille **Application** niveau B. Rubrique « Santé du site », couleur **neutre** (`data-hue="n"`), icône « activité ».
- **Accès (choix 1A)** : entrée « Santé du site » dans le groupe **Réglages, sous Accès**, sur **tous** les écrans. Une
  **pastille** (`.ui-nav-dot`) apparaît sur l'entrée seulement s'il y a un point à voir : orange (attention), rouge
  (problème), avec un `aria-label` (« Un point à vérifier », « Un problème »). Aucune pastille quand tout va bien.

## Modèle de vue

- **Statut global** : `ok` | `attention` | `erreur` (le pire des contrôles et de la place) et une phrase de résumé.
- **Groupes** (dans cet ordre), chacun avec des contrôles `{libellé, statut ok|warn|error, valeur lue, explication,
  action facultative}` :
  - **Serveur** : version de PHP ; `pdo_sqlite` ; `gd` avec WebP ; `exif`.
  - **Configuration** : base SQLite (chemin, taille ; erreur si introuvable ou en lecture seule) ; adresse du site ;
    envoi des e-mails.
  - **Données** : dernière sauvegarde (attention au-delà de **36 h**, elle est quotidienne) ; dernier entretien ;
    dernière migration automatique et son résultat.
- **Place** : utilisée, sur **100 Mo**, répartition code / photos / PDF / sauvegardes / journaux (octets).
  Repères : **75 Mo « presque plein »** (attention), **85 Mo « ménage automatique »** (sauvegardes réduites, journaux et
  cache vidés). **Aucun envoi n'est jamais refusé faute de place.**
- **Sauvegarde** : nom du fichier, poids, âge ; route de téléchargement.

## Comportements

- **Résumé en tête** (carte avec halo de la couleur d'état, icône ronde) : « Tout va bien · 10 contrôles au vert ·
  vérifié aujourd'hui à 18:42 », sinon « 1 point à vérifier » / « 1 problème à corriger » + une phrase qui dit quoi faire,
  en mots simples (jamais de jargon sans explication). Bouton « Vérifier à nouveau » (recharge les contrôles).
  `aria-live="polite"` sur le résumé.
- **Groupes repliables** (`<details>` / `<summary>`), avec le compte (« 4 sur 4 au vert », « 1 à vérifier »). Un groupe
  qui contient un `warn` ou un `error` est **ouvert d'office** ; les autres sont repliés.
- Contrôle : pastille ronde (coche verte, point d'exclamation orange, croix rouge) + un mot pour les lecteurs d'écran,
  libellé, valeur en police à chasse fixe à droite, explication dessous (orange ou rouge si le contrôle n'est pas bon).
- **Jauge** : barre segmentée aux couleurs de rubrique (code gris, photos terracotta, PDF encre, sauvegardes sauge,
  journaux ambre), repères 75 (orange) et 85 (noir) ; légende avec les tailles ; `role="img"` + `aria-label`
  (« 62,5 Mo utilisés sur 100 Mo ; presque plein à 75 Mo, ménage automatique à 85 Mo »). Au-delà de 75 Mo : alerte
  « Place presque pleine. Rien à faire : à 85 Mo, le site fait le ménage tout seul… ».
- **« Télécharger la dernière sauvegarde »** : lien GET vers le fichier, `Content-Disposition: attachment`.

## États (planche)

A tout va bien · B sauvegarde trop ancienne · C base mal configurée · D place presque pleine.
Mobile 390px (A, D) et ordinateur 1280px.

## Checklist d'acceptation (recette visuelle)

Captures à **375px** et **1280px** comparées à la planche (`tools/recette/SYS-01.json`), écarts classés bloquant ou mineur.

- [ ] États A à D conformes ; seuils 36 h, 75 Mo, 85 Mo respectés.
- [ ] Entrée « Santé du site » dans Réglages sur tous les écrans ; pastille seulement s'il y a un point à voir.
- [ ] Groupes ouverts d'office quand ils contiennent un point à voir ; repliables au clavier.
- [ ] Statuts annoncés par un mot, pas seulement une couleur ; résumé en `aria-live`.
- [ ] Jamais de message de refus lié à la place ; téléchargement de la sauvegarde fonctionnel.
- [ ] Couleur neutre de la rubrique, aucune couleur hors `tokens.css`, focus visible.
