# Giulia — site de la pizzeria

Site vitrine de Giulia, pizzeria napolitaine à Gorges, et son dashboard
d'administration (`/admin`). Symfony, base SQLite (un fichier sous `var/`),
e-mails envoyés en synchrone.

## Mise en production

L'hébergement (OVH Start 100M, PHP 8.5 réglé par `.ovhconfig`) n'offre ni
console ni tâche planifiée : tout part du poste de développement, par SFTP,
avec `lftp` et l'alias `ovh-giulia` de `~/.ssh/config`. Sur le serveur, la
base se met à niveau toute seule à la première visite, et l'entretien
(sauvegarde, ménage) passe tout seul une fois par jour.

```sh
git worktree add --detach ../verif main # 1. un arbre à part sur le commit de main (jamais les tests dans main)
make simulation                         # 2. facultatif : liste des changements, rien n'est écrit
make deploy                             # 3. suite complète (refus si rouge), sauvegarde de www/, envoi, contrôle
```

Puis, sur le site : 4. se connecter au dashboard (`/admin`) avec l'adresse
`ADMIN_BOOTSTRAP_EMAIL` du `.env.local` du serveur la toute première fois ;
5. ouvrir « Système » pour vérifier la version de PHP et l'état du site.

`make deploy` garde dans `var/deploiements/<date>/www` une copie
complète du site en ligne avant l'envoi : c'est le retour arrière (la renvoyer
telle quelle). Il ne touche jamais à `var/` (base, sauvegardes), à
`public/menu.pdf`, à `public/media/` ; le `.env.local` du serveur n'est
modifié que pour passer `DATABASE_URL` en SQLite et y ajouter les clés
nouvelles, sans afficher aucune valeur. Builds et copies s'accumulent dans
`var/build/` et `var/deploiements/` (ces copies contiennent le `.env.local` du
serveur) : après chaque déploiement réussi, seuls restent la copie de ce
déploiement et le build courant (nettoyage automatique ; en cas d'échec,
rien n'est effacé).

Pour vérifier l'hébergement lui-même (version de PHP, extensions, écriture),
`make diagnostic` prépare une page autonome à envoyer, ouvrir puis supprimer.

### Données, sauvegardes et place disque

- Les contenus du site (carte, suppléments, pizza du moment, horaires,
  fermetures, annonce, coordonnées et liens) sont dans la base
  `var/data_prod.db`. La première visite après le premier déploiement les
  reprend depuis `migrations/reprise/` ; ensuite, ils se modifient depuis le
  dashboard.
- L'identité fixe de l'établissement (nom, adresse, position sur la carte) et
  les mentions légales restent dans `config/giulia/` : un développeur les
  modifie.
- Entretien automatique, une fois par jour : copie datée et compressée de la
  base dans `var/sauvegardes/` (les 7 dernières sont gardées, téléchargeables
  depuis la page Système), purge des fermetures terminées depuis plus de
  30 jours, nettoyage du cache expiré. Pour restaurer : décompresser la
  sauvegarde choisie et l'envoyer à la place de `var/data_prod.db`.
- Rien ne s'accumule : journaux en rotation (14 jours pour l'anti-spam), et
  `make deploy` supprime les anciennes versions des assets compilés.

### Budget disque : le site plein tient dans l'offre Start 100M

Rien n'est jamais refusé pour manque de place (seule limite d'envoi : une carte
PDF de plus de 10 Mo). Ce sont les plafonds qui garantissent le budget ; le
pire cas, site rempli à tous les plafonds, mesuré le 29/11/2026 sur le build
de production du dashboard complet (`make simulation`, commit 3376a51) :

