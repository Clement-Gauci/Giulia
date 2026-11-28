# Makefile — Giulia (site de la pizzeria et son dashboard)
#
# Tout se lance depuis le poste de développement : l'hébergement (OVH Start
# 100M) n'offre ni console ni tâche planifiée. On y envoie un build par SFTP ;
# la base se met à niveau et l'entretien se fait tout seuls (voir README).
#
# Base SQLite (un fichier sous var/) ; e-mails envoyés en synchrone.

APP_ENV     ?= dev
export APP_ENV

PHP         ?= php
COMPOSER    ?= composer
CONSOLE      = $(PHP) bin/console
DEPLOY_HOST ?= ovh-giulia

.DEFAULT_GOAL := help

.PHONY: help install env verifier db design tests build deploy simulation nettoyer-deploiements acces sauvegarde entretien diagnostic

help: ## Affiche cette aide
	@echo "Commandes disponibles (make <commande>) :"
	@grep -E '^[a-z_-]+:.*?## .*$$' $(MAKEFILE_LIST) \
		| awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-11s\033[0m %s\n", $$1, $$2}'

# --- Poste de développement ----------------------------------------------------

install: ## Installe le poste : dépendances, .env.local, base et contenus, assets
	$(COMPOSER) install --no-interaction
	@# Un cache construit avec les anciennes dépendances fausserait la suite.
	$(CONSOLE) cache:clear --env=dev --quiet
	$(CONSOLE) cache:clear --env=test --quiet
	$(PHP) bin/env-sync.php
	$(MAKE) --no-print-directory db
	$(CONSOLE) importmap:install

env: ## Crée ou complète .env.local depuis .env.local.dist (NETTOYER=1 : commente les clés obsolètes)
	@$(PHP) bin/env-sync.php $(if $(NETTOYER),--nettoyer)

verifier: ## Vérifie la configuration, PHP, les fichiers et la base de ce poste
	@$(CONSOLE) app:verifier

db: ## Applique les migrations, puis reprend les contenus si la base est vide
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration
	$(CONSOLE) app:contenus:importer --si-vide

design: ## Recopie le CSS du design system du dashboard dans assets/styles/admin
	@$(PHP) tools/design-sync.php

# --- Mise en production ----------------------------------------------------------

build: ## Construit le site prêt à envoyer (var/build/<commit>, depuis le dernier commit)
	@$(PHP) -d phar.readonly=0 tools/build.php

tests: ## Suite complète (golden master compris) sur un cache de test neuf
	@test -z "$$(git status --porcelain --untracked-files=no)" || { echo "✖ Modifications non commitées : les tests doivent porter sur le commit à déployer."; exit 1; }
	$(CONSOLE) cache:clear --env=test --quiet
	$(PHP) bin/phpunit

deploy: tests build ## Met en ligne le dernier commit de main, seulement si la suite est verte
	@$(PHP) tools/deploy.php --hote=$(DEPLOY_HOST)

simulation: build ## Simule make deploy : rien n'est écrit sur le serveur, liste des changements
	@$(PHP) tools/deploy.php --simulation --hote=$(DEPLOY_HOST)

nettoyer-deploiements: ## Ne garde que le dernier build et la dernière copie (fait tout seul après chaque make deploy réussi)
	@$(PHP) tools/nettoyer-deploiements.php

nettoyer-deploiements: ## Ne garde que le dernier build et la dernière copie (fait tout seul après chaque make deploy réussi)
	@$(PHP) tools/nettoyer-deploiements.php

diagnostic: ## Prépare tools/diagnostic.php sous un nom aléatoire dans var/, à envoyer par SFTP
	@$(PHP) -r '$$f = "var/diagnostic-" . bin2hex(random_bytes(6)) . ".php"; @mkdir("var"); copy("tools/diagnostic.php", $$f); echo "✔ $$f : à envoyer, ouvrir, puis supprimer.\n";'

# --- Exploitation (base locale ; en production, tout passe par le dashboard) -----

acces: ## Autorise une adresse au dashboard local : make acces EMAIL=prenom@exemple.fr
	@test -n "$(EMAIL)" || { echo "Indiquez l'adresse : make acces EMAIL=prenom@exemple.fr"; exit 1; }
	$(CONSOLE) app:acces:ajouter "$(EMAIL)"

sauvegarde: ## Sauvegarde la base locale maintenant (7 copies au plus, var/sauvegardes)
	$(CONSOLE) app:entretien --sauvegarde

entretien: ## Lance l'entretien sur la base locale (automatique en production)
	$(CONSOLE) app:entretien
