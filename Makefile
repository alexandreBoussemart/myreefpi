# Raccourcis Docker du projet MyReefPi — `make` ou `make help` pour la liste.
# Local : docker-compose.yml · Raspberry : make pi-<cible> (docker-compose.pi.yml)

DC      := docker compose
DC_PI   := docker compose -f docker-compose.pi.yml
TTY     := $(shell [ -t 0 ] && echo -t)   # -t seulement dans un terminal interactif
EXEC    := docker exec -i $(TTY) myreefpi-web
EXEC_T  := docker exec myreefpi-web
CONSOLE := $(EXEC) php bin/console
URL     ?= http://localhost:8080

.DEFAULT_GOAL := help

.PHONY: certs
.PHONY: help up start down stop restart reset build ps logs logs-web shell console migrate status-sync \
        cron crons gpio logs-gpio logs-mqtt composer cc test test-php test-python stan lint e2e e2e-ci css css-watch impression-3d notices db pma mail \
        deploy pi-deploy pi-up pi-down pi-logs pi-logs-mqtt pi-migrate pi-shell pi-gpio

help: ## Affiche cette aide
	@awk 'BEGIN {FS = ":.*## "} /^##@/ {printf "\n\033[1m%s\033[0m\n", substr($$0, 5)} /^[a-zA-Z0-9_-]+:.*## / {printf "  \033[36m%-12s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)
	@echo ""
	@echo "  App : https://myreefpi.app.local/ ou $(URL)/ (admin / admin) · phpMyAdmin : http://localhost:8081 · Mailpit : http://localhost:8025"

##@ Conteneurs
up: ## Construit et démarre tout (web, scheduler, gpio, db, phpmyadmin, mailpit)
	$(DC) up -d --build
start: up
down: ## Arrête les conteneurs
	$(DC) down
stop: down
restart: ## Redémarre web + scheduler + pont MQTT
	$(DC) restart web scheduler mqtt
reset: ## ⚠ Supprime la BDD locale et repart du dump (+ migrations)
	$(DC) down -v
	$(DC) up -d --build
	@echo "Attente de la BDD…"; until docker exec myreefpi-db healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; do sleep 2; done
	$(EXEC_T) php bin/console app:db:migrate
certs: ## Génère le certificat HTTPS local (mkcert) pour https://myreefpi.app.local
	mkcert -cert-file docker/certs/myreefpi.app.local.pem -key-file docker/certs/myreefpi.app.local-key.pem myreefpi.app.local
build: ## Reconstruit les images sans cache
	$(DC) build --no-cache
ps: ## État des conteneurs
	$(DC) ps
logs: ## Suit les logs du planificateur (crons)
	docker logs -f myreefpi-scheduler
logs-web: ## Suit les logs Apache/PHP
	docker logs -f myreefpi-web
logs-gpio: ## Suit les logs du service GPIO (relais, coupures de sécurité)
	docker logs -f myreefpi-gpio
logs-mqtt: ## Suit les logs du pont MQTT vers Home Assistant (connexion, commandes reçues)
	docker logs -f myreefpi-mqtt
shell: ## Shell dans le conteneur web
	$(EXEC) bash

##@ Symfony
console: ## Console Symfony : make console c="debug:router"
	$(CONSOLE) $(c)
migrate: ## Applique les migrations SQL (migrations/*.sql)
	$(CONSOLE) app:db:migrate
status-sync: ## Resynchronise var/status avec la BDD
	$(CONSOLE) app:status:sync
cron: ## Lance un cron à la main : make cron n=osmolateur
	$(CONSOLE) app:cron:$(n)
crons: ## Liste les crons disponibles
	$(CONSOLE) list app:cron
gpio: ## Service GPIO : état (make gpio) ou pilotage (make gpio a="on refuge_eclairage")
	$(CONSOLE) app:gpio $(a)
composer: ## Composer : make composer c="require foo/bar"
	docker exec -i $(TTY) -e COMPOSER_ALLOW_SUPERUSER=1 myreefpi-web composer $(c)
cc: ## Vide le cache Symfony
	$(CONSOLE) cache:clear

##@ Qualité
test: test-php test-python ## Tous les tests unitaires (PHP + Python)
test-php: ## Tests PHPUnit
	$(EXEC_T) php bin/phpunit
