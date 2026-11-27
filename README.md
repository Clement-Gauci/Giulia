# Giulia — site de la pizzeria

Site vitrine de Giulia, pizzeria napolitaine à Gorges, et son dashboard
d'administration (`/admin`). Symfony, base SQLite (un fichier sous `var/`),
e-mails envoyés en synchrone.

## Mise en production (serveur)

Prérequis : PHP 8.4 ou plus récent avec `pdo_sqlite`, `gd` (WebP) et `exif`,
Composer, et le dossier `var/` inscriptible par PHP.

```sh
make env                                        # 1. crée .env.local, à renseigner ensuite
make verifier                                   # 2. contrôle la configuration et le serveur
make deploy                                     # 3. dépendances, cache, base, contenus, assets
make acces EMAIL=hello@giulia-pizza-gorges.fr   # 4. première adresse autorisée au dashboard
crontab -e                                      # 5. planifier l'entretien quotidien (ligne ci-dessous)
```

Ligne de crontab (adapter le chemin) :

```
30 4 * * * cd /chemin/du/site && php bin/console app:entretien --env=prod --quiet
```

Ensuite, chaque mise à jour se résume à `make deploy`. Après une mise à jour
du code, `make env` ajoute à `.env.local` les nouvelles clés éventuelles sans
toucher aux valeurs existantes, et signale celles qui ne servent plus
(`make env NETTOYER=1` les commente, après une copie `.env.local.bak`).
`make help` liste toutes les commandes.

`make verifier` affiche une ligne par contrôle : ✔ bon, ⚠ à surveiller, ✖ à
corriger (le déploiement s'arrête sur un ✖). Les réglages de PHP qu'il lit
sont ceux de la ligne de commande : ceux du serveur web (PHP-FPM) peuvent
différer, notamment le nettoyage des sessions (`session.gc_probability`), à
vérifier dans sa configuration.

### Données, sauvegardes et place disque

- Les contenus du site (carte, suppléments, pizza du moment, horaires,
  fermetures, annonce, coordonnées et liens) sont dans la base
  `var/data_prod.db`. Le premier `make deploy` les reprend depuis
  `migrations/reprise/` ; ensuite, ils se modifient depuis le dashboard.
- L'identité fixe de l'établissement (nom, adresse, position sur la carte) et
  les mentions légales restent dans `config/giulia/` : un développeur les
  modifie.
- `app:entretien`, chaque nuit : copie datée de la base dans
  `var/sauvegardes/` (les 7 dernières sont gardées), purge des fermetures
  terminées depuis plus de 30 jours, nettoyage du cache expiré. `make
  sauvegarde` fait une copie à la demande. Pour restaurer : arrêter le site,
  copier la sauvegarde choisie sur `var/data_prod.db`.
- Rien ne s'accumule : journaux en rotation (14 jours pour l'anti-spam), et
  `make deploy` supprime les anciennes versions des assets compilés.

## Accès au dashboard

Le dashboard est sur `/admin`. Il n'y a ni mot de passe ni inscription : on
saisit son adresse e-mail, on reçoit un code à 6 chiffres valable 10 minutes,
et on le saisit pour entrer. La case « Rester connecté 90 jours » évite de le
refaire sur un appareil personnel.

Seules les adresses autorisées reçoivent un code. Elles se gèrent en ligne de
commande, sur le serveur, depuis le dossier du site :

| Pour…                       | Commande                                                     |
|-----------------------------|--------------------------------------------------------------|
| autoriser une adresse       | `php bin/console app:acces:ajouter prenom@exemple.fr`        |
| … ou, plus court            | `make acces EMAIL=prenom@exemple.fr`                         |
| retirer une adresse         | `php bin/console app:acces:retirer prenom@exemple.fr`        |
| voir les adresses autorisées | `php bin/console app:acces:lister`                          |

(En production, ajouter `--env=prod` si `APP_ENV` n'est pas déjà réglé dans
`.env.local`.)

Retirer une adresse coupe immédiatement son accès, y compris sur les appareils
où elle avait coché « Rester connecté ».

Pour la sécurité :

- une adresse non autorisée reçoit exactement la même réponse qu'une adresse
  autorisée, mais aucun mail ;
- 5 demandes de code au plus par quart d'heure depuis un même appareil, et
  3 mails au plus par quart d'heure vers une même adresse ;
- 5 codes erronés pour une adresse depuis un même appareil bloquent la
  connexion pendant 15 minutes ;
- un nouveau code annule le précédent.

Codes en cours et compteurs vivent dans le cache applicatif (`var/share/`),
qui survit aux déploiements ; les entrées expirées sont supprimées chaque nuit
par `app:entretien`.

## Développement

```sh
make install        # dépendances, .env.local, base et contenus, assets
php bin/phpunit
```

La base de test est un fichier SQLite (`var/data_test.db`), recréée et remplie
par les tests eux-mêmes. Le golden master (`tests/Functional/GoldenMaster`)
compare chaque page publique à un instantané : un changement de rendu voulu
se régénère avec `GOLDEN_MASTER_UPDATE=1 php bin/phpunit tests/Functional/GoldenMaster`.
