# Reprise du site Giulia

Pour le développeur qui reprend le site, peut-être des années plus tard, sans
autre contexte. Le [README](../README.md) détaille l'usage courant (mise en
production, budget disque, accès au dashboard) : ce document dit comment le
système tient, où il peut casser, et quoi faire. Écrit le 28 novembre 2026
(commit `0f08d84`).

> ⚠ **Avant toute autre chose** : Symfony 8.1 n'a plus de correctifs de
> sécurité depuis janvier 2027. Première action : montée en 8.4 LTS
> (section 8).

## 1. Vue d'ensemble

Site vitrine de **Giulia, pizzeria napolitaine à Gorges** (accueil, carte, une
fiche par pizza, contact, mentions légales) et son **dashboard** (`/admin`)
pour modifier les contenus sans développeur.

- **Symfony 8.1, PHP ≥ 8.4** (8.5 en production), architecture DDD légère :
  un dossier par contexte dans `src/`, chacun en `Domain/`, `Application/`,
  `Infrastructure/`, `UI/` :
  `Menu` (carte, pizza du moment, suppléments, `/commander`), `Opening`
  (horaires, fermetures, statut ouvert/fermé), `Contact` (formulaire et
  anti-spam), `Legal`, `Seo` (sitemap, JSON-LD), `Shared` (établissement,
  liens), `Tracking` (QR code WhatsApp), `Content` (reprise des contenus),
  `Access` (connexion au dashboard), `Maintenance` (entretien, santé, mise à
  niveau de la base).
- **SQLite** : un fichier, `var/data_prod.db`. Pas de serveur de base.
- **AssetMapper** : CSS et JS servis tels quels, sans Node ni étape de build
  front. Turbo et Stimulus sont vendus dans `assets/vendor/` (hors git,
  installés par `importmap:install`).
- **E-mails synchrones** (contact, codes de connexion) : pas de file d'attente.

**Choix assumés : zéro maintenance.** L'hébergement n'a ni SSH ni tâche
planifiée, et personne n'est censé surveiller le serveur. Donc :

- **pseudo-cron** (`src/Maintenance/UI/MaintenanceTrigger.php`) : après
  l'envoi d'une réponse GET, au plus une fois par heure le ménage du cache, au
  plus une fois par jour l'entretien complet (sauvegarde, purges). Le visiteur
  n'attend rien ;
- **migrations automatiques** (`SchemaUpgrader`) : à la première visite après
  un déploiement, sauvegarde, migrations (toujours additives), reprise des
  contenus si la base est vide. En cas d'échec, la sauvegarde est restaurée ;
- **plafonds partout** pour tenir dans 100 Mo (tableau dans le README) ;
- **aucune dépendance externe chargée par les pages** tant que le visiteur n'a
  pas accepté les cookies : polices, images et carte (image statique
  OpenStreetMap, `tools/carte-statique/`) sont servies par le site.

## 2. Hébergement

- **OVH, offre mutualisée Start 100M** : 100 Mo de disque, PHP, pas de base
  MySQL utilisée, pas de SSH ni de cron. Accès aux fichiers par **SFTP avec
  mot de passe** : identifiant et mot de passe dans l'espace client OVH
  (Hébergements → FTP-SSH). Ils ne figurent dans aucun fichier du dépôt.
- **Arborescence en ligne** : la racine `www/` contient `.htaccess` et
  `.ovhconfig` (copiés depuis `deploy/www/`), le code, et `public/`, vers
  lequel Apache réécrit toutes les requêtes. Le `.env.local` du serveur
  contient les secrets (`APP_SECRET`, `MAILER_DSN`, `ADMIN_BOOTSTRAP_EMAIL`…) :
  il n'existe que sur le serveur.
- **`deploy/www/.htaccess`** : `www.` renvoie vers le domaine nu, puis HTTP
  vers HTTPS (une seule redirection 301 au total) ; page de maintenance
  pendant un déploiement ; `X-Powered-By` masqué ; `.env*` et `.ovhconfig`
  interdits.