test-python: ## Tests du service GPIO (faux RPi.GPIO)
	$(EXEC_T) python3 -m unittest discover -s tests/Python
E2E_TABLES := data_parametres_eau data_changement_eau data_clean_refuge data_clean_ecumeur data_clean_pompes
stan: ## Analyse statique PHPStan (niveau 8)
	$(EXEC_T) php vendor/bin/phpstan analyse --no-progress --memory-limit=1G
lint: ## Vérifie Twig, YAML et le conteneur Symfony
	$(EXEC_T) php bin/console lint:twig templates
	$(EXEC_T) php bin/console lint:yaml config
	$(EXEC_T) php bin/console lint:container
e2e: ## Test de bout en bout (pages, formulaires, CSRF…) puis suppression des mesures qu'il a créées : make e2e [URL=…]
	@since=$$(docker exec myreefpi-db date '+%F %T'); status=0; \
	python3 tests/E2E/smoke.py $(URL) || status=$$?; \
	for t in $(E2E_TABLES); do docker exec myreefpi-db mariadb -uroot -proot myreefpi -e "DELETE FROM $$t WHERE created_at >= '$$since'" 2>/dev/null; done; \
	echo "Données de test supprimées (créées depuis $$since)."; exit $$status

CI_COMPOSE := docker compose -f docker-compose.ci.yml
e2e-ci: ## Test de bout en bout dans un environnement neuf, comme la CI GitHub (base de test, port 8090), puis suppression
	$(CI_COMPOSE) up -d --wait db
	$(CI_COMPOSE) run --rm --no-deps web composer install --no-interaction --no-progress --prefer-dist
	$(CI_COMPOSE) up -d --build
	$(CI_COMPOSE) exec -T web php bin/console app:db:migrate
	$(CI_COMPOSE) exec -T web php bin/console app:status:sync
	@for i in $$(seq 1 30); do curl -fsS -o /dev/null http://localhost:8090/myreefpi/login && break; sleep 2; done
	@status=0; python3 tests/E2E/smoke.py http://localhost:8090/myreefpi || status=$$?; $(CI_COMPOSE) down -v; exit $$status

##@ Front
css: ## Compile le SCSS (public/build/css)
	$(DC) run --rm assets
css-watch: ## Recompile le SCSS à chaque modification
	$(DC) run --rm assets --watch

##@ Impression 3D
notices: ## PDF des notices depuis le code (fiche de soudure + plan des broches, guide de perçage, notice de montage v2) : scripts/tools/pdf/build.sh (conteneur web démarré, Chrome)
	scripts/tools/pdf/build.sh

