# Giulia — site de la pizzeria

Site vitrine de Giulia, pizzeria napolitaine à Gorges, et son dashboard
d'administration (`/admin`). Symfony, base SQLite (un fichier sous `var/`),
e-mails envoyés en synchrone.

## Installation et déploiement

Sur le serveur, la première fois :

```sh
cp .env.local.dist .env.local   # puis renseigner les valeurs
make deploy                     # dépendances, cache, migrations, assets
make acces EMAIL=hello@giulia-pizza-gorges.fr
```

Ensuite, chaque mise à jour se résume à `make deploy`. `make help` liste les
cibles disponibles.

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

Codes en cours et compteurs vivent dans le cache : un `cache:clear` (donc un
`make deploy`) les efface. Il suffit alors de redemander un code.

## Tests

```sh
php bin/phpunit
```

La base de test est un fichier SQLite (`var/data_test.db`), recréé par les
tests eux-mêmes.