- **`deploy/www/.ovhconfig`** fixe **PHP 8.5**. OVH retire les anciennes
  versions au fil des ans : changer `app.engine.version` ici, tester, déployer.
- **Quota** : le pire cas mesuré est d'environ 58 Mo (README, « Budget
  disque »). La page **Système** du dashboard (`/admin/systeme`) affiche la
  place utilisée ; au-delà de 85 Mo, le ménage se fait tout seul.
- **Journaux** : en production, les erreurs PHP et applicatives vont sur
  stderr, donc dans le journal d'erreurs de l'hébergement (espace client OVH,
  « Statistiques et logs »). Seul le journal anti-spam est dans le site
  (`var/log/contact_spam*.log`, rotation sur 14 jours).
- **Vérifier l'hébergement lui-même** : `make diagnostic` produit
  `var/diagnostic-<aléatoire>.php`, à envoyer par SFTP, ouvrir, puis
  **supprimer**.

## 3. Déploiement

Détail et garanties : README, « Mise en production ». En bref :

```sh
git switch main && git pull --ff-only
php bin/phpunit          # doit être vert : on ne déploie jamais un main rouge
make simulation          # facultatif : liste ce qui changerait, n'écrit rien
make deploy              # build, sauvegarde de www/, envoi SFTP (lftp), contrôle
```

- `make build` seul construit `var/build/<commit>` à partir du **dernier
  commit** (pas des fichiers modifiés), avec `vendor.phar` (environ 23 Mo).
- `make deploy` et `make simulation` utilisent `lftp` et l'hôte SFTP
  `ovh-giulia` du `~/.ssh/config` du poste. `make simulation` télécharge
  aussi tout le site en ligne, `.env.local` du serveur compris : ne la lancer
  que sur un poste de confiance.
- **Retour arrière** : chaque `make deploy` garde une copie complète du site
  en ligne d'avant l'envoi dans `var/deploiements/<date>/www`. Pour revenir en
  arrière, renvoyer cette copie telle quelle par SFTP (les migrations étant
  additives, l'ancien code fonctionne avec la base mise à niveau). Ces copies
  contiennent des secrets : `make nettoyer-deploiements` ne garde que la
  dernière (à faire une semaine après un déploiement réussi).
- **Règle** : on ne fusionne et on ne déploie que si `php bin/phpunit` est
  vert sur `main`.

## 4. Données

Tables (`var/data_prod.db`) :

| Table | Contenu |
|---|---|
| `pizza`, `category` | la carte |
| `monthly_special` | la pizza du moment |
| `supplement` | les suppléments |
| `opening_slot`, `closure` | horaires et fermetures (congés) |
| `announcement` | le bandeau d'annonce de l'accueil |
| `site_settings` | une seule ligne : téléphone, e-mail, liens (commande, itinéraire, avis, WhatsApp) et leurs interrupteurs, phrase sous les horaires, directeur de la publication |
| `social_link` | réseaux sociaux |
| `allowed_email` | adresses autorisées sur le dashboard |
| `doctrine_migration_versions` | migrations appliquées |

Restent en fichiers, modifiés par un développeur : l'identité fixe
(`config/giulia/establishment.yaml` : nom, adresse, coordonnées GPS, chemin du
PDF) et les mentions légales (`config/giulia/legal.yaml`, sauf le directeur de
la publication). Les contenus de départ sont dans `migrations/reprise/` : ils
ne sont lus que si la base est vide.

**Sauvegardes** : une par jour (entretien automatique), copie cohérente et
gzippée dans `var/sauvegardes/giulia-AAAA-MM-JJ-HHMMSS.db.gz`. Les **7**
dernières sont gardées (3, puis 1 si la place manque). La plus récente se
télécharge depuis le dashboard : page **Système**, section « Sauvegarde de
la base », bouton **Télécharger** (`/admin/systeme/sauvegarde`). Les autres se récupèrent par SFTP. En local :
`make sauvegarde`.

**Restaurer** :

1. Récupérer la sauvegarde voulue (`.db.gz`), puis
   `gunzip -c giulia-….db.gz > data_prod.db`.
2. Contrôler : `sqlite3 data_prod.db "PRAGMA integrity_check"` doit répondre
   `ok`.
3. Par SFTP : envoyer `data_prod.db` à la place de `www/var/data_prod.db`,
   puis supprimer `www/var/data_prod.db-wal` et `www/var/data_prod.db-shm`
   s'ils existent (journal de l'ancienne base).