impression-3d: ## STL à imprimer, dans le sous-dossier stl/ de chaque pièce (impression-3d/boitier-myreefpi, boitier-myreefpi-v2, roller-filter-triangle, feeder, osmolateur, sondes-temperature, reserve, ecumeur, refuge) + ensemble monté (stl/assemblage.stl / .3mf)
	@mkdir -p impression-3d/boitier-myreefpi/stl
	docker run --rm -v "$(CURDIR)/impression-3d":/w -w /w/boitier-myreefpi openscad/openscad:dev sh -c '\
	  r() { openscad --backend=manifold --export-format=binstl -D "piece=\"$$2\"" -o "stl/$$3" $$1.scad || exit 1; }; \
	  r boitier-connecteurs boitier "1. Boitier connecteurs noir.stl"; r boitier-connecteurs couvercle "2. Couvercle connecteurs rouge.stl"; \
	  r boitier-connecteurs support_gpio "3. Support GPIO rouge.stl"; r boitier-connecteurs etagere_relais "4. Etagere relais et Pi rouge.stl"; r boitier-connecteurs gabarit_percage "5. Gabarit percage plaque rouge.stl"; \
	  openscad --backend=manifold --export-format=binstl -o stl/assemblage.stl ensemble.scad && \
	  openscad --backend=manifold --enable=lazy-union -o stl/assemblage.3mf ensemble.scad'
	python3 -I scripts/tools/3mf_opaque.py impression-3d/boitier-myreefpi/stl/assemblage.3mf
	@mkdir -p impression-3d/boitier-myreefpi-v2/stl
	docker run --rm -v "$(CURDIR)/impression-3d":/w -w /w/boitier-myreefpi-v2 openscad/openscad:dev sh -c '\
	  r() { openscad --backend=manifold --export-format=binstl -D "piece=\"$$1\"" -o "stl/$$2" boitier-v2.scad || exit 1; }; \
	  r boitier "1. Boitier v2 noir.stl"; r platine "2. Platine Pi rouge.stl"; r couvercle "3. Couvercle ventilateur rouge.stl"; \
	  r gabarit_percage "4. Gabarit percage demi-plaque rouge.stl"; \
	  openscad --backend=manifold --export-format=binstl -o stl/assemblage.stl ensemble.scad && \
	  openscad --backend=manifold --enable=lazy-union -o stl/assemblage.3mf ensemble.scad'
	python3 -I scripts/tools/3mf_opaque.py impression-3d/boitier-myreefpi-v2/stl/assemblage.3mf
	@mkdir -p impression-3d/roller-filter-triangle/stl
	docker run --rm -v "$(CURDIR)/impression-3d":/w -w /w/roller-filter-triangle openscad/openscad:dev sh -c '\
	  r() { openscad --backend=manifold --export-format=binstl -D "piece=\"$$1\"" $$3 -o "stl/$$2" filter-triangle.scad || exit 1; }; \
	  r bac "1. Tank triangle 113mm black - reprint.stl"; \
	  r propre_gauche "2. Clean Roll Holder triangle left black - reprint.stl"; r propre_droite "2. Clean Roll Holder triangle right black - reprint.stl"; \
	  r sale_gauche "3. Dirty Roll Holder triangle left motor black - reprint.stl"; r sale_droite "3. Dirty Roll Holder triangle right black - reprint.stl"; \
	  a() { openscad --backend=manifold --export-format=binstl -D "piece=\"$$1\"" -o "stl/$$2" float-adapter.scad || exit 1; }; \
	  a equerre "7. Float Mount - P5 (Vertical Sensor Bracket) black.stl"; a vis "7. Float Mount - P6 (Bolt) black.stl"; \
	  a molette "7. Float Mount - P7 (Knob Nut) black.stl"; \
	  b() { openscad --backend=manifold --export-format=binstl -D "piece=\"$$1\"" -o "stl/$$2" splice-box.scad || exit 1; }; \
	  b boitier "11. Splice Box - P1 (Box) black.stl"; b capuchon "11. Splice Box - P2 (Cap) red.stl"; \
	  b goupille "11. Splice Box - P3 (Pin x2) black.stl"; b passe_cable "12. Cable Clip (x8) black.stl"; \
	  openscad --backend=manifold --export-format=binstl -o stl/Assembly_triangle.stl filter-triangle.scad && \
	  openscad --backend=manifold --enable=lazy-union -o stl/Assembly_triangle.3mf filter-triangle.scad'
	python3 -I scripts/tools/3mf_opaque.py impression-3d/roller-filter-triangle/stl/Assembly_triangle.3mf
	@mkdir -p impression-3d/feeder/stl
	docker run --rm -v "$(CURDIR)/impression-3d":/w -w /w/feeder openscad/openscad:dev sh -c '\
	  r() { openscad --backend=manifold --export-format=binstl -D "piece=\"$$1\"" $$3 -o "stl/$$2" nourrisseur.scad || exit 1; }; \
	  r socle "1. Socle noir.stl"; \
	  r potence "2. Potence - vitre 8 mm noir.stl" "-D vitre=8"; \
	  r potence "2. Potence - vitre 10 mm noir.stl" "-D vitre=10"; \
	  r disque "3. Disque doseur - alvéoles 5 mm rouge.stl" "-D poche_d=5"; \
	  r disque "3. Disque doseur fin - alvéoles 3,5 mm rouge.stl" "-D poche_d=3.5"; \
	  r tremie "4. Trémie noir - bague rouge.stl"; r couvercle "5. Couvercle à dessiccant rouge.stl"; r capuchon "6. Capuchon poisson-clown rouge.stl"; \
	  r bouchon "7. Bouchon moteur rouge.stl"; \
	  mkdir -p stl/coraux; c() { r "$$1" "coraux/$$2" "-D variante=\"coraux\" $$3"; }; \
	  c socle "1. Socle coraux noir.stl"; \
	  c potence "2. Potence - vitre 8 mm noir.stl" "-D vitre=8"; c potence "2. Potence - vitre 10 mm noir.stl" "-D vitre=10"; \
	  c disque "3. Disque doseur fin - alvéoles 3,5 mm rouge.stl" "-D poche_d=3.5"; \
	  c tremie "4. Trémie noir - bague rouge.stl"; c couvercle "5. Couvercle à dessiccant rouge.stl"; \
	  c capuchon "6. Capuchon corail rouge.stl"; c bouchon "7. Bouchon moteur rouge.stl"; \
	  openscad --backend=manifold --export-format=binstl -o stl/assemblage.stl nourrisseur.scad && \
	  openscad --backend=manifold --enable=lazy-union -o stl/assemblage.3mf nourrisseur.scad'
	python3 -I scripts/tools/3mf_opaque.py impression-3d/feeder/stl/assemblage.3mf
	@mkdir -p impression-3d/osmolateur/stl
	docker run --rm -v "$(CURDIR)/impression-3d":/w -w /w/osmolateur openscad/openscad:dev sh -c '\
	  r() { openscad --backend=manifold --export-format=binstl -D "piece=\"$$1\"" $$3 -o "stl/$$2" osmolateur.scad || exit 1; }; \
	  r support "1. Support noir.stl"; r curseur "2. Curseur capteur rouge - x2.stl"; r goupille "3. Goupilles rouge.stl"; r capuchon "4. Capuchon des soudures rouge.stl"; \
	  openscad --backend=manifold --export-format=binstl -D "piece=\"support\"" -o "stl/5. Support tuyau noir.stl" tuyau.scad && \
	  openscad --backend=manifold --export-format=binstl -o stl/assemblage.stl osmolateur.scad && \
	  openscad --backend=manifold --enable=lazy-union -o stl/assemblage.3mf osmolateur.scad'
	python3 -I scripts/tools/3mf_opaque.py impression-3d/osmolateur/stl/assemblage.3mf
	@mkdir -p impression-3d/sondes-temperature/stl
	docker run --rm -v "$(CURDIR)/impression-3d":/w -w /w/sondes-temperature openscad/openscad:dev sh -c '\
	  r() { openscad --backend=manifold --export-format=binstl -D "piece=\"$$1\"" $$3 -o "stl/$$2" sondes.scad || exit 1; }; \
	  r eau "1. Support sonde eau noir.stl"; r air "2. Support sonde air noir.stl"; \
	  openscad --backend=manifold --export-format=binstl -o stl/assemblage.stl sondes.scad && \
	  openscad --backend=manifold --enable=lazy-union -o stl/assemblage.3mf sondes.scad'
	python3 -I scripts/tools/3mf_opaque.py impression-3d/sondes-temperature/stl/assemblage.3mf
	@mkdir -p impression-3d/reserve/stl
	docker run --rm -v "$(CURDIR)/impression-3d":/w -w /w/reserve openscad/openscad:dev sh -c '\
	  r() { openscad --backend=manifold --export-format=binstl -D "piece=\"$$1\"" $$4 -o "stl/$$2" $$3.scad || exit 1; }; \
	  r support "1. Support flotteur rouge.stl" reserve; \
	  r boite "2. Boite soudures - vitre 4 mm noir.stl" boite "-Dvitre=4"; r boite "2. Boite soudures - vitre 5 mm noir.stl" boite "-Dvitre=5"; r boite "2. Boite soudures - à coller noir.stl" boite "-Dpince=false"; r boite "2. Boite soudures - à coller, capteur sur le côté noir.stl" boite "-Dpince=false -Dfil_cote=true"; r couvercle "3. Couvercle soudures rouge.stl" boite; \
	  openscad --backend=manifold --export-format=binstl -o stl/assemblage.stl reserve.scad && \
	  openscad --backend=manifold --enable=lazy-union -o stl/assemblage.3mf reserve.scad'
	python3 -I scripts/tools/3mf_opaque.py impression-3d/reserve/stl/assemblage.3mf
	@mkdir -p impression-3d/ecumeur/stl
	docker run --rm -v "$(CURDIR)/impression-3d":/w -w /w/ecumeur openscad/openscad:dev sh -c '\
	  r() { openscad --backend=manifold --export-format=binstl -D "piece=\"$$1\"" $$3 -o "stl/$$2" boite.scad || exit 1; }; \
	  r boite "1. Boite capteur ecumeur noir.stl"; r couvercle "2. Couvercle capteur ecumeur rouge.stl"; \
	  r boite "3. Boite capteur refuge noir.stl" "-Dvariante=\"refuge\""; \
	  openscad --backend=manifold --export-format=binstl -o stl/assemblage.stl boite.scad && \
	  openscad --backend=manifold --enable=lazy-union -o stl/assemblage.3mf boite.scad'
	python3 -I scripts/tools/3mf_opaque.py impression-3d/ecumeur/stl/assemblage.3mf
	@mkdir -p impression-3d/refuge/stl
	docker run --rm -v "$(CURDIR)/impression-3d":/w -w /w/refuge openscad/openscad:dev sh -c '\
	  r() { openscad --backend=manifold --export-format=binstl -D "piece=\"$$1\"" -o "stl/$$2" couvercle-refuge.scad || exit 1; }; \
	  r corps "1. Corps du couvercle noir.stl"; r pieds "2. Pieds d angle rouge - x4.stl"; r cadre "3. Cadre plexi rouge.stl"; \
	  r capot "4. Capot ventilateur rouge.stl"; r boitier "5. Boitier de soudure noir.stl"; r capuchon "6. Capuchon GX-12 rouge.stl"; \
	  openscad --backend=manifold --export-format=binstl -o stl/assemblage.stl couvercle-refuge.scad && \
	  openscad --backend=manifold --enable=lazy-union -o stl/assemblage.3mf couvercle-refuge.scad'
	python3 -I scripts/tools/3mf_opaque.py impression-3d/refuge/stl/assemblage.3mf

