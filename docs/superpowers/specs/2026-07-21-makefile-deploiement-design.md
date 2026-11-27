# Design — Makefile de déploiement (Giulia)

Date : 2026-07-21

## Objectif

Fournir une commande unique, exécutée **sur le serveur**, pour préparer le site
vitrine Symfony à la production : installation des dépendances, régénération du
cache et compilation des assets.

## Contexte

- Application Symfony 8.1, servie par Apache depuis `/srv/http/`.
- **Pas de base de données** au final → pas de migrations Doctrine.
- **Pas de worker Messenger** : les emails (formulaire de contact) partent en
  synchrone pendant la requête HTTP. Aucune cible ni service systemd Messenger.
- Assets gérés par `symfony/asset-mapper` (importmap + compilation).

## Décisions

- **Exécution sur place** : `make deploy` tourne sur le serveur cible. Le code y
  arrive par ailleurs (git pull / rsync manuel). Pas d'orchestration SSH/rsync
  dans le Makefile.
- **`APP_ENV ?= prod`** exporté en tête, de sorte que toutes les commandes
  console s'exécutent en environnement de production (paramétrable en ligne de
  commande).
- Découpage en sous-cibles idempotentes pour pouvoir les relancer isolément.

## Cibles

| Cible    | Rôle |
|----------|------|
| `help`   | Liste les cibles (cible par défaut). |
| `deploy` | Enchaîne `vendor` → `cache` → `assets`. Cible principale. |
| `vendor` | `composer install --no-dev --optimize-autoloader --no-interaction`. |
| `cache`  | `cache:clear` puis `cache:warmup`. |
| `assets` | `importmap:install` puis `asset-map:compile`. |

## Notes

- Toutes les cibles sont `.PHONY` (pas de fichiers cibles réels).
- Recouvrement assumé : les auto-scripts de composer relancent déjà
  `cache:clear` / `assets:install` / `importmap:install` en post-install ; ces
  commandes sont idempotentes, donc sans effet de bord.

## Mise à jour — base de données SQLite (2026-09-09, revue le 2026-11-18)

La décision « pas de base de données » ci-dessus est **caduque** : le dashboard
d'administration persiste les contenus du site et les accès. La base est un
fichier **SQLite** par environnement sous `var/` (`var/data_prod.db` en
production) ; il n'y a ni serveur ni rôle à créer, seulement l'extension PHP
`pdo_sqlite` à activer.

- cible `db` — migrations Doctrine, puis reprise des contenus si la base est
  vide — insérée dans `deploy` entre `cache` et `assets` ;
- l'envoi **synchrone** des e-mails reste la règle : aucun worker, aucun
  service systemd à ajouter.

## Mise à jour — 2026-11-28 : Makefile remis à plat

Voir `make help` et le README : `install`, `env`, `verifier`, `deploy`,
`acces`, `sauvegarde`, `entretien`. La sauvegarde de la base et le ménage
quotidien (cache expiré, fermetures passées, journal WAL) passent par une seule
commande planifiée, `app:entretien`, aux fichiers bornés en nombre.