4. Ouvrir le site, puis la page Système du dashboard.

Une migration livrée après la date de la sauvegarde sera réappliquée toute
seule à la visite suivante.

**Colonne en sursis** : `supplement.detail` (ancien texte libre des
suppléments, remplacé par la liste `supplement.items` le 29/11/2026) est gardée
et tenue à jour par le code (éléments joints par « · »), pour qu'un retour à
la version précédente du code ne casse rien sur OVH (les `down` n'y sont
jamais rejoués). **À supprimer par une migration ultérieure, après
stabilisation**, en même temps que son écriture dans
`DoctrineSupplementRepository` et `YamlContentImporter`.

## 5. Accès au dashboard

Connexion sans mot de passe, par code à 6 chiffres envoyé par e-mail (détail
et limites : README, « Accès au dashboard »).

- **Ajouter une adresse** : écran **Accès** du dashboard (`/admin/acces`,
  20 adresses au plus ; on ne peut retirer ni la sienne ni la dernière). En local :
  `make acces EMAIL=prenom@exemple.fr`, `php bin/console app:acces:lister`,
  `php bin/console app:acces:retirer prenom@exemple.fr`.
- **Première adresse** : `ADMIN_BOOTSTRAP_EMAIL` dans le `.env.local` du
  serveur. Elle n'est inscrite que si la liste est **vide**.