##@ Base de données
db: ## Client MariaDB dans le conteneur (base myreefpi)
	docker exec -i $(TTY) myreefpi-db mariadb -uroot -proot myreefpi
pma: ## Ouvre phpMyAdmin
	open http://localhost:8081
mail: ## Ouvre Mailpit
	open http://localhost:8025

##@ Raspberry (docker-compose.pi.yml, à lancer sur le Pi)
PI     ?= pi@192.168.1.16
PI_DIR ?= myreefpi
deploy: ## Depuis le Mac : vérifie config.txt et le brochage du Pi, puis make pi-deploy par SSH : make deploy [PI=pi@… PI_DIR=…]
	@python3 scripts/tools/check_deploy.py '$(PI)' '$(PI_DIR)'
	ssh -t $(PI) 'cd $(PI_DIR) && make pi-deploy'
pi-deploy: ## Sur le Pi : récupère le code, reconstruit, attend les healthchecks, migre, resynchronise, état final
	@test -z "$$(git status --porcelain --untracked-files=no)" || { echo "Modifications locales sur le Pi : déploiement annulé (git status)."; exit 1; }
	git pull --ff-only
	$(DC_PI) build
	@# var/ est un volume (var_data) : il masque le cache Symfony de la nouvelle image, on le reconstruit avant de démarrer
	$(DC_PI) run --rm --no-deps -T web php bin/console cache:clear
	@# planificateur arrêté pendant la mise à jour et démarré une seule fois, à la fin : une seule notification de mise en route.
	@# trap : il repart toujours, même si une étape échoue ou si la connexion SSH coupe
	@set -e; trap 'exit 130' HUP INT TERM; trap '$(DC_PI) up -d scheduler >/dev/null 2>&1' EXIT; set -x; \
	$(DC_PI) stop scheduler; \
	$(DC_PI) up -d --wait $$($(DC_PI) config --services | grep -vx scheduler); \
	$(DC_PI) exec -T web php bin/console app:db:migrate; \
	$(DC_PI) exec -T web php bin/console app:status:sync; \
	$(DC_PI) up -d --wait scheduler
	$(DC_PI) ps
	@echo "Déploiement terminé : $$(git log -1 --format='%h %s')"
pi-up: ## Construit et démarre la prod
	$(DC_PI) up -d --build
pi-down: ## Arrête la prod
	$(DC_PI) down
pi-logs: ## Suit les logs du planificateur
	$(DC_PI) logs -f scheduler
pi-logs-mqtt: ## Suit les logs du pont MQTT (Home Assistant)
	$(DC_PI) logs -f mqtt
pi-migrate: ## Applique les migrations
	$(DC_PI) exec web php bin/console app:db:migrate
pi-shell: ## Shell dans le conteneur web
	$(DC_PI) exec web bash
pi-gpio: ## État des relais et capteurs (vrais GPIO)
	$(DC_PI) exec web php bin/console app:gpio $(a)
