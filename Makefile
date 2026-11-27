# Makefile — Giulia (site de la pizzeria et son dashboard)
#
# Sur le serveur : make env, puis make verifier, puis make deploy (voir README).
# Sur un poste de développement : make install.
#
# Base SQLite (un fichier sous var/) ; e-mails envoyés en synchrone, sans
# aucun service à faire tourner en plus de PHP.

APP_ENV  ?= prod
export APP_ENV

PHP      ?= php
COMPOSER ?= composer
CONSOLE   = $(PHP) bin/console

.DEFAULT_GOAL := help

.PHONY: help install env verifier build deploy vendor cache db assets acces sauvegarde entretien diagnostic

help: ## Affiche cette aide
	@echo "Commandes disponibles (make <commande>) :"
	@grep -E '^[a-z_-]+:.*?## .*$$' $(MAKEFILE_LIST) \
		| awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-11s\033[0m %s\n", $$1, $$2}'

# --- Installation et configuration -------------------------------------------

install: APP_ENV = dev
install: ## Poste de développement : dépendances, base, contenus, assets
	$(COMPOSER) install --no-interaction
	@# Un cache construit avec les anciennes dépendances fausserait la suite.
	$(CONSOLE) cache:clear --env=dev --quiet
	$(CONSOLE) cache:clear --env=test --quiet
	$(PHP) bin/env-sync.php
	$(MAKE) --no-print-directory db APP_ENV=dev
	$(CONSOLE) importmap:install

env: ## Crée ou complète .env.local depuis .env.local.dist (NETTOYER=1 : commente les clés obsolètes)
	@$(PHP) bin/env-sync.php $(if $(NETTOYER),--nettoyer)

verifier: ## Vérifie la configuration, PHP, les fichiers, la base et le serveur
	@$(CONSOLE) app:verifier

# --- Déploiement ---------------------------------------------------------------

build: ## Construit dans var/build/<commit> le site prêt à envoyer (dernier commit, sans outils de dev)
	@$(PHP) -d phar.readonly=0 tools/build.php

deploy: ## Mise en production : dépendances, vérifications, cache, base, assets
	@test -f .env.local || { echo "✖ .env.local absent : lancer « make env » puis le renseigner."; exit 1; }
	$(MAKE) --no-print-directory vendor
	@# Les vérifications ont besoin des dépendances ; seules les bloquantes arrêtent ici.
	@$(CONSOLE) app:verifier --avant-deploiement
	$(MAKE) --no-print-directory cache db assets
	@echo "✔ Déploiement terminé. Contrôle complet : make verifier"

vendor: ## Installe les dépendances PHP (production)
	$(COMPOSER) install --no-dev --optimize-autoloader --no-interaction

cache: ## Vide et préchauffe le cache Symfony
	$(CONSOLE) cache:clear
	$(CONSOLE) cache:warmup

db: ## Applique les migrations, puis reprend les contenus si la base est vide
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration
	$(CONSOLE) app:contenus:importer --si-vide

assets: ## Compile les assets, puis supprime leurs anciennes versions
	$(CONSOLE) importmap:install
	$(CONSOLE) asset-map:compile
	$(CONSOLE) app:assets:nettoyer

# --- Exploitation --------------------------------------------------------------

acces: ## Autorise une adresse au dashboard : make acces EMAIL=prenom@exemple.fr
	@test -n "$(EMAIL)" || { echo "Indiquez l'adresse : make acces EMAIL=prenom@exemple.fr"; exit 1; }
	$(CONSOLE) app:acces:ajouter "$(EMAIL)"

sauvegarde: ## Sauvegarde la base maintenant (7 copies au plus, dans var/sauvegardes)
	$(CONSOLE) app:entretien --sauvegarde

entretien: ## Entretien quotidien (sauvegarde, purge, cache) : à planifier, voir README
	$(CONSOLE) app:entretien

diagnostic: ## Prépare tools/diagnostic.php sous un nom aléatoire dans var/, à envoyer par FTP
	@$(PHP) -r '$$f = "var/diagnostic-" . bin2hex(random_bytes(6)) . ".php"; @mkdir("var"); copy("tools/diagnostic.php", $$f); echo "✔ $$f : à envoyer par FTP, ouvrir, puis supprimer.\n";'