- **Plus personne n'a accès** (boîtes perdues, liste non vide) :
  1. Par SFTP, télécharger `www/var/data_prod.db`, et `data_prod.db-wal`
     s'il existe, dans un même dossier local.
  2. Depuis un poste où le projet est installé :
     `DATABASE_URL="sqlite:///chemin/absolu/data_prod.db" php bin/console app:acces:ajouter nouvelle@adresse.fr`
  3. Renvoyer `data_prod.db` à sa place, supprimer `data_prod.db-wal` et
     `data_prod.db-shm` sur le serveur. Ce qui a été écrit en ligne entre-temps
     (par personne, puisque plus personne n'avait accès) serait perdu.
- **Si les codes n'arrivent pas** : c'est le SMTP (voir plus bas). La page
  Système en donne l'état une fois connecté.

> **Poste de développement** : `make install` crée un `.env.local` à partir
> de `.env.local.dist`, qui contient `APP_ENV=prod` (valeur prévue pour le
> serveur). Les commandes `make` forcent `dev`, mais un `php bin/console …`
> lancé seul visera alors la base de prod locale, vide (erreur « no such
> table »). Sur un poste de développement, mettre `APP_ENV=dev` dans
> `.env.local`, ou préfixer : `APP_ENV=dev php bin/console …`.

## 6. Écrans du dashboard

Tous en ligne depuis le 29/11/2026. Un écran = un contrôleur (`src/<Contexte>/UI/`),
un gabarit (`templates/…`), des services du métier (`src/<Contexte>/Application/`)
qui portent **toutes** les règles ; le contrôleur ne fait que lire la saisie,
afficher les refus et rediriger.

| Écran | Adresse | Contrôleur · gabarit | Règles (métier) |
|---|---|---|---|
| Connexion (ACC-01) | `/admin/connexion` | `Access/UI/LoginController` · `access/login` | `Access/Application` (codes, limiteurs) |
| Accueil (ACC-02) | `/admin` | `Access/UI/HomeController` · `access/home` (`HomeView`) | état ouvert/fermé : `Opening/Domain/OpeningStatus` |
| Accès (ACC-04) | `/admin/acces` | `Access/UI/AccessController` · `admin/access` | `AddAccess`, `RemoveAccess` (20 au plus, ni soi ni la dernière) |
| Santé du site (SYS-01) | `/admin/systeme` | `Maintenance/UI/SystemController` · `access/system` (`SiteHealthView`) | `Maintenance/Infrastructure/HealthCheck`, `DiskBudget` |
| Pizzas (CNT-01) | `/admin/pizzas` | `Menu/UI/PizzasController` · `admin/pizzas` (`PizzasView`) | `SavePizza`, `TogglePizza`, `ReorderPizzas`, `DeletePizza`, `ChangePizzaPhoto` ; `Menu/Domain/PizzaDetails` (80 pizzas, 12 ingrédients, 14 allergènes) |
| Pizza du moment (CNT-02) | `/admin/pizza-du-moment` | `Menu/UI/SpecialController` · `admin/special` | `SaveMonthlySpecial`, `ChangeSpecialPhoto` ; `SpecialSettings` (accroche 40) |
| Horaires (CNT-03) | `/admin/horaires` | `Opening/UI/HoursController` · `admin/hours` (`HoursView`) | `SaveWeeklySchedule` (`ScheduleRules` : 4 créneaux, 30 min, pas de minuit), `SaveHoursNote` (300) |
| Fermetures (CNT-04) | `/admin/fermetures` | `Opening/UI/ClosuresController` · `admin/closures` (`ClosuresView`) | `SaveClosure`, `DeleteClosure` (chevauchement, purge à 30 jours par l'entretien) |
| Annonce (CNT-05) | `/admin/annonce` | `Shared/UI/AnnouncementController` · `admin/announcement` | `SaveAnnouncement` (`AnnouncementSettings` : titre 60, texte 300) |
| Carte PDF (CNT-06) | `/admin/carte-pdf` | `Menu/UI/MenuPdfController` · `admin/menu_pdf` | `ReplaceMenuPdf` (%PDF-, 10 Mo, même adresse) |
| Suppléments (CNT-07) | `/admin/supplements` | `Menu/UI/SupplementsController` · `admin/supplements` | `SaveSupplements` (30 au plus, sans doublon) |
| Liens et coordonnées (CNT-08) | `/admin/liens` | `Shared/UI/LinksController` · `admin/links` | `SaveSiteSettings` (`SiteSettings`, `LinkRules` : https, domaine attendu ; téléphone, e-mail, directeur jamais vides) |

Commun à tous : la coquille `templates/admin/_app.html.twig` (menu, icônes,
routes des rubriques), `templates/admin/ui/` (icônes, liste éditable,
recadrage), `assets/admin.js` (comportements, tous facultatifs : chaque écran
marche sans JavaScript), `assets/styles/admin/` (design system recopié par
`make design`, **jamais modifié à la main** ; `base.css` pour la mise en page
propre à l'application). Côté site public, une pizza masquée ou supprimée
répond 301 vers `/nos-pizzas` (`MenuController`, table `retired_pizza_slug`).

**Recette** (en dev seulement) : chaque écran dans chacun de ses états, avec
des données figées ou la base de dev, sur `/admin/_recette/<écran>/<état>`
(`src/Recette/RecetteController.php`, liste des états en tête de chaque
méthode). En prod, ces adresses répondent 404.

### Ajouter un écran

1. **Contrôleur** dans `src/<Contexte>/UI/`, `#[Route('/admin/<adresse>')]`,
   routes `admin_<chose>` (`_new`, `_edit`, `_save` en POST `/enregistrer`,
   `_delete_confirm` en GET puis `_delete` en POST `/{id}/supprimer`). Tout
   marche sans JavaScript : chaque fenêtre a sa propre adresse. Jeton CSRF
   `csrf_token('submit')` lu dans `_token`. Refus du métier : même page en 422,
   saisie conservée.
2. **Gabarit** : `{% extends 'admin/_app.html.twig' %}`,
   `{% set current = '<clé du menu>' %}` ; dans `_app.html.twig`, renseigner
   `route:` de l'entrée. En-tête `.ui-page-head` + `data-hue` + `.ui-page-icon`.
3. **Erreurs** : alerte `.ui-alert--destructive` `role="alert"`
   `data-error="<écran>"`, puis `.ui-error id="<champ>-err"` sous le champ, relié
   par `aria-invalid` et `aria-describedby` (le focus y va tout seul).
4. **Toast** : `addFlash('toast', '…')` puis redirection.
5. **Enregistrement** : formulaire `data-savebar` + `.ui-savebar
   data-savebar-bar` (visible sans JavaScript, sinon caché jusqu'au premier
   changement, avec confirmation avant de quitter). Interrupteur :
   `<input class="ui-switch" type="checkbox" role="switch">`. Compteur :
   `data-counter-for`. Liste triable : `data-sortable`.
6. **Fenêtre** : voile `.ui-overlay--dialog` (lien vers la liste) +
   `.ui-dialog role="(alert)dialog" data-dialog` avec un lien `data-dialog-close`.
7. **Fichier** : `enctype="multipart/form-data"` ; un envoi plus lourd que
   `post_max_size` arrive vide (voir `SpecialController::save`).
8. **Recette** : une méthode dans `RecetteController`, une entrée dans son
   `match`.
9. **Tests** : `tests/Functional/Admin/<Ecran>PageTest.php` (`AdminTestCase`,
   `$this->loggedIn()`) : accès réservé, lien du menu en `aria-current`,
   enregistrement + toast, refus en 422, requête sans jeton.

## 7. Dépendances externes et points de casse

Aucune page ne charge de ressource externe sans consentement aux cookies.
Avec consentement, seul Google Analytics est chargé.

| Dépendance | Si elle casse | Ce qui est prévu |
|---|---|---|
| **Commande en ligne** (foxorders) | boutons « Commander » vers une page morte | tous passent par **`/commander`** (302) : changer l'URL ou désactiver la commande dans le dashboard ; désactivée, `/commander` mène à `/contact` et le site propose le téléphone |
| **Google : avis** | lien mort | lien officiel `search.google.com/local/writereview?placeid=…` (Place ID `ChIJd-roO5LfBUgRoVIyD1nEFPQ`), modifiable et désactivable |
| **Google Maps : itinéraire** | lien mort | format documenté `maps/dir/?api=1&destination=…` ; désactivé, il retombe sur les coordonnées GPS |
| **Google Analytics** | plus de statistiques, site intact | chargé seulement après consentement, appels protégés |
| **WhatsApp** (groupe anti-gaspi) | invitation réinitialisée | le QR imprimé pointe vers **`/join-whatsapp-group`** (URL à ne jamais changer) : changer le lien dans le dashboard ; désactivé, 302 vers l'accueil |
| **Instagram, Facebook** | liens morts | modifiables et désactivables |
| **SMTP OVH** (contact, codes) | le formulaire affiche « l'envoi a échoué… appelez-nous » (rien n'est enregistré) ; plus de codes de connexion | vérifier `MAILER_DSN` du `.env.local` serveur (mot de passe de la boîte changé ?) |
| **Certificat HTTPS** | site inaccessible en HTTPS | Let's Encrypt renouvelé par OVH (SSL gratuit de l'hébergement), apex et `www` |
| **Nom de domaine** | site et e-mails coupés | à garder en **renouvellement automatique** chez OVH, avec un moyen de paiement valide |
| **DNS / e-mail** | e-mails en spam | NS, MX, SPF chez OVH ; DMARC et DKIM à ajouter (non faits au 28/11/2026) |
| **Carte du contact** | rien | image statique (`assets/images/carte/`), régénérable par `php tools/carte-statique/generer.php` ; mention « © les contributeurs d'OpenStreetMap » obligatoire |
| **`public/menu.pdf`** | n'expire pas, mais son contenu vieillit (prix, adresse) | URL stable à vie (fiche Google) ; à remplacer dans l'écran **Carte PDF** du dashboard (10 Mo au plus), ou à désactiver dans **Liens et coordonnées** |

## 8. Ce qui vieillira

- **Symfony 8.1 : FIN DE VIE EN JANVIER 2027** (`php bin/console about`).
  Après cette date, plus aucun correctif de sécurité. Maintenir la 8.1 est un
  choix assumé à la cession : dans un projet sans maintenance, personne
  n'appliquerait les correctifs d'une version intermédiaire (la 8.2 n'est
  elle-même suivie que jusqu'en juillet 2027).
  **Première action de quiconque reprend le site : monter en Symfony 8.4 LTS**
  (sortie prévue en novembre 2027, correctifs de sécurité jusqu'en novembre
  2031 selon le calendrier Symfony). Remplacer `8.1.*` par `8.4.*` dans
  `composer.json` (dépendances et `extra.symfony.require`), puis
  `composer update`, corriger les dépréciations, et laisser la suite de tests
  et le golden master (section 9) dire si le rendu a bougé.
- **PHP 8.5** : support actif jusqu'à fin 2027, sécurité jusqu'à fin 2029
  (php.net/supported-versions). OVH finira par imposer une version plus
  récente : changer `deploy/www/.ovhconfig`, lancer les tests avec cette
  version, déployer.
- **Mentions légales** (`/mentions-legales`) : le **directeur de la
  publication** (représentant légal) se change dans le dashboard ; la société
  (raison sociale, capital, SIRET, TVA…) dans `config/giulia/legal.yaml`. À
  revoir à toute cession ou modification de la société. Au 28/11/2026, le
  **médiateur de la consommation** n'est pas nommé (obligatoire) et le lien
  vers la plateforme européenne de règlement des litiges est obsolète : à
  corriger avec le médiateur choisi par la pizzeria.
- **Cookies** : consentement conservé 6 mois (`assets/consent/consent.js`) ;
  incrémenter `VERSION` si les finalités changent, pour reposer la question.
- Le copyright du pied de page est calculé : rien à faire.

## 9. Tests

```sh
php bin/phpunit                                  # toute la suite (~440 tests)
php bin/phpunit tests/Functional/GoldenMaster    # le golden master seul
```

La base de test (`var/data_test.db`) est recréée par les tests eux-mêmes.

**Golden master** (`tests/Functional/GoldenMaster/`) : 131 instantanés du
site public, comparés **au caractère près** à chaque lancement :

- chaque page (accueil, carte, chaque fiche, contact, mentions, sitemap,
  `/api/status`, fiche inconnue) pour plusieurs scénarios de contenus et une
  horloge figée (`scenarios/` : données réelles, congés, fermé, liens
  désactivés, un seul lien, annonce, ouvre plus tard, sans supplément, note
  désactivée) ;
- les pages d'erreur, l'envoi du formulaire de contact (succès et refus), les
  en-têtes HTTP des pages principales.

Il garantit qu'un changement de code (montée de version, refonte) ne change
pas le rendu sans qu'on le voie. `Snapshot::normalize()` neutralise ce qui
varie sans que le contenu change (empreintes des assets, jeton et champ leurre
anti-spam, année).

**Régénérer proprement**, seulement pour un changement de rendu voulu :

```sh
GOLDEN_MASTER_UPDATE=1 php bin/phpunit tests/Functional/GoldenMaster
git diff --stat tests/Functional/GoldenMaster/snapshots   # combien de pages ?
git diff tests/Functional/GoldenMaster/snapshots          # relire CHAQUE ligne
php bin/phpunit tests/Functional/GoldenMaster             # de nouveau vert
```

Le diff doit contenir exactement ce qu'on a voulu changer, et rien d'autre.

**Piège** : un noyau de test démarré avec `debug=false` ne recompile jamais
ses gabarits Twig ni son conteneur. Il produit alors un rendu issu d'un cache
périmé, sans le signaler. C'est pourquoi les pages d'erreur sont rendues par
`TwigErrorRenderer` sans débogage, dans un noyau normal (voir
`PublicSiteExtrasGoldenMasterTest`). Ne pas réintroduire `debug => false`
dans un test.