| Poste | Plafond | Pire cas |
|---|---|---|
| Code et dépendances (`vendor.phar` 23,3 Mo, assets compilés 2,1 Mo, `src`, `templates`, `config`, migrations 1,7 Mo) | fixe | 27 Mo |
| Cache de l'application (`var/cache/prod`, français seul) | fixe | 3,5 Mo |
| Photos des pizzas : 80 au plus, 3 variantes réencodées (760 px ≤ 100 Ko, 380 px ≤ 32 Ko, flou ≤ 4 Ko) | 80 × 136 Ko | 10,6 Mo |
| Photo de la pizza du moment : 4:3 (1000 × 750 ≤ 140 Ko, flou ≤ 4 Ko) | 144 Ko | 0,2 Mo |
| Carte PDF : un seul fichier | 10 Mo | 10 Mo |
| Base SQLite (80 pizzas, 30 suppléments, 50 fermetures, 20 accès, adresses des pizzas supprimées) | lignes plafonnées | 1 Mo |
| Sauvegardes : 7 copies gzip de la base | 7 × 0,3 Mo | 2 Mo |
| Journaux : anti-spam plafonné en taille (2 × 512 Ko) ; erreurs dans le journal de l'hébergeur | 1 Mo | 1 Mo |
| Cache des codes de connexion et des limiteurs (plafond global de tentatives, purge horaire) | borné | < 1 Mo |
| **Total, état stable** | | **≈ 56 Mo sur 100** |

Aujourd'hui (contenus réels, une carte de 1,5 Mo, aucune photo envoyée) : 28,8 Mo.

**Pic pendant un déploiement** : l'envoi pose les nouveaux fichiers à côté des
anciens avant de les remplacer, soit l'état stable plus un build (≈ 28 Mo).
Mesuré aujourd'hui : 57 Mo ; pire cas (site plein) : ≈ 84 Mo, sous les
100 Mo. `make simulation` affiche ce pic avant tout envoi.

Les sessions sont rangées par l'hébergeur hors du site (`/tmp`), hors quota.
La page Système du dashboard affiche la place utilisée : « presque plein » à
75 Mo ; au-delà de 85 Mo, le ménage se fait tout seul, par étapes, en
s'arrêtant dès que c'est suffisant (sauvegardes réduites à 3 puis à la plus
récente, journaux vidés, cache expiré, fichiers temporaires). Le cache de
l'application n'est jamais vidé par ce ménage : le reconstruire demanderait
de la place. En dernier recours, une écriture que l'hébergeur refuse échoue
proprement (fichier écrit à part puis renommé) sans toucher au site public.

## Accès au dashboard

Le dashboard est sur `/admin`. Il n'y a ni mot de passe ni inscription : on
saisit son adresse e-mail, on reçoit un code à 6 chiffres valable 10 minutes,
et on le saisit pour entrer. La case « Rester connecté 90 jours » évite de le
refaire sur un appareil personnel.

Seules les adresses autorisées reçoivent un code. En production, la toute
première est `ADMIN_BOOTSTRAP_EMAIL` (`.env.local` du serveur), inscrite à sa
première demande de code tant que la liste est vide ; les suivantes se
gèreront depuis l'écran « Accès » du dashboard. Sur un poste de
développement, la console suffit :

| Pour…                       | Commande                                                     |
|-----------------------------|--------------------------------------------------------------|
| autoriser une adresse       | `make acces EMAIL=prenom@exemple.fr`                         |
| retirer une adresse         | `php bin/console app:acces:retirer prenom@exemple.fr`        |
| voir les adresses autorisées | `php bin/console app:acces:lister`                          |

Retirer une adresse coupe immédiatement son accès, y compris sur les appareils
où elle avait coché « Rester connecté ».

Pour la sécurité :

- une adresse non autorisée reçoit exactement la même réponse qu'une adresse
  autorisée, mais aucun mail ;
- 5 demandes de code au plus par quart d'heure depuis un même appareil, et
  3 mails au plus par quart d'heure vers une même adresse ; au-delà de
  60 tentatives par quart d'heure sur tout le site (attaque), chacun patiente
  au plus 15 minutes ;
- 5 codes erronés pour une adresse depuis un même appareil bloquent la
  connexion pendant 15 minutes ;
- un nouveau code annule le précédent.

Codes en cours et compteurs vivent dans le cache applicatif (`var/share/`),
qui survit aux déploiements ; les entrées expirées sont supprimées toutes les
heures par l'entretien automatique.

## Développement

```sh
make install        # dépendances, .env.local, base et contenus, assets
php bin/phpunit
```

La base de test est un fichier SQLite (`var/data_test.db`), recréée et remplie
par les tests eux-mêmes. Le golden master (`tests/Functional/GoldenMaster`)
compare chaque page publique à un instantané : un changement de rendu voulu
se régénère avec `GOLDEN_MASTER_UPDATE=1 php bin/phpunit tests/Functional/GoldenMaster`.
