# MyReefPi (ex-AQUA) — Supervision d'aquarium récifal

Application **Symfony 7.4 / PHP 8.5** qui pilote et supervise un aquarium récifal depuis un Raspberry Pi 4 :
température (eau, air, CPU), osmolateur, écumeur, bailling, éclairage du refuge, analyses d'eau, logs, alertes mail.
Les entrées/sorties matérielles (GPIO) passent par un **service Python 3 permanent** (`scripts/gpio_service.py`, conteneur `gpio`) que PHP interroge en TCP ; toute la logique métier est en PHP.
Langue du projet et des échanges : **français**.
Nom : **MyReefPi** partout depuis le 2026-12-18 (avant : « AQUA » / « Reef Pi », ce dernier étant un projet open source existant) : dépôt GitHub `alexandreBoussemart/myreefpi` (l'ancienne adresse `…/aqua` redirige), dossier `~/Workspaces/AQUA/myreefpi` sur le Mac (le dossier parent AQUA garde son nom : HOMEASSISTANT et mémoire de Claude), projet Docker `myreefpi` (`name:` fixé dans les compose, volumes `myreefpi_*`), conteneurs `myreefpi-*`, base `myreefpi`, appli dans `/var/www/html/myreefpi`, préfixes `/myreefpi` et ancien `/aqua` toujours servis, MQTT `myreefpi/…` (l'ancien `aqua/…` est effacé par le pont au démarrage : `HomeAssistantMqtt::legacyCleanup()`), préférences du navigateur `myreefpi-theme|nav` (repli sur `aqua-*`). Restent volontairement `aqua` : bloc « # --- AQUA » de config.txt du Pi, migrations déjà appliquées.

## Architecture

```
bin/console                  commandes (crons app:cron:*, planificateur, migrations)
config/                      config Symfony (security.yaml, services.yaml…)
config.json                  config de l'appli (BDD, SMTP, sondes, utilisateur) — ignoré par git
config/gpio.json             brochage GPIO (entrées, relais, logique active haut/bas, watchdog) partagé PHP + service GPIO
migrations/*.sql             migrations SQL maison (app:db:migrate, table app_migration)
public/                      seul dossier exposé (index.php, build/css|js|fonts, favicon)
src/
  Command/Cron/*Command.php  un cron = une commande app:cron:* (+ CronTools : services communs)
  Command/                   app:scheduler:work, app:db:migrate, app:status:sync, app:gpio (état / pilotage manuel)
  Scheduler/Scheduler.php    planificateur unique (expressions cron en BDD, table cron_task)
  Controller/                Dashboard, Configuration, Analyse, Action (pauses, changements d'eau), Page (logs, monitoring, schéma, câblage GPIO), Hardware (relais, crons), Security
  Repository/                accès BDD Doctrine DBAL (requêtes préparées) : Config, Status, State, Log, Activity, Timer, Measure, CronTask
  Gpio/GpioClient.php        client du service GPIO (read, readStable = double lecture anti-rebond, setRelay, relays)
  Service/                   Relay (via GpioClient), SensorReader (1-Wire), Reminders, WaterParams, Charts, Backup, Dates
  Mail/                      Notifier (Symfony Mailer), AlertMailer (mails d'état, rappels, rapport 8h, anti-spam), MailMessage (contenu + couleur), AlertTexts (textes par état), MailRenderer (mise en page templates/mail/layout.html.twig)
  Domain/Equipment.php       constantes métier (équipements, contrôles, relais, calendrier de nourrissage)
  Domain/Levels.php          interprétation des capteurs de niveau (osmolateur, écumeur, bailling) → états
  Config/AppConfig.php       lecture de config.json ; Database/ConnectionFactory ; Security/ConfigUserProvider
  EventSubscriber/CsrfGuardSubscriber.php   jeton CSRF obligatoire sur tout POST
templates/                   Twig (base + un dossier par page, _partials/)
scripts/gpio_service.py      service GPIO permanent (seul processus qui touche aux broches ; pas de BDD ni de mail)
src/Mqtt/MqttBridge.php      pont MQTT vers Home Assistant (logique testable) ; Command/MqttBridgeCommand = processus permanent (conteneur mqtt)
scripts/tools/               outils : check_deploy.py (contrôles de make deploy), 3mf_opaque.py, 3mf_to_glb.py ; pdf/ = générateurs des notices (make notices : build.sh, HTML en PHP dans myreefpi-web ou Python, vues OpenSCAD scenes-v2.scad, Chrome headless, assemblage pypdf dans python:3.13-slim ; brouillons dans var/pdf/)
tests/                       Unit/ (PHPUnit ; Unit/Cron : crons sur SQLite en mémoire + FakeGpioClient), Python/ (service GPIO, faux RPi.GPIO), E2E/smoke.py
.github/workflows/ci.yml     CI GitHub : PHPUnit, PHPStan (niveau 8), lints Symfony, tests Python, e2e dans Docker (docker-compose.ci.yml)
assets/src/scss/             sources CSS (base.scss = sous-ensemble Bootstrap 3 / Gentelella utilisé, reef.scss = thème)
public/build/js/             app.js (script commun sans dépendance), reef-ui.js, reef-charts.js, live.js, unsaved.js, vendor/
var/                         state/ (cache d'état), status/ (interrupteurs), backup/, cache/, log/
impression-3d/               pièces à imprimer, 9 dossiers au même format (README.md, *.scad, apercu*.png, stl/ = STL numérotés avec la couleur + assemblage.stl/.3mf, svg/ si besoin ; index dans impression-3d/README.md) : boitier-myreefpi-v2/ (boitier-v2.scad : version compacte 150 × 80 × 102, façade = fond imprimé, couches GX-12 / relais / platine du Pi, ventilateur sur le couvercle arrière ; ensemble.scad), boitier-myreefpi/ (boitier-connecteurs.scad, boitier-pi.scad, decor.scad = scènes récifales d'après public/build/img, ensemble.scad = ensemble monté en couleurs ; plus de plaque ni de boîtier du Pi : Pi nu, convertisseur et ventilateur dans le boîtier des connecteurs), roller-filter-triangle/ (Rollermat 113 mm de l'utilisateur replié en V pour la décante 23 × 32 cm, filter-triangle.scad, noms en anglais, sources/ = les 2 supports 113 mm d'origine ; l'ancien roller-filter/ en U supprimé, copie dans ~/Downloads), feeder/ (nourrisseur.scad, version extérieure en **forme d'œuf** Ø 75 (`oeuf_r`, `oeuf_h`, `r_oeuf()` / `r_dessous()`, décor récifal de `../boitier-myreefpi/decor.scad`) : socle hors de l'aquarium + potence collée (pince vitre 8 ou 10 mm, tube de descente à 50°), couvercle en dôme à chambre de dessiccant + capuchon au poisson-clown, disque 12 alvéoles Ø 5 ou 3,5, trémie, moteur N20 12 V 10 tr/min (`n20_long`) ⇒ 0,5 s = 1 alvéole), osmolateur/ (support des flotteurs ; tuyau.scad = pince du tuyau de 7 mm), sondes-temperature/ (DS18B20 eau et air, sondes.scad reprend les modules d'osmolateur.scad par use<>), reserve/ (équerre du flotteur de la réserve, collée au silicone ; boite.scad = boîte des soudures à cheval sur la vitre), ecumeur/ (boite.scad : boîtier du capteur collé sur l'écumeur, GX-12 dans le couvercle), refuge/ (couvercle-refuge.scad d'après le .skp de l'utilisateur dans sources/ ; corps 179 × 162 + 4 pieds d'angle séparés pour tenir sur le plateau)
docker/                      Dockerfile (cibles dev/prod), conf Apache, entrypoint, faux GPIO, sondes factices, build CSS
README.md                    présentation (vitrine) avec captures d'écran (captures/) ; DOCUMENTATION.md = fonctionnalités page par page et guide technique
captures/                    captures du README (données de démonstration, cf. journal du 2026-12-18)
```

### Câblage (page `/cablage`, ex-`/cablage-gpio` redirigée en 301) et prises
- Trois onglets (`templates/cablage/`, onglet mémorisé dans l'URL `#cablage-gpio` / `#cablage-prises` / `#cablage-connecteurs`) ; **Connecteurs** : 16 connecteurs GX-12 du boîtier (`Domain/Connectors` : broches [type, nom gpio.json, broche physique, fil côté appareil], ordre de `CONNECTORS` = ordre de la façade imprimée, numéro 1 à 16 gravé à gauche de chaque trou et affiché sur la carte (`number`, testé contre `rangees` du .scad), − 12 V toujours en broche 1, paires GX-12 standard partout (embase mâle sur le boîtier, choix de l'utilisateur le 2026-12-04 : branchés une fois pour toutes), dessin SVG de la face, `tests/Unit/ConnectorsTest.php` : chaque entrée / relais de gpio.json sort par un seul connecteur) ; **Câblage GPIO** (connecteur du Pi) et **Câblage prises** (2 rallonges horizontales de 5 prises : 1-7 sur relais, 8-10 sans relais ; appareil, borne NC/NO, GPIO et broche ; données `GpioWiring::strips()`).
- Brochage utilisé : `config/gpio.json` (noms d'entrées / relais → GPIO BCM). Schéma de la page : `src/Domain/GpioWiring.php` (clé `gpio` = nom dans gpio.json). Libellés / icônes / pilotage auto / verrou des prises : `Domain/Equipment::RELAYS`. `tests/Unit/GpioWiringTest.php` vérifie la cohérence, l'absence de broche en double, le watchdog de la pompe, le câblage de sécurité et la ligne `config.txt` : **toute modification de câblage = mettre à jour gpio.json, GpioWiring, Equipment::RELAYS ET Connectors**.
- Entrées (BCM → physique) : DS18B20 eau + air 1-Wire GPIO4 → 7 (3,3 V broche 1, pull-up 4,7 kΩ) · écumeur godet GPIO18 → 12 · osmolateur trop haut GPIO23 → 16 · osmolateur niveau OK GPIO24 → 18 · bailling 1/2/3 GPIO8 → 24 / GPIO6 → 31 / GPIO22 → 15 · **cuve d'eau osmosée GPIO1 → 28** (masse broche 30, `force_eeprom_read=0`) · **trop-plein du refuge GPIO0 → 27** (`force_eeprom_read=0`) (port série à désactiver sur le Pi : `enable_uart=0`, pas de `console=serial0` dans cmdline.txt). Capteurs de niveau en entrée pull-up (contact vers GND).
- **Pages actualisées sans rechargement** (`public/build/js/live.js`) : la page est relue toutes les 5 s (en-tête `X-Live`, plus espacé si le Pi est lent, pause si l'onglet est masqué) et seuls les blocs `data-live="clé"` (contenu) / `data-live-attrs="clé"` (attributs) changés côté serveur sont remplacés. **Nouvel affichage d'état = lui mettre un `data-live` à clé unique, jamais autour d'un champ de réglage ni d'un élément avec un écouteur direct** (écouteurs délégués seulement). Graphiques : données JSON dans le panneau (`.reef-chart-data`), redessinés sur `live:after`. Tableaux triables : `live:rows`. Messages flash non consommés par la relecture. Page Capteurs : son propre script, chaque seconde.
- **Page Capteurs** (`/capteurs`, `HardwareController::sensors`) : contact et état relus chaque seconde en AJAX (`capteurs_etat`, menus « Sens » non touchés) ; les 7 capteurs de niveau (`Levels::SENSORS` : libellé, état OK / alerte, valeur brute d'alerte par défaut), contact lu en direct, état interprété, réglage du **sens** (table `core_config_sensor`, `inverted`, migration 012). Le sens n'est appliqué qu'à un endroit : `Service/LevelSensors` (lecture des capteurs par les crons osmolateur, écumeur, bailling, cuve ; réglage relu toutes les 30 s), `Domain/Levels` reçoit toujours des valeurs dans le sens par défaut.
- **Cuve d'eau osmosée** : cron `app:cron:cuve-osmose` (double lecture à 2 s), état `cuve_osmose` (state_1 bas = erreur → mail via le cron mail + rappels, state_2 OK, state_3 GPIO, state_4 cron, state_99 désactivé), interrupteur `cuve_osmose`, contrôle `controle_cuve_osmose`, tuile sur le dashboard. **N'interagit pas avec l'osmolateur** (choix de l'utilisateur, testé) : cuve vide ou capteur en erreur, l'osmolateur fonctionne normalement et ne passe en erreur que si la durée max. de remplissage est atteinte (pompe à vide). To Do list : `Reminders::todo()` = tâches signalées par les capteurs (`STATE_TASKS`) + entretiens en retard (dashboard et rapport de 8 h).
- **15 relais** (7 prises sur relais + 8 relais 12 V : relais 8 à 10 ci-dessous, 11 à 13 pompes doseuses, 14 et 15 nourrisseurs poissons / coraux ; 10 relais au 2026-11-28) : relais 1 à 7 (rallonges) : modules relais 5 V 1 canal **JQC3F-05VDC-C** (broches VCC / GND / IN, sans cavalier ni optocoupleur, transistor : **actifs à l'état haut**, `active_low: false`, commandés directement par les 3,3 V du GPIO) ; **relais 8 à 15 (circuit 12 V) : module 8 relais HW-281** du boîtier (relais 12 V FL-3FF-S-Z, optocoupleurs, **actif à l'état bas**, `active_low: true` depuis le 2026-12-16 ; IN1-IN8 = relais 8-15, VCC au 3,3 V du Pi, cavalier JD-VCC retiré et JD-VCC au + 12 V) ; `GpioWiring::bootConfig` donne alors 2 lignes : `op,dl` (relais 1-7) et `op,dh` (relais 8-15). VCC sur une **alim 5 V externe** (≥ 2 A, ~75 mA par module, pas la broche 5 V du Pi), GND sur son − **et** sur le GND du Pi (broche 39, masse commune obligatoire), IN sur le GPIO. Avant de relier un module au Pi : IN débranché, vérifier ≈ 0 V sur IN (≈ 5 V = version active à l'état bas avec tirage au 5 V, à ne pas brancher directement). **Prises 1 à 7 sur relais** (n° de prise = n° de relais) : rallonge 1 = 1 brassage 1 GPIO16→36 · 2 brassage 2 GPIO10→19 · 3 brassage 3 GPIO27→13 · 4 pompe refuge GPIO17→11 · 5 chauffage GPIO9→21 ; rallonge 2 = 6 écumeur GPIO11→23 · 7 pompe de remontée GPIO25→22. **Prises 8 à 10 sans relais** (`Equipment::DIRECT_SOCKETS`, n° de prise => appareil ou null = libre, toujours alimentées), sur la rallonge 2 : 8 éclairage aquarium, 9 éclairage décante, 10 alimentation Raspberry. **Plus de rallonge 3** (2026-12-11, demande de l'utilisateur). **Circuit 12 V** (alimentation 12 V commune, hors rallonges, `circuit: 12v` dans gpio.json, `dc12v` dans `Equipment::RELAYS`, pastille « 12 V » sur l'accueil) : relais 8 pompe osmolateur GPIO26→37, relais 9 éclairage refuge GPIO21→40, relais 10 moteur du filtre à rouleau GPIO19→35, + 12 V sur COM, NO vers le + de l'appareil. `GpioWiring::strips()` construit les rallonges prise par prise (résumé « relais a à b · prises x, y et z sans relais »). GPIO libres : 2 et 3 seulement, **réservés au bus I²C des futures sondes pH / ORP / salinité** (cartes isolées type Atlas EZO) : SDA broche 3 (GPIO 2), SCL broche 5 (GPIO 3), + 3,3 V broche 17, GND broche 9 (`GpioWiring::PROBE_CONNECTOR`, type `i2c` sur le schéma, encart dans Câblage › Câblage capteurs) ; **plus de connecteur en façade** (le n° 11 est passé au nourrisseur des coraux le 2026-12-12). GPIO 2 / 3 ne conviennent pas à un relais : tirage de 1,8 kΩ au 3,3 V sur le Pi, relais collé au démarrage.
- `contact` par relais : **NC** = prise alimentée au repos (brassage, pompe refuge, chauffage, écumeur, pompe de remontée), **NO** = coupée au repos (relais 12 V : pompe osmolateur, éclairage refuge). « on » = prise alimentée ; le service traduit en niveau de broche (active_low + contact). Repos = bobine non alimentée = état quand le Pi est éteint : appliqué au démarrage/arrêt du service et en cas de blocage. Appareils sur GPIO ≥ 9 (tirés à l'état bas au boot = relais au repos) + ligne `gpio=…=op,dl` dans `/boot/firmware/config.txt` (affichée sur la page).
- Prises sur l'accueil et la page Relais (`_partials/sockets.html.twig`, bascule AJAX dans `reef-ui.js`, route `relais_switch` qui renvoie du JSON en AJAX avec l'état relu et le texte affiché). **Prise de l'écumeur (n° 6)** : `switch: on_off_ecumeur` dans `Equipment::RELAYS`, son bouton bascule l'interrupteur « Écumeur en marche » (seule commande de l'écumeur, retirée des Actions rapides qui n'ont plus que « Activer l'osmolateur ») : arrêté ⇒ prise coupée tout de suite, en marche ⇒ le cron l'allume si le godet est OK ; états affichés En marche / En marche · prise coupée / Arrêté (`Relay::sockets()`, testé par `RelaySocketsTest`). Pastille « auto » : prise pilotée par un cron (osmolateur, écumeur, éclairage refuge), un changement manuel peut être annulé au passage suivant.

### Fonctionnement
- **Interrupteurs** (`core_config_status`) : valeur en BDD + fichier `var/status/<nom>` (lecture rapide par les crons). `app:status:sync` recrée les fichiers depuis la BDD.
- **États** (`core_config_state`) : `StateRepository::set()` n'écrit/logue que si l'état change (cache `var/state/<path>-<value>`).
- **Service GPIO** (`scripts/gpio_service.py`, conteneur `gpio`, port 7070 interne, `GPIO_SERVICE` dans `.env`) : une requête JSON par ligne (`ping`, `read`, `set`, `status`), entrées et relais désignés par leur nom. Garde les broches réservées (les relais conservent leur état). Tous les relais au repos au démarrage et à l'arrêt (prises NC alimentées, NO coupées). **Watchdog** : la pompe de l'osmolateur est coupée si aucune commande « on » ne la confirme depuis 15 s (cron planté). Service injoignable ⇒ crons en erreur GPIO (osmolateur `state_6`, écumeur `state_3`, bailling `state_9`), mail via le cron mail.
- **Crons d'équipement** : double lecture anti-rebond (`GpioClient::readStable` : osmolateur 0,5 s, écumeur 2 s, bailling 20 s), interprétation par `Domain/Levels`. Osmolateur : pompe coupée **en premier** en cas d'erreur ; appoint après niveau atteint (`temps_mini_pompe_osmolateur`) en surveillant le flotteur trop haut ; durée max. de remplissage (`state_8`). Réglages `temps_coupure_pompe_osmolateur` (5–600 s, défaut 25) et `temps_mini_pompe_osmolateur` (0–60 s) : bornes dans `ConfigRepository::BOUNDS`, validées à l'enregistrement et appliquées par `getBounded()` (valeur hors bornes ⇒ défaut, la sécurité n'est jamais désactivée). Logique d'un passage dans `OsmolateurCommand::tick()`, couverte par `tests/Unit/Cron/OsmolateurCommandTest.php` (dont l'ordre « couper la pompe puis enregistrer l'erreur », vérifié par un trigger SQLite).
- **Pompes doseuses** (page `/pompes-doseuses`, `DosageController`, menu « Pompes doseuses », onglets Programmation / Calibrage / Conseils / Historique, mémorisés dans l'URL) : 3 moteurs 12 V, relais 11 `dose_1` GPIO20→38, 12 `dose_2` GPIO15→10, 13 `dose_3` GPIO13→33 (NO, watchdog 3 s, circuit 12 V, `dashboard: false` : pas de bouton sur l'accueil ni Test relais). Tables `dosing_pump` (nom, active, débit `flow_ml_s`), `dosing_schedule` (heure, ml, jours ISO « 1234567 », actif ; créneaux libres, assistant « Répartir »), `dosing_log` (auto / manuel / amorcage / calibrage / verification). `Service/Dosing` : durée = ml / débit, **jamais de dose sans calibrage**, pas de plafond journalier (supprimé à la demande de l'utilisateur, migration 022), ≤ 100 ml et ≤ 600 s par dose, volumes versés = doses auto + manuelles (amorçage, calibrage, vérification exclus), une pompe à la fois (verrou `var/lock/pompes-doseuses.lock`), créneau versé une seule fois par jour et rattrapé seulement dans les 5 min. Calibrage : amorcer, Start / Stop jusqu'au trait 50 ou 100 ml (`HeldRun`, ≤ 300 s) ⇒ débit, vérifier sur 50 ml. Amorçage des 3 pompes ensemble depuis l'accueil (`duree_amorcage_pompes`). Cron `app:cron:dosage` (chaque minute ; dose refusée ⇒ état `dosage` state_1, alerte critique). Dose manuelle « ml + Run ». Interrupteur `dosage` (réglé sur la page). `Service/TimedRelay` (marche chronométrée à watchdog) partagé avec le filtre à rouleau. Migration 021.
- **Mode nourrissage** : à chaque repas programmé ou manuel (pas le test), les pompes de brassage qui tournent (`Feeding::PAUSED_RELAYS`, l'écumeur n'est pas touché) sont coupées `pause_minutes` (défaut 3, 0 = désactivé, réglé sur la page Nourrissage) puis rallumées par le cron du nourrissage (vérifié toutes les 5 s) ; seules celles coupées par le mode nourrissage sont rallumées (`feeding_settings.pause_until` / `paused_relays`) ; la distribution attend `calm_seconds` (15 s par défaut, 0-60, « Attente avant le repas » sur la page Nourrissage, migration 037) après la coupure pour que l'eau se calme, sauf si le brassage était déjà coupé ; bouton « Rallumer maintenant » (accueil, page). Migration 028.
- **Pauses minutées** (`Service/Pauses`, `Equipment::PAUSABLE` / `PAUSE_RELAYS`, table `timer` + colonne `relays`, migration 029) : boutons de l'accueil Pause écumeur, Pause osmolateur, **Pause brassage** (pompes de brassage 1-3), **Pause pompe de remontée** et **Changement d'eau** (les quatre) ; durées `timer_ecumeur|osmolateur|brassage|remontee` (Configuration › Réglages › Durées de pause, 25 min par défaut ; illisible ou nulle ⇒ 25 min). Écumeur / osmolateur : leur cron s'arrête (état state_97). Brassage / remontée : seules les prises allumées sont coupées et seules celles-ci sont rallumées (✕ « Rallumer maintenant » ou échéance : `app:cron:timer`, vérifié toutes les 5 s, même si l'interrupteur général des tâches est coupé ; GPIO injoignable ⇒ pause conservée, nouvel essai). Le mode nourrissage ne rallume pas les pompes tenues par une pause brassage (c'est la pause qui les rallume). Tuile « REPRISE » : pause levée, état pas encore relu par le cron.
- **Redémarrage du Pi / du service GPIO** (`app:cron:demarrage`, chaque minute) : heure de démarrage du Pi (`/proc/uptime`) et du service GPIO (`ping` renvoie `started`) comparées à `var/state/demarrage.json` ; changement ⇒ journal, notification unique de mise en route (`StartupHold` / `StartupReport`, source `redemarrage`) et `Pauses::reapply()` recoupe les prises des pauses en cours (pause brassage / remontée, changement d'eau, mode nourrissage), remises au repos par le service. Un déploiement (`make pi-deploy`) le déclenche aussi.
- **Suivi de l'évaporation** (migration 031) : `OsmolateurCommand` enregistre la durée de chaque remplissage (state_3 quitté, appoint compris) dans `osmo_fill` (jamais bloquant pour la sécurité) ; réglage `debit_pompe_osmolateur` (L/min, 0 = inconnu ⇒ secondes de pompe) ; graphique « Appoint d'eau osmosée par jour » (30 jours jusqu'à hier, ligne « habituel » = médiane des 14 jours, « anormal » = double) sur l'accueil ; `app:cron:evaporation` à 7 h 50 : appoint de la veille > 2 × la médiane (et +60 s) ou nul ⇒ alerte (source `evaporation`), à partir de 7 jours de suivi (`Service/Evaporation`). Purge des remplissages après 400 jours.
- **Conseils de dosage Balling** (Pompes doseuses › onglet Conseils, `Service/BallingAdvisor`, table `dosing_balling`, migrations 034-036), **d'après le mode d'emploi Zoanthus** (blog zoanthus.fr « Tout savoir sur la méthode Balling » : recette 358 g / 420 g / 122 g pour 5 L, départ 20 ml pour 100 L par jour de chaque solution, volumes égaux, 4 doses par jour, 30 min entre les solutions, tests tous les 2 jours pendant ~2 semaines, Mg apporté par le Balling 3, cibles Ca 400-430 / KH 8-10 / Mg 1300-1350 ; fourchette KH de l'appli : 8 à 10, cible 9, `WaterParams`) : pompe 1 = Balling 1 (CaCl₂·2H₂O → Ca), 2 = Balling 2 (NaHCO₃ → KH), 3 = Balling 3 (même volume que le 1). Réglages : volume d'eau du bac (**150 L**, bac de l'utilisateur), g/L de chaque solution (71,6 / 84). Sans deux analyses exploitables : dose de départ Zoanthus. « Répartir » prérempli : 4 doses (0 h, 6 h, 12 h, 18 h), Balling 2 décalé de 30 min, Balling 3 de 1 h. Magnésium : dernière analyse, alerte sous 1300 (complément), « ancienne » au-delà de 30 jours. Entre les deux dernières analyses espacées de 2 à 30 jours : consommation/jour = dosé/jour × effet d'1 ml − évolution/jour ; conseil = maintien + retour vers la cible (`WaterParams` idéal) en 7 jours, hausse plafonnée (20 mg/l Ca, 0,5 °dKH par jour) ; changement d'eau pendant la période signalé. Bouton « Répartir » : ouvre l'outil de répartition de la pompe avec le total prérempli.
- **Réserves** (`Service/Reserves`, `app:cron:reserves` chaque heure à :12, migrations 038-040) : **bidons** des pompes doseuses (`dosing_pump.container_ml` / `remaining_ml` / `filled_at` ; « Bidon rempli » = reste à la capacité ; `Dosing` déduit chaque dose et chaque marche amorçage / calibrage / vérification estimée au débit connu, `DosingRepository::draw()` ; jours restants = reste / volume programmé par jour, sinon moyenne 7 jours ; bientôt vide ≤ 5 jours ou ≤ 10 %, pompe inactive ignorée ; état `bidons`) et **rouleau** du filtre (table `filter_roll` : `length_m` 28 par défaut, `cm_per_s` vitesse du papier (0 = à calibrer), `advances` et `motor_seconds` incrémentés par `FilterRoller::advance()` (compteurs jamais purgés) ; « Rouleau neuf posé » remet à 0 ; déroulé = secondes de moteur × vitesse, reste = longueur − déroulé, une avance = vitesse × durée d'avance (le champ « Une avance (cm) » modifié recalcule la vitesse) ; **calibrage Start / Stop** en AJAX (`/filtre-rouleau/calibrage/start|keep|stop` : moteur confirmé chaque seconde par la page à cause du watchdog de 3 s, 60 s max., confirmation perdue ⇒ calibrage à refaire, fichier `var/state/filtre-calibrage.json`, le cron n'avance pas pendant un calibrage, papier du calibrage compté), puis cm mesurés ⇒ vitesse, et **la durée chronométrée devient la durée d'avance** `temps_moteur_filtre_rouleau` (décimale au dixième, `ConfigRepository::getBoundedFloat`, 1-60 s) ; jours d'après les avances des 7 derniers jours ; bientôt fini ≤ 3 jours ou ≤ 10 % ; état `rouleau`). state_1 = bientôt vide (mail, iPhone, To Do), state_2 = OK / non suivi.
- **Alimentation en direct** (Monitoring, encart `#power-live`) : route JSON `monitoring_power` (`/monitoring/alimentation`) relue chaque seconde par la page ; `?history=1` (ouverture puis chaque minute) renvoie les frises `PowerEvents::history()` : 5 min à la seconde (lectures du cron à 2 s, `samples`) et 1 h à la minute (`minutes`) ; baisses comptées par le cron dans `var/state/sante-pi.json` (`Service/PowerEvents` : une baisse = passage à « sous-tension en ce moment », fenêtre d'une heure, compteur remis à zéro à chaque démarrage du Pi d'après /proc/uptime). Pas de tension en volts sur un Pi 4 (pas d'ADC ; `vcgencmd pmic_read_adc` = Pi 5 seulement).
- **Santé du Pi** (`Service/PiHealth`, `app:cron:sante-pi` chaque minute avec lecture toutes les 2 s, migration 042, Monitoring) : drapeaux `get_throttled` (`/sys/devices/platform/soc/soc:firmware/get_throttled`) quand le noyau les expose, **sinon alarme `in0_lcrit_alarm` du pilote hwmon `rpi_volt`** (cas du Pi sous Raspberry Pi OS trixie : sous-tension des 2 dernières secondes seulement, d'où la lecture continue), température du CPU ; dernière sous-tension gardée dans `var/state/sante-pi.json`, alerte maintenue 24 h ; état `sante_pi` : state_1 sous-tension, state_3 surchauffe (limite de température, bridage sans sous-tension, CPU ≥ 80 °C), state_2 OK, state_4 non disponible (pas un Pi, sans erreur).
- **Espace disque** (`app:cron:disque`, chaque heure à :07, migration 033) : état `disque`, erreur à partir de 85 % (mail, iPhone source `disque`, LED, To Do).
- **Connexion mémorisée** : `remember_me` 30 jours (`always_remember_me`), vérifié : on reste connecté après perte du cookie de session.
- **Dependabot** (`.github/dependabot.yml`) : Composer chaque lundi (dans les contraintes, lockfile seulement, mises à jour mineures groupées), actions GitHub chaque mois ; chaque PR passe la CI.
- **Sauvegarde** : `app:cron:dump` chaque nuit à minuit (zip de la base + `config/` : config.json via `%app.config_file%`, `docker/pi/pi.env` monté en lecture seule par docker-compose.pi.yml, gpio.json ; fichiers absents ignorés, `Backup::configFiles()`), envoyé par mail, zips de plus de 30 jours supprimés de `var/backup` (`Backup::prune`).
- **Purge automatique** : cron `app:cron:purge` chaque nuit à 3 h 15 (migration 027) : températures et journaux de plus de 30 jours (`MeasureRepository::PURGEABLE`).
- **Nourrissage automatique** (page `/nourrissage`, `NourrissageController`, menu « Nourrissage », onglets Programmation / Câblage / Historique) : **deux nourrisseurs** à moteur 12 V (`Feeding::FEEDERS`, colonne `feeder` : 1 = poissons, relais 14 `nourrisseur` GPIO12→32 ; 2 = coraux (nourriture en poudre), relais 15 `nourrisseur_coraux` GPIO14→8, connecteur n° 11 « CORAUX » ; NO, watchdog 3 s, circuit 12 V, `dashboard: false`), même interface côte à côte (panneaux `.feeder-poissons` bleu / `.feeder-coraux` rouge corail), mode nourrissage, « désactiver aujourd'hui » et interrupteur `nourrissage` communs (route `nourrissage_settings` pour le mode nourrissage), durée de portion par nourrisseur (`portion_seconds` / `portion_seconds_coraux`, 1 s par défaut), créneaux des coraux lundi et jeudi 19 h 30 (migration 047, qui retire le rappel « Nourriture coraux » de `WEEKLY_FEEDING`) ; calendrier : créneaux à la même heure réunis (« Repas poissons » + « Coraux »). Tables `feeding_settings` (une ligne : `portion_seconds` 0,5-30 s, défaut 3 ; `skip_date`), `feeding_schedule` (heure, portions 1-10, jours ISO, actif), `feeding_log` (auto / manuel / test / saute ; `ok`). `Service/Feeding` : durée = portions × durée d'une portion (≤ 120 s), créneau traité une seule fois par jour, rattrapé seulement dans les 5 min ; `today()` = créneaux du jour avec statut (fait, à venir, manqué, sauté, désactivé, erreur). Cron `app:cron:nourrissage` (chaque minute, état `nourrissage`). **Accueil** : encart « Nourrissage du jour » avec bouton « Désactiver les nourrisseurs automatiques aujourd'hui » (les deux) (`skip_date` = aujourd'hui : les créneaux restants sont notés « sautés », reprise automatique le lendemain) / « Réactiver ». Macro de ligne de créneau et script partagés avec les pompes doseuses (`dosage/_schedule.html.twig`, `dosage/_schedule_js.html.twig`). Migration 025.
- **LED d'urgence physique supprimée** (2026-11-28, migration 024 : interrupteur et tâche planifiée retirés) : GPIO 12 réutilisé pour le nourrisseur. Remplacée par une **LED d'urgence virtuelle** dans la barre du haut (`_partials/top_nav.html.twig`, fonction Twig `urgency()`, `Service/Urgency`, route `/urgence` en JSON relue toutes les 60 s par `reef-ui.js`) : rouge pulsante si une erreur suivie par les alertes est active (`StateRepository::activeErrors()`, arrêts volontaires exclus), rouge fixe s'il y a des tâches dans la To Do list, verte sinon ; compteur et bulle listant les raisons, clic vers l'accueil.
- **Trop-plein du refuge** (2026-12-03, migration 043) : flotteur `refuge_trop_plein` **GPIO 0 → broche 27** (ID_SD, masse broche 9 ; **`force_eeprom_read=0`** dans config.txt, affiché sous la ligne `gpio=` de la page Câblage), connecteur GX-12 2 broches « REFUGE HAUT » (16e). Cron `app:cron:refuge-trop-plein` (lecture toutes les 4-5 s, double lecture à 1 s, `RefugeTropPleinCommand`) : niveau haut ⇒ relais `pompe_refuge` (prise 4) coupé **puis** état state_1 (alerte critique, To Do), recoupé à chaque passage ; **jamais rallumé automatiquement** (choix : écoulement sans doute bouché) : niveau redescendu ⇒ state_5 (erreur « pompe toujours coupée ») jusqu'à ce que la prise soit rallumée à la main (relais relu ⇒ state_2). state_3 GPIO, state_4 cron, interrupteur `refuge_trop_plein`, tuile sur l'accueil, pastille « auto » sur la prise 4. Testé par `RefugeTropPleinCommandTest`. Plus aucun GPIO libre hors 2 / 3 (I²C réservé).
- **Détecteur de fuite** : contact sec `fuite` GPIO7→26 (masse broche 25), cron `app:cron:fuite` (lecture toutes les 4-5 s), état `fuite` (state_1 = fuite, alerte critique + To Do), interrupteur `fuite`, aucune action automatique sur les pompes. Capteur bailling 2 déplacé GPIO13→GPIO6 (broche 31) pour libérer une broche sûre (tirée à l'état bas au boot) pour une pompe doseuse.
- **Menu « Système »** : une entrée qui regroupe Monitoring système, Log, Test relais, Capteurs et Liste crons en sous-onglets (`_partials/system_tabs.html.twig`, une page par onglet, adresses inchangées).
- **Filtre à rouleau** (page `/filtre-rouleau`, `FiltreRouleauController`, menu « Filtre à rouleau ») : flotteur `filtre_rouleau` GPIO 5 → broche 29 (masse broche 30), moteur 12 V relais 10 `moteur_filtre_rouleau` GPIO 19 → broche 35 (NO, watchdog 3 s, circuit 12 V). Cron `app:cron:filtre-rouleau` (lecture toutes les 5 s) : niveau haut **sans interruption pendant `delai_niveau_filtre_rouleau` s** (0-600, défaut 20, migration 041, début du niveau haut gardé dans `var/state/filtre-niveau-haut` d'un lancement du cron à l'autre) ⇒ avance du papier `temps_moteur_filtre_rouleau` s (1-60, défaut 5, `ConfigRepository::BOUNDS`), attente 30 s, après 3 avances sans retour au niveau normal ⇒ erreur state_1 (mail, iPhone, To Do), plus d'avance jusqu'au niveau normal. États state_2 normal, state_3/4/5 avance 1/2/3, state_6 GPIO, state_7 cron. Logique d'avance dans `Service/FilterRoller` (aussi pour le bouton « Avancer maintenant », journalisé). La page regroupe état, réglages (avance auto = interrupteur `filtre_rouleau`, durée, sens du flotteur ; retirés de la page Configuration : `ELSEWHERE_STATUSES` / `ELSEWHERE_VALUES`) et historique (`filter_advance`) ; fonctionnement expliqué dans DOCUMENTATION.md. Modèle 3D (three.js, `.glb`) retiré le 2026-12-30, dans l'historique git au commit `9001531` ; état, rouleau (`.roller-grid`) et réglages (`.roller-settings`) dans un seul bloc.
- **Sécurité chauffage** (`Command/Cron/HeaterSafety`, appelée par `app:cron:temperature` à chaque mesure valide, toutes les 5 min) : relais `chauffage` coupé si l'eau dépasse `temperature_max` (recoupé à chaque mesure, même rallumé à la main), rallumé sous `temperature_max − 0,5 °C` uniquement s'il avait été coupé par la sécurité (un arrêt manuel n'est jamais annulé), même après une erreur GPIO entre les deux (state_4). Sonde illisible : chauffage inchangé. Interrupteur `securite_chauffage`, état `chauffage` (state_1 coupé = erreur + mail, state_2 OK, state_3 GPIO, state_99 désactivée, la désactivation rend le chauffage), migration 013.
- **Test direct du chauffage et de l'écumeur** (page Relais seulement, l'accueil garde le fonctionnement automatique ; `Service/RelayTest`, routes `relais_essai` / `relais_essai_fin`) : le bouton agit sur le relais, table `timer` type `test_<relais>` (5 min, prolongées à chaque appui) ; pendant ce temps `EcumeurCommand` et `HeaterSafety` ne touchent pas au relais. Fin par bouton ou `app:cron:timer` : état d'avant le test remis.
- **Module 8 relais sur la page Relais** (encart `#module-relais`) : `Relay::board(gpio.json)` (relais `circuit: 12v`, K = n − 7, sortie NO lue dans `Connectors`), route `relais_test` (POST `/relais/{name}/test`, AJAX) : `TimedRelay::run(…, 1 s)` puis état relu, journalisé ; 404 hors du module, 409 si l'appareil est déjà en marche (le test le couperait), 503 service GPIO injoignable. Seul moyen d'actionner les relais 11-15 (`dashboard: false`) hors de leurs pages.
- **Relais** (`Domain/Equipment::RELAYS`) : `Relay::switch()` → service GPIO ; état réel lu auprès du service (page Relais : « état inconnu » si injoignable). 15 relais : prises 1 à 7 sur les rallonges + relais 12 V 8 à 15 (cf. Câblage).
- **Crons** : un seul processus `app:scheduler:work` (conteneur `scheduler`) lance chaque minute les commandes `app:cron:*` dues selon `cron_task.expression` (modifiable sur `/crons`, avec activation, prochaine exécution, dernier résultat et bouton Run). Pas de chevauchement : une tâche encore en cours à son échéance est relancée dès sa fin dans la même minute, sinon sautée. Les commandes qui bouclent (osmolateur, écumeur, mail) s'arrêtent à :57 (`CronTools::untilEndOfMinute`, toujours au moins un passage même lancées après :57 — c'était la cause du test osmolateur instable).
- **Surveillance** : healthchecks Docker sur `web` (page de login), `scheduler` (fichier `var/scheduler.heartbeat` touché à chaque tour de boucle) et `gpio` (ping). Docker ne relance pas un conteneur « unhealthy », donc auto-arrêt : le planificateur réarme `pcntl_alarm(120)` à chaque tour (SIGALRM remis à l'action par défaut, Symfony Console installant sinon un gestionnaire PHP qui n'agit qu'après déblocage) et le service GPIO s'auto-interroge toutes les 30 s (3 échecs ⇒ relais coupés + `os._exit`). `init: true` (tini en PID 1) indispensable : le noyau ignore les signaux par défaut envoyés au PID 1. Vérifié en figeant la BDD (`docker pause myreefpi-db`) : planificateur tué à 120 s (code 142) puis relancé.
- **Page introuvable** : redirigée vers l'accueil (`NotFoundRedirectSubscriber`, sauf AJAX et API).
- **Sécurité** : connexion obligatoire (form_login, utilisateur unique `auth` de config.json, hash bcrypt via `bin/console security:hash-password`), CSRF sur tous les POST (champ `_token` ou en-tête `X-CSRF-TOKEN` ajouté par `$.ajaxSetup`), Twig échappe tout, SQL uniquement via DBAL avec paramètres, noms de tables en liste blanche. `login_throttling` : 5 échecs par utilisateur+IP en 15 min (symfony/rate-limiter, message traduit sur la page de connexion).
- **Notifications iPhone (ntfy)** : Configuration › Notifications, encart « Notifications iPhone » (table `core_config_push`, une ligne : activé, serveur (défaut https://ntfy.sh), sujet secret 8-64 car. (aléatoire proposé), jeton facultatif jamais réaffiché, seuil d'envoi) et encart « Criticité des alertes » (table `core_config_alert_level`, sinon défauts de `Domain/AlertLevels::SOURCES` ; niveaux Critique → priorité ntfy 5, Importante → 4, Info → 3, Aucune ; retour à la normale → priorité 2 ; seuil d'envoi et rapport de 8 h à « Info » par défaut, migration 020). `Mail/PushNotifier` (POST JSON natif, délai 8 s, échec journalisé, jamais propagé), indépendant de l'interrupteur `mail` ; branché sur les mêmes envois que les mails : `AlertMailer` (nouveaux états → source `AlertLevels::sourceForPath()`, relances, rapport de 8 h, anti-spam), `Reminders::notifyOverdue` et rappel de 19 h (`rappels`), `CronTools::reportError` (`systeme`). Bouton « Envoyer une notification de test » (AJAX, criticité au choix, ignore les heures calmes). **Heures calmes** (migration 032, 22:00 → 08:00 par défaut, activées) : seules les alertes critiques gardent leur priorité, les autres partent en priorité 2 (sans son, `PushNotifier::QUIET_PRIORITY`). Migration 019. Côté iPhone : appli ntfy abonnée au sujet, notifications urgentes (Time Sensitive) activées pour les alertes critiques.
- **Web app installable (iPhone)** : Safari › Partager › Sur l'écran d'accueil ⇒ icône poisson-clown, plein écran (`display: standalone`). Manifeste servi par `PageController::manifest()` (`/manifest.webmanifest`, public dans security.yaml car Safari le lit sans la session ; `start_url` / `scope` suivent le préfixe `/aqua`), icônes `public/build/img/app/` (180, 192, 512, 512 « maskable », générées depuis `clownfish.svg` sur fond océan), balises iOS dans `_partials/head_assets.html.twig`. Pas de service worker (inutile en HTTP sur le réseau local). Accès hors de chez soi : Tailscale à la mise en production.
- **Home Assistant / Google Home** (« Ok Google, état aquarium ») : route publique en lecture seule `GET /api/etat` (`ApiController`, `PUBLIC_ACCESS` dans security.yaml), protégée par un jeton secret (table `core_config_api`, `ApiTokenRepository`, en-tête `Authorization: Bearer …` **uniquement** depuis le 2026-12-18 : un `?token=` finirait dans les logs d'Apache) ; renvoie `Service/Urgency::report()` : niveau, erreurs, tâches, température de l'eau et **phrase à lire** (`Urgency::speech()`, erreurs GPIO résumées, 5 tâches lues au plus). Apache doit transmettre l'en-tête : `SetEnvIf Authorization … HTTP_AUTHORIZATION` dans `myreefpi.conf` et `myreefpi-ssl.conf`. Encart « Home Assistant · Google Home » dans Configuration › Notifications : adresse, jeton (bouton « Nouveau jeton »), YAML prêt à copier (`ConfigurationController::homeAssistantYaml()` : capteur REST `sensor.aquarium_etat`, `script aquarium:` → `script.etat_aquarium` avec `tts.speak` via `tts.home_assistant_cloud`, et **surveillance extérieure** `automation aquarium:` : notification si le Pi ne répond plus pendant 5 min, puis à son retour ; clés nommées compatibles avec des `!include` existants), étapes (exposer le script à Google via Home Assistant Cloud, routine Google Home). Migration 026.
- **Pont MQTT vers Home Assistant** (2026-12-16, migration 048, demande de l'utilisateur : « ok google allume/éteins pompe de remontée ») : conteneur `mqtt` (local et Pi) = `app:mqtt:bridge` (`MqttBridgeCommand` : `php-mqtt/client` 2.3, connexion MQTT 3.1.1, dernière volonté `aqua/status` offline, découverte `homeassistant/<type>/aqua/<clé>/config` retenue et republiée quand Home Assistant publie `homeassistant/status` online, états retenus toutes les 30 s (changés seulement, tout toutes les 5 min) et juste après une commande, réglages relus toutes les 30 s ⇒ reconnexion, chien de garde `pcntl_alarm(420)`, battement `var/mqtt.heartbeat` pour le healthcheck, état `var/state/mqtt.json` affiché sur la page). Logique sans réseau dans `Mqtt/MqttBridge` (`handle(topic, payload)` → mêmes services que l'interface + journal « Home Assistant : … » ; `states()`), entités dans `Domain/HomeAssistantMqtt` (appareil « Aquarium » ; `SWITCHES` = prises 1-7 + `refuge_eclairage`, **jamais un relais à watchdog** (testé) ; `BUTTONS` nourrir_poissons / nourrir_coraux / changer_filtre / amorcer_pompes ; `SENSORS` températures, état (+ attributs erreurs / tâches / phrase), erreurs, tâches ; binary_sensor `probleme` ; `default_entity_id` au lieu d'`object_id` déprécié ; `phrases()` = encart « Commandes vocales »). Réglages : table `core_config_mqtt` (`MqttConfigRepository` : activé, broker, port, identifiant, mot de passe jamais réaffiché, portions des boutons « Nourrir »), encarts « MQTT · Home Assistant » et « Commandes vocales » de Configuration › Notifications (`#mqtt`, `#commandes-vocales`). Home Assistant de l'utilisateur : Mosquitto (module `core_mosquitto`) et intégration MQTT déjà en place, HA en 192.168.1.133. Google voit les boutons comme des **scènes** (« active … ») : phrases naturelles par routines Google Home (faites par l'utilisateur dans l'appli). En local : broker de test `mosquitto` (eclipse-mosquitto:2, sans mot de passe, port 1883). Tests `MqttBridgeTest`, `HomeAssistantMqttTest`.
- **Mails** : seuls partent les alertes (changements d'état, relances), le rappel de 19 h, le rapport de 8 h et le mail de test ; les confirmations d'enregistrement de l'interface (réglages, interrupteurs, changement d'eau, pauses, analyses) vont seulement dans le journal (`log`), sinon une session de réglages déclenchait l'anti-spam. `Notifier::send()` respecte l'interrupteur `mail` (sinon seulement `log_mail`). SMTP réglé sur la page Configuration (panneau « Notifications mail », table `core_config_mail`, une ligne id 1, migration 011 ; `MailSettings` + `MailConfigRepository`) : serveur, port, chiffrement (STARTTLS = `require_tls`, SSL = `smtps`, aucun = `auto_tls=false`), identifiant, mot de passe (jamais réaffiché, vide = conservé), expéditeur, destinataires séparés par des virgules. Tant que le serveur n'y est pas renseigné : `mailer_dsn` de config.json (DSN repris tel quel) ou bloc `gmail`. Bouton « Envoyer un mail de test » (AJAX `configuration_mail_test`, valeurs du formulaire même non enregistrées, ignore l'interrupteur `mail`, délai 15 s, erreur SMTP affichée). Anti-spam : plus de 10 mails en 2 min ⇒ interrupteur `mail` coupé. Interrupteurs `mail` et `cron_rappel` (rappel de 19 h) activés par défaut (migration 018).

## Thème graphique « Récif »
- **Mode sombre** : `html[data-theme=dark]` posé avant l'affichage (`head_assets.html.twig`), bouton `#reef-theme` dans la barre du haut : Auto (réglage de l'appareil) → Sombre → Clair, mémorisé (`localStorage aqua-theme`) ; styles en fin de `reef.scss` (surfaces, champs, tableaux, onglets, textes $ink / $ocean éclaircis) ; graphiques recolorés au rendu (`reef-charts.js`, page rechargée si le thème change). Nouveau composant à fond clair ⇒ l'ajouter au bloc sombre.
- **Pompes doseuses : couleurs Balling** (étiquettes Zoanthus) par numéro de pompe : 1 Zoa Calcium fuchsia `#E23D7B`, 2 Zoa Bicarbo jaune `#E9D43A`, 3 Zoa Mineral turquoise `#2FAFBA` (`.pump-c1|2|3`, variable `--pump` : panneaux, schéma de câblage, historique).
- **Front sans jQuery** (v4.1.0, 2026-11-28) : CSS = `vendor/font-awesome.min.css` (Font Awesome 4.6.3) + `base.min.css` (`assets/src/scss/base.scss` : seules les règles Bootstrap 3.3 / Gentelella utilisées, 72 Ko au lieu de ~240 Ko) + `reef.min.css` (thème, chargé en dernier), via `templates/_partials/head_assets.html.twig`. JS = `public/build/js/app.js` (remplace jQuery 2.2, Bootstrap JS, Switchery, DataTables, moment et le script Gentelella, ~460 Ko) : `Aqua.post(url, données)` (fetch avec l'en-tête `X-CSRF-TOKEN` lu dans `<meta name="csrf-token">`), `Aqua.showTab()`, onglets `.nav-tabs a[data-toggle=tab]` mémorisés dans l'URL (page gardée en haut), interrupteurs `input.js-switch` en CSS seule (enregistrés en AJAX dans `#actions-rapides` et `.status-form`), barres `data-transitiongoal`, bouton `.btn-run` (`data-url`), menu réduit, horloge, messages flash, tableaux `table[data-table]` (recherche, tri, pagination ; `data-order="0,desc"`). Les scripts de page s'écrivent en JS natif (pas de `$`). Classe ajoutée dans un gabarit qui existait dans Bootstrap 3 mais n'était pas utilisée : la règle a pu être élaguée de `base.scss`, l'écrire dans `reef.scss`.
- Palette : abysse `#031D33`, océan `#0B5C80`, lagon `#0096C7`, aqua `#48CAE4`, corail `#FF6F61`, anémone `#F77F00`, sable `#F6E7CB`, algue `#2A9D8F`. Polices Google : Fredoka (titres), Nunito (texte).
- Illustrations SVG maison dans `public/build/img/` : `clownfish.svg` (poisson-clown), `bluetang.svg` (chirurgien bleu), `yellowtang.svg` (chirurgien jaune, *Zebrasoma flavescens*), `chelmon.svg` (*Chelmon rostratus*), `lysmata.svg` (crevette *Lysmata debelius*, marche sur le sable), `reef-bottom.svg` (barrière de corail), `sidebar-coral.svg`. Décor animé : `templates/_partials/reef_decor.html.twig`, désactivé si `prefers-reduced-motion`. Poissons orientés vers la droite dans les SVG ; classe `.reverse` = nage vers la gauche (retournement via la propriété CSS `scale`, cumulable avec l'animation `transform`).
- Barre du haut (`_partials/top_nav.html.twig`) : horloge en pastille (date en toutes lettres, heure, secondes), soleil le jour / lune la nuit (plage d’éclairage du refuge), mise à jour par `app.js`. La barre `.nav_menu` (fixe, 55 px) est ancrée entre le menu latéral et le bord droit.
- Menu latéral réduit (☰, préférence mémorisée en `localStorage` `aqua-nav`) : pastilles d'icônes + libellé court sous l'icône (`short` dans `_partials/menu.html.twig`) + bulle avec le libellé complet au survol.
- Poisson-clown redessiné (*Amphiprion ocellaris* : queue arrondie, nageoires bordées de noir, bande médiane en pointe vers l'avant).
- Graphiques : **Chart.js 4.6.4 + chartjs-plugin-annotation 3.1.0** (servis localement, `public/build/js/vendor/`), rendu par `public/build/js/reef-charts.js` à partir de `App\Service\ChartBuilder` (limites min/idéal/vigilance/max par graphique dans `Service/Charts.php` et `WaterParams::PARAMS`). Zone de confort verte, seuils étiquetés, points/segments hors limites en corail (au-dessus) ou bleu foncé (en dessous), pastille « N valeurs hors limites », axe élargi automatiquement (pas arrondi, jamais négatif pour des grandeurs positives), courbes monotones, année affichée si la période dépasse 10 mois, changements d'eau en traits verticaux sur les 7 graphiques de l'analyse (un repère par jour, à l'heure réelle, depuis la 1re mesure affichée ; un changement postérieur à la dernière analyse prolonge l'axe X). Morris.js n'est plus utilisé.
- Loader : aquarium avec poisson-clown qui nage (`.loading-mask` / `.reef-loader` dans `base.html.twig`), affiché par `showLoader()` (AJAX des interrupteurs) et par `reef-ui.js` à l'envoi de tout formulaire POST (attribut `data-no-loader` pour l'éviter).
- Bulle d'aide : `{{ include('_partials/info.html.twig', {text: …, title: …}) }}` (icône « i », bulle océan avec poisson-clown et bulles au survol/focus). Icône placée à droite du champ (`.input-with-info`) ou de l'interrupteur (`.switch-with-info`). Textes des réglages et interrupteurs : colonne `description` de `core_config_value` / `core_config_status` (migration 006).
- **Page Configuration en 4 sous-onglets** (`ConfigurationController::TABS`, onglet mémorisé dans l'URL `#interrupteurs|reglages|entretien|notifications`, retour sur l'onglet après enregistrement via le champ `_tab`) : Interrupteurs (sections par `groupe` de `core_config_status` : surveillance, actions immédiates ; « Activer l'osmolateur » (Actions rapides) et « Écumeur en marche » (prise n° 6) seulement sur l'accueil : `ELSEWHERE_STATUSES`), Réglages (température, éclairage du refuge — avec ses interrupteurs « Allumage automatique (plage horaire) », activé par défaut (migration 015, désactivé = refuge toujours éteint), et « Allumer maintenant » —, osmolateur, durées de pause), Entretien (rappels, nettoyages, températures, sondes, purge), Notifications (mails et contrôle des crons, relance, SMTP). Répartition dans `VALUE_SECTIONS` (4e élément = interrupteurs liés, affichés dans la section et retirés des sections d'interrupteurs) / `STATUS_SECTIONS` (un réglage ou groupe inconnu va dans « Autres »), testée par `ConfigurationSectionsTest`. Un formulaire par section (une section seule sur sa ligne prend toute la largeur) ; interrupteurs enregistrés en AJAX (`.status-form`, `names[]` : seuls ceux de la section sont mis à jour).
- Mise en page : à partir de 768 px, chaque `.row` du contenu passe en flex : les blocs côte à côte ont la même hauteur (le `.x_panel` remplit sa colonne). Une colonne = un panneau.
- Tuiles d'état : vert algue = OK, corail pulsant = erreur, orange « PAUSE jusqu'à HH:MM » = pause minutée (state_97, écumeur / osmolateur), gris « ARRÊTÉ » = arrêt volontaire (osmolateur / écumeur dont l'interrupteur des Actions rapides (« Activer l'osmolateur ») ou de la prise n° 6 (« Écumeur en marche ») est coupé : état `error` + `exclude_check`, exclu des alertes ; `DashboardController::STOP_SWITCHES`). Lignes équilibrées sur grand écran (5 tuiles au plus par ligne, nombre par ligne passé en `--per-row` par le gabarit : 8 contrôles = 2 × 4). Couleurs des graphiques : palette `C` de `public/build/js/reef-charts.js`.

## Environnement local (Docker)

Toutes les commandes passent par le **Makefile** (`make` ou `make help` affiche la liste) :

```bash
make up                   # construire et démarrer (web + scheduler + gpio + db + phpmyadmin + mailpit)
make down                 # arrêter
make reset                # ⚠ supprimer la BDD locale, réimporter le dump et appliquer les migrations
make restart | ps | shell # redémarrer web + scheduler / état / shell dans myreefpi-web
make logs | logs-web      # suivre le planificateur / Apache
make migrate              # appliquer les migrations SQL
make cron n=osmolateur    # lancer un cron à la main (ou bouton Run sur /crons) ; make crons = liste
make gpio                 # état des relais et capteurs ; make gpio a="on refuge_eclairage" ; make logs-gpio ; make logs-mqtt (pont MQTT)
make console c="debug:router"   # n'importe quelle commande Symfony ; make cc = vider le cache
make composer c="require foo/bar"
make test                 # tests unitaires PHP + Python (make test-php / test-python)
make stan                 # PHPStan niveau 8 (phpstan.dist.neon) ; make lint = Twig + YAML + conteneur
make e2e                  # test de bout en bout (tests/E2E/smoke.py) puis suppression des mesures qu'il a créées
make e2e-ci               # e2e dans un environnement neuf comme la CI (docker-compose.ci.yml, port 8090, base docker/ci/initdb), puis tout supprimé
make css | css-watch      # compiler le SCSS (assets/src/scss → public/build/css) / recompiler à chaque modification
make db | pma | mail      # client MariaDB / phpMyAdmin / Mailpit
make pi-up | pi-down | pi-logs | pi-migrate | pi-shell | pi-gpio   # sur le Raspberry (docker-compose.pi.yml)
make deploy [PI=pi@… PI_DIR=aqua]   # depuis le Mac : contrôles (scripts/tools/check_deploy.py : config.txt du Pi = ligne gpio= + force_eeprom_read=0 attendues, sinon refus ; brochage changé ⇒ liste + « oui » à taper ; SKIP_DEPLOY_CHECKS=1 pour passer outre) puis SSH + make pi-deploy (git pull, build, arrêt du planificateur, attente des healthchecks, migrations, status:sync, puis démarrage du planificateur une seule fois) ; refusé s'il y a des modifications locales sur le Pi
```

Équivalents bruts : `docker compose up -d --build`, `docker compose down [-v]`, `docker exec myreefpi-web php bin/console …`, `docker compose run --rm assets [--watch]`.

- App : **https://myreefpi.app.local/** ou http://localhost:8080/ (**admin / admin**) · phpMyAdmin : http://localhost:8081 · Mailpit : http://localhost:8025 · MariaDB 11.8 : `localhost:3307` (root/root, base `myreefpi`).
- Image `docker/php/Dockerfile`, cible `dev` (contexte = racine du dépôt) : PHP 8.5 + Apache (`docker/php/myreefpi.conf` : `Alias /aqua` et `Alias /` → `public/`), pdo_mysql, zip, pcntl, client MariaDB, Python 3.13 (service GPIO, sans dépendance), faux `RPi.GPIO` (`docker/python/RPi/GPIO.py`, monté dans le conteneur `gpio` : entrées dans `docker/gpio/<pin>` — défaut 1, sauf 23 « trop haut » à 0 —, sorties tracées dans `var/log/gpio-fake.log`). Simuler un capteur : `echo 0 > docker/gpio/24` ; voir l'état : `make gpio`.
- HTTPS local : le Traefik partagé de la machine (`~/Workspaces/OUTILS/TRAEFIKV2`, réseau Docker externe `traefik`, ports 80/443) relaie le TLS de `myreefpi.app.local` **sans le déchiffrer** (routeur TCP `HostSNI` + `tls.passthrough`, labels du service `web`) ; Apache le termine (`docker/php/myreefpi-ssl.conf`, `mod_ssl` dans la cible dev) avec le certificat mkcert `docker/certs/myreefpi.app.local*.pem` (ignoré par git, `make certs` pour le régénérer). Aucune modification de la config Traefik partagée. Sur ce vhost l'appli est servie **à la racine** (`DocumentRoot public/`, `/aqua/...` redirigé en 301) ; en HTTP (port 8080, Pi) elle est aussi à la racine depuis le 2026-12-16 (`myreefpi.conf` : `Alias /` après `Alias /aqua`, plus de redirection), et `/aqua/…` reste servi sans redirection (anciens liens, icône iPhone, capteur Home Assistant). Aucun chemin `/aqua` en dur : Symfony déduit le préfixe. `myreefpi.conf` est copié dans l'image : `make up` après modification. `/etc/hosts` : `127.0.0.1 myreefpi.app.local` + `::1 myreefpi.app.local` (la ligne IPv6 évite le délai de résolution mDNS des `.local` sur macOS). Le port 8080 reste disponible.
- Le dépôt est monté dans les conteneurs ; `docker/config.docker.json` est monté par-dessus `config.json` (BDD `db`, Mailpit, sondes factices `docker/sensors/w1_slave_*`, utilisateur admin/admin).
- `docker/db/01-dump.sql` (ignoré par git) : dump importé au premier démarrage, puis `app:db:migrate`.
- Compilation CSS : service `assets` (profil `tools`, `node:24-alpine`, `docker/assets/build-css.sh`) = Dart Sass + Autoprefixer (`.browserslistrc` : `last 2 versions, > 5%`). Remplace l'ancienne chaîne gulp 3 / Ruby Sass. `vendor/font-awesome.min.css` est figé.
- Test de bout en bout : `tests/E2E/smoke.py` (Python 3 sur l'hôte, sans dépendance : login, toutes les pages, tous les formulaires, AJAX, CSRF, XSS). Il enregistre des mesures factices (valeurs 1, changements d'eau de 12 L) : toujours le lancer via `make e2e`, qui les supprime ensuite. Il renvoie les interrupteurs tels qu'affichés sur la page Configuration. ⚠ Il soumet tous les formulaires, donc bascule chaque prise (éteinte puis rallumée) : ne jamais le lancer contre le Pi avec du matériel branché.
- **e2e en CI** : `docker-compose.ci.yml` (projet `myreefpi-ci`, web sur 8090, faux GPIO, Mailpit, `var/` dans un volume à part) ; base créée par `docker/ci/initdb/` (structure sans données + réglages non sensibles + lignes vides des tables secrètes ; procédure de régénération dans `docker/ci/README.md`, **jamais** d'export de `core_config_push`, `core_config_api`, `core_config_mail`, mesures ou journaux). Après une migration, la CI l'applique d'elle-même (`app:db:migrate`).

## Production cible : Docker sur le Raspberry

- **Watchdog matériel du Pi (à configurer à la mise en production, priorité haute)** : si le Pi se fige (noyau, carte SD), les GPIO gardent leur état et un relais NO (pompe osmolateur, pompes doseuses, nourrisseur, moteur du filtre) resterait collé ; le watchdog redémarre le Pi et les relais retombent au repos. `/boot/firmware/config.txt` : `dtparam=watchdog=on` ; `/etc/systemd/system.conf` : `RuntimeWatchdogSec=14s` (le BCM2835 plafonne à ~15 s) et `RebootWatchdogSec=2min` ; vérifier avec `wdctl` et `dmesg | grep -i watchdog`.
- **Accès à distance : Tailscale** (en place le 2026-11-29) : installé **sur l'hôte** du Pi (dépôt apt officiel `pkgs.tailscale.com/stable/debian trixie`, pas de conteneur), nom `myreefpi` (ex-`reef-pi`, renommé le 2026-12-18 : `tailscale set --hostname`, puis `tailscale serve reset` + `serve --bg 80` pour le certificat du nouveau nom), tailnet de l'utilisateur (MagicDNS + certificats HTTPS activés), **`tailscale serve --bg 80`** ⇒ **https://myreefpi.tailb43714.ts.net/** (tailnet seulement, aucun port ouvert sur la box, certificat valide) ; iPhone dans le tailnet (appli Tailscale), web app à installer depuis cette adresse. Derrière ce proxy : Symfony `trusted_proxies` 127.0.0.1 / ::1 / 172.16.0.0/12 (les requêtes de `tailscale serve` arrivent par la passerelle Docker, celles du LAN gardent leur IP 192.168.x et ne sont pas crues) avec `X-Forwarded-Proto|Host|For` (redirections de Symfony en https). Appli à la racine (plus de redirection `/` → `/aqua/`). Home Assistant (autre machine du LAN) lit `http://192.168.1.16/api/etat` depuis le 2026-12-16 (`/aqua/api/etat` toujours servi).
- **À la mise en production, rappeler à l'utilisateur de faire avec lui** : la config des notifications iPhone (ntfy) et la config **Home Assistant / Google Home** (« état aquarium » : YAML de Configuration › Notifications avec l'adresse du Pi, enceinte, exposition du script à Google, routine), plus les calibrages (pompes doseuses, portion du nourrisseur, sens des flotteurs).

- Décision (2026-11-02) : l'appli tournera **dans Docker sur le Pi** (Raspberry Pi OS **64 bits** sur une carte SD neuve ; l'image MariaDB n'existe pas en 32 bits).
- `docker-compose.pi.yml` : `web` (port 80, http://<pi>/, ancien http://<pi>/aqua/ toujours servi), `scheduler`, `gpio`, `db` (MariaDB 11.8), `phpmyadmin` (**127.0.0.1:8081** seulement depuis le 2026-12-18 : `ssh -L 8081:localhost:8081 pi@192.168.1.16`). Image `prod` construite sur le Pi (arm64) : code copié, `composer install --no-dev`, OPcache, **rpi-lgpio** (bibliothèque `lg` 0.2.2 compilée). Seul le conteneur `gpio` a `devices: /dev/gpiochip0` (l'entrypoint ajoute www-data au groupe du périphérique ; service lancé sous www-data). La connexion BDD est `lazy` (le préchauffage du cache au build n'a pas besoin de config.json). `/sys` (sondes 1-Wire, CPU) est lisible dans le conteneur. Image testée en build arm64 sur le Mac.
- Fichiers à créer sur le Pi : `config.json` (host `db`, `auth`), `docker/pi/pi.env` (cf. `pi.env.sample` : APP_SECRET, MARIADB_ROOT_PASSWORD), dump dans `docker/db/`.
- `RPi.GPIO` ne gère plus la détection de fronts sur les noyaux ≥ 6.6 → `rpi-lgpio` (même API).

## Raspberry de production (déployé le 2026-11-29)

- Pi 4 Model B, carte SD neuve, **Raspberry Pi OS 64 bits (Debian 13 « trixie », version bureau)**, nom `myreefpi` (ex-`reef-pi`, `hostnamectl` + /etc/hosts le 2026-12-18), Wi-Fi « Bbox-alex », **IP fixe 192.168.1.16** (NetworkManager, connexion `netplan-wlan0-Bbox-alex`, passerelle 192.168.1.254). SSH `pi@192.168.1.16` par clé (`~/.ssh/id_ed25519` du Mac) ; `sudo` demande le mot de passe de `pi`.
- Docker 26 + Compose 2.26 (paquets Debian `docker.io`, `docker-compose`, `docker-buildx`), `pi` dans le groupe `docker`. Appli dans `~/myreefpi` (clone HTTPS du dépôt public), `config.json` et `docker/pi/pi.env` générés sur le Pi (secrets aléatoires, jamais copiés ailleurs) ; identifiant web `admin` (mot de passe donné à l'utilisateur, hash bcrypt dans `config.json`). Base = copie de la base locale du Mac (relevés factices, journaux, essais de pompes / nourrisseur et calibrages faits sans matériel supprimés).
- `/boot/firmware/config.txt` (bloc « # --- AQUA », originaux `*.avant-aqua`) : `dtparam=watchdog=on`, ligne `gpio=…=op,dl`, `enable_uart=0`, `dtparam=spi=off`, `dtoverlay=w1-gpio` ; `console=serial0` retiré de `cmdline.txt` ; watchdog systemd `/etc/systemd/system.conf.d/aqua-watchdog.conf` (14 s / 2 min, vérifié par `wdctl`).
- Docker sur ce Pi : le conteneur `gpio` a `security_opt: systempaths=unconfined` (rpi-lgpio lit `/proc/device-tree`, masqué par défaut) ; son healthcheck est un ping TCP sans importer le service (importer `RPi.GPIO` en root laissait un tube `/tmp/.lgd-nfy*` à root ⇒ service www-data en boucle de redémarrage) ; healthcheck web en PHP (pas de curl dans l'image prod). Au démarrage du Pi, le planificateur redémarre quelques fois tant que MariaDB n'est pas prête (normal, il repart seul). **`TZ: Europe/Paris` obligatoire sur `db`** (comme en local et en CI) : en UTC, les dates écrites par `NOW()` paraissaient vieilles d'une heure ⇒ contrôles des crons en erreur et relances en boucle (12 114 en 45 min le 2026-11-29, corrigé).
- Santé du Pi : `get_throttled` absent de /sys sur ce noyau ⇒ alarme `rpi_volt` (hwmon).
- **Journal système persistant** depuis le 2026-12-20 (`/etc/systemd/journald.conf.d/myreefpi.conf` : `Storage=persistent`, `SystemMaxUse=50M`, dossier `/var/log/journal`) : après un redémarrage inattendu, `sudo journalctl -b -1 -n 50` (fin du démarrage précédent : watchdog, plantage, ou arrêt net = coupure d'alimentation) ; `journalctl --list-boots`. Pas d'horloge RTC : les premières lignes d'un démarrage portent l'heure de fake-hwclock.
- **Affectation des sondes DS18B20** (2026-12-11) : table `core_config_probe` (`role` eau|air PK, `serial` unique, migration 045), `TemperatureProbeRepository`, carte « Sondes de température » de Configuration › Entretien (sondes détectées `28-*` dans `w1_devices_dir` de config.json, défaut `/sys/bus/w1/devices`, + affectées absentes ; choix Eau / Air / Non utilisée, refus de 2 sondes sur le même rôle, bouton Relire `configuration_probe_read`). `SensorReader::waterFile()/airFile()` prennent la sonde affectée, sinon `file_temperature_eau/_air` de config.json (repli aussi si la base est indisponible). Docker : 2 sondes factices `docker/sensors/devices/28-0000000000e1|a2`.
- Aucune sonde 1-Wire branchée au déploiement (`w1_bus_master1` seul) ; identifiants des sondes repris de l'ancien Pi (`28-011921136350` eau, `28-3c01b5569f5b` air).

## Ancien Raspberry (ancienne appli, remplacé le 2026-11-29)

- Pi 4 Model B, Raspbian 10 Buster **32 bits**, Wi-Fi uniquement, ex-IP fixe `192.168.1.16` (dhcpcd) ; le 2026-11-29 il était en DHCP 192.168.1.133 avec SSH et Apache fermés (mise à jour Bullseye inachevée). SSH `pi@192.168.1.16` par clé (`~/.ssh/id_ed25519`), `sudo` sans mot de passe. L'IP `.18` de `raspberry.txt` est obsolète.
- Ancienne appli PHP 7.4 dans `/home/pi/Desktop/www/aqua` (vhost `AllowOverride All`), crons dans la crontab **root** (suspendus le 2026-11-02, lignes préfixées `#PAUSE-UPGRADE#`). L'appli du Pi ne pilote pas un aquarium réel actuellement.
- 2026-11-02 : mise à jour sur place Buster → Bullseye lancée (`/root/dist-upgrade.sh`, log `/root/upgrade-bullseye.log`, miroir `ftp.halifax.rwth-aachen.de`). **Ne pas poursuivre** vers Bookworm/Trixie : la cible est une carte SD neuve 64 bits + Docker.
- Sauvegardes du Pi (BDD complète, /etc, projet, crontab, config.txt) : `/Users/alex/Workspaces/AQUA/backup-pi-20261102/`.
- Sécurité appliquée sur l'ancien Pi : `.htaccess` (seul `web/` public), phpMyAdmin derrière une auth HTTP Basic (`/etc/apache2/conf-available/phpmyadmin-restrict.conf`, utilisateur `admin`), mot de passe root MariaDB changé (stocké uniquement dans `config.json` du Pi).
- Sondes 1-Wire : aucun capteur `28-*` détecté sur le Pi au 2026-11-02 (débranché ou HS).
- ⚠️ `raspberry.txt` et `config.json` contiennent des mots de passe : ne jamais les recopier dans le dépôt ni ici. Le mot de passe Gmail `raspberrypi.recifal` a été exposé : **à changer**.

## Vocabulaire
- **Refuge** (ex-« réacteur », renommé le 2026-11-02, migration 009) : nettoyage (`data_clean_refuge`, `check_clean_refuge`), éclairage en plage horaire (`refuge_eclairage`, `eclairage_refuge_debut|fin`, commande `app:cron:refuge-eclairage`, relais 9 GPIO 21, circuit 12 V). Ne plus utiliser « réacteur » pour ces fonctions.

## Fonctionnalités supprimées (2026-11-02, migrations dans `migrations/`)
- Débit du réacteur (capteur, `reacteur.py`, table `data_reacteur`, seuil, pause réacteur, contrôle `controle_reacteur`).
- Ventilateurs du réacteur la nuit (`reacteur_ventilateur`) — l’éclairage (devenu celui du refuge) est conservé.
- Cycles d'éclairage du réacteur (1 h allumé / 10 min de pause) : remplacés par une plage horaire simple, réglages `eclairage_refuge_debut` / `eclairage_refuge_fin` (type `time`, défaut 22:30 → 10:00, peut passer minuit). L'horloge jour/nuit de la barre du haut suit cette plage (`lighting_period()` Twig + `data-start`/`data-end`).
- Page Budget (`/budget`, table `data_depense`).
- Relais ventilateur aquarium (pilotage selon la température, `config_temperature_declenchement`, `force_turn_off_ventilateur`).
- Paramètres obsolètes : `timer_reacteur`, `log_in_files`.

## Conventions
- **Jamais de mot de passe, jeton ou clé en clair dans le dépôt** (il est public) : ni code, ni documentation, ni journal ci-dessous, ni message de commit,
  même en citant une demande de l'utilisateur (demande du 2026-12-30). Relire le diff avant chaque commit.
- Code et messages en français. PSR-4 `App\`, services autowirés, contrôleurs à attributs `#[Route]`.
- Toute modification de schéma/données = nouveau fichier `migrations/AAAA_MM_JJ_NNN_description.sql` (`app:db:migrate` resynchronise ensuite les fichiers `var/status`) (ne jamais modifier une migration déjà appliquée). Une requête se termine par `;` **en fin de ligne** (les `;` dans un texte sont autorisés) ; pas de procédures stockées.
- Toute nouvelle commande `app:cron:*` est ajoutée automatiquement à `cron_task` (planifiée chaque minute) au démarrage du planificateur ou à l'ouverture de `/crons` (sinon elle ne tourne pas : après un déploiement, redémarrer le planificateur ou ouvrir `/crons`).
- Ne pas adapter le code au local : passer par `docker/` (config montée, faux GPIO, sondes factices).
- Pied de page : « v4.3.0 - Copyright © 2027 ».
- **DOCUMENTATION.md à jour à chaque évolution** (demande de l'utilisateur ; c'était README.md avant le 2026-12-18) : la partie « Fonctionnalités » explique toutes les fonctionnalités, page par page, pour l'utilisateur ; toute fonctionnalité ajoutée, modifiée ou supprimée y est reportée dans le même changement (avec les commandes `make` nouvelles). **README.md** = vitrine pour présenter le projet (captures, en bref, matériel, architecture) : le compléter seulement pour une fonctionnalité majeure ; captures à refaire comme le 2026-12-18 si l'interface change beaucoup.

## Journal des échanges

- **2027-01-01** — **Nouveaux mails** (demande de l'utilisateur : plus beaux, textes revus, couleur selon le type ; maquette validée) : un mail = un `MailMessage`
  (ton, pictogramme, titre, texte, valeur, lignes, encarts, bouton) passé à `Notifier::send()`, **jamais de HTML écrit dans un cron**. Textes des alertes par
  état dans `AlertTexts::TEXTS` : **nouvel état d'alerte = y ajouter son texte** (sinon texte générique tiré du message). Ton d'une alerte = criticité de
  sa source. Début des alertes dans `var/state/alertes.json` (`AlertClock`, « Depuis », « Durée de l'alerte »). Boutons : adresse retenue à la visite de
  l'utilisateur connecté (`AppAddress`, `var/state/adresse.txt`, https gardé de préférence). Images PNG jointes au message (`public/build/img/mail/`).
  `log_mail` garde un résumé (`MailRenderer::summary()`). Messages des états, du journal et de l'iPhone inchangés.
- **2027-01-01** — **Bouton « Actualiser » dans la barre du haut** (`#reef-refresh`, demande de l'utilisateur : impossible de recharger la page dans l'appli
  de l'iPhone) : affiché ≤ 767 px et en `display-mode: standalone`. Le Pi doit répondre (`/urgence`) avant le rechargement, sinon l'appli resterait sur une
  page d'erreur. Place gagnée : poisson sans le nom ≤ 401 px (≤ 449 px avec le bouton des fonctions désactivées), secondes masquées ≤ 429 px.
- **2027-01-01** — **Support du tuyau de l'osmolateur** (`impression-3d/osmolateur/tuyau.scad`, demande de l'utilisateur : accroché à la vitre de 8 mm de la décante,
  tuyau Ø 7) : 18 × 21 × 68, clip ouvert côté eau, sans support. Bout du tuyau à garder au-dessus de l'eau (siphon).
- **2026-12-31** — **Boîtier du capteur de l'écumeur** (`impression-3d/ecumeur/`, demande de l'utilisateur : au plus petit, collé sur l'écumeur, trou de 3 mm
  pour le câble du capteur, embase GX-12 sur le couvercle) : 20 × 20 × 19, collé à plat sur une surface horizontale, câble par un côté, prise sur le dessus,
  couvercle clipsé, sans support. Version refuge (dos collé à la paroi, prise vers le haut, câble de 2 mm par le côté) : la boîte de soudure sans prise
  (`reserve/boite.scad`) est trop petite pour une GX-12. Embase GX-12 : 14,1 mm derrière la collerette (plans Olimex et Nikom). Première version collée au mur (27 de haut) : `git show ba435e7`.
- **2026-12-31** — **Boîte des soudures du flotteur de la réserve** (`impression-3d/reserve/boite.scad`, demande de l'utilisateur : au plus petit, boîte +
  support d'un seul bloc sur la vitre, trous 2 mm et 4 mm, petit couvercle ; un STL pour vitre de 4 mm, un pour 5 mm, un sans pince à coller sur le refuge, fil du capteur par le dessus ou par le côté) : 14 × 20 × 27, couvercle clipsé sur le côté, sans support.
- **2026-12-31** — **Support du flotteur de la réserve d'eau** (`impression-3d/reserve/`, demande de l'utilisateur : équerre avec un trou, collée
  au silicone, arrondis soignés) : 36 × 48 × 38, dos plat rainuré, tablette percée M10 ; une seule pièce, sans support. Première version en coquille Saint-Jacques refusée
  (« plus simple ») : pour une pièce « belle », des arrondis et des congés, pas de décor ajouté.
- **2026-12-30** — **v4.3.0** : toutes les entrées du 2026-12-30 ci-dessous, et celles du 2026-12-28 jusqu'à v4.2.1.
- **2026-12-30** — **Affichage contrôlé en 360 px** (demande de l'utilisateur), toutes les pages et tous les onglets : tableaux de Logs en `m-list` (la colonne
  « Message » des mails était coupée), cartes du module 8 relais à la largeur de l'écran, choix du sens des capteurs raccourci (« Fermé = niveau bas »,
  valeur par défaut écrite dessous), champs « 25 minutes » et nom des pompes doseuses entiers, icône des sondes non affectées (n'existait pas dans Font Awesome 4.6).
  Menu ☰ sur téléphone : par-dessus la page (elle ne rétrécit plus), fermé en touchant à côté, jamais mémorisé ouvert. Thème sombre : petits
  textes éclaircis, utiliser `var(--muted)` et `var(--ok)` (pas `$muted` / `$seaweed`) pour la couleur d'un texte. Encart Home Assistant coupé sur ordinateur.
- **2026-12-30** — **Corrections de fiabilité** (relecture du code, demande de l'utilisateur : « fais les 7 points »), un test pour chacune :
  alerte plus perdue si l'état change pendant l'envoi (`markNotified()` vérifie la valeur et ne touche plus à la date hors erreur : elle mesure la
  durée du remplissage) ; alerte réessayée chaque minute tant que ni le mail ni l'iPhone ne sont partis ; dose inscrite avant de démarrer, donc
  jamais recommencée si elle est interrompue (alerte avec le volume estimé ; pompe jamais partie : rattrapée dans les 5 min) ; durée max. de
  l'osmolateur respectée si l'horloge du Pi recule ; chauffage rallumé après une erreur GPIO pendant la coupure (state_4) ; pause refusée si le
  service GPIO ne répond pas, pompes déjà coupées rallumées (`Relay::cutRunning()`). Mot de passe SSH du Pi retiré de ce fichier.
- **2026-12-30** — **Onglet « Câblage relais » supprimé** (demande de l'utilisateur) : schéma d'un module, étapes de branchement et contrôle de IN
  avant de relier le Pi : `git show 5373748:templates/cablage/_relais.html.twig`. Relais, GPIO et broches : Câblage › Prises, GPIO et Connecteurs.
- **2026-12-30** — **Page Filtre à rouleau** (demande de l'utilisateur) : modèle 3D retiré ; les blocs « Filtre à rouleau » et « État » n'en font plus
  qu'un : état, avance et marche manuelle à gauche, rouleau de papier et calibrage à droite (l'un sous l'autre sur mobile).
  Fichiers 3D supprimés (modèle, image de secours, script, three.js ; `scripts/tools/3mf_to_glb.py` gardé), capture du README refaite.
  Puis réglages ajoutés au même bloc et bloc « Fonctionnement » déplacé dans DOCUMENTATION.md.
- **2026-12-28** — **Une seule notification par déploiement** (demande de l'utilisateur) : `make pi-deploy` démarrait le planificateur deux fois
  (avec les autres services, puis après les migrations), d'où deux notifications si une alerte était en cours. Il est maintenant arrêté pendant la
  mise à jour et démarré une seule fois à la fin ; un `trap` le relance même si une étape échoue ou si la connexion SSH coupe.
- **2026-12-28** — **Une seule notification au démarrage** (demande de l'utilisateur ; le démarrage de 14:56 avait envoyé 19 mails et coupé
  l'interrupteur `mail` par l'anti-spam) : `Service/StartupHold` (`var/state/mise-en-route.json`, ouvert par le planificateur au démarrage, un
  redémarrage détecté ou une erreur GPIO) retient les alertes ; `Mail/StartupReport` envoie « tout est en route » quand le service GPIO répond et
  que chaque tâche est repassée, sinon la liste des problèmes après 5 min (3 min pour une simple panne du service GPIO, 10 min au plus). Fuite,
  débordement, eau trop chaude et erreurs de niveau / durée de l'osmolateur partent tout de suite. Testé par `StartupReportTest`.
- **2026-12-28** — **Alerte restée bloquée après un déploiement** (trop-plein du refuge, « erreur GPIO » de 16:32) : `StateRepository::set()` vide
  maintenant le cache `var/state/<état>-*` avant d'écrire en base ; un arrêt entre les deux laissait l'ancien cache et l'état n'était plus corrigé.
- **2026-12-28** — **Menu** (demandes de l'utilisateur) : picto maison du filtre à rouleau (`img/filtre-rouleau-icone.svg`, classe `fa-filtre-rouleau`,
  masque CSS) et Configuration placée au-dessus de Système.
- **2026-12-28** — **Mises à jour** (demande de l'utilisateur) : Symfony 7.4.27, Twig 3.32.1 (CVE-2026-156287), php-mqtt 2.5.1, PHPUnit 13, PHPStan 2.4.1,
  Chart.js 4.6.4, three.js 0.188, Sass 2.3, Autoprefixer 10.7.1, postcss-cli 12, Node 24, actions de la CI. Gardés : Symfony 7.4 (LTS), PHP 8.5,
  MariaDB 11.8 (LTS).
- **2026-12-28** — Onglet **« Interrupteurs » de Configuration renommé « Fonctions »** (comme « Fonctions désactivées » de la barre du haut), demande de l'utilisateur ; ancre `#interrupteurs` gardée.
- **2026-12-28** — **v4.2.1** : toutes les entrées ci-dessous jusqu'à v4.2.0.
- **2026-12-28** — **« Vider les logs » sur chaque bloc de la page Logs** (`logs_clear` : toute la table `log`, `log_mail` ou des changements d'eau, avec confirmation), demande de l'utilisateur. Avances du filtre à rouleau désormais dans leur table `filter_advance` (migration 051, reprise du journal, gardées 400 jours) : vider le journal ne les efface plus.
- **2026-12-28** — **Prise 3 non attribuée** (ex-pompe de brassage 3 ; relais `brassage_3` GPIO 27 toujours câblé et pilotable, `free` dans `Equipment::RELAYS`, retiré des pauses brassage et nourrissage) et **prises 8 / 9 échangées** : 8 = éclairage décante, 9 = éclairage aquarium (demande de l'utilisateur ; remplace les mentions plus anciennes).
- **2026-12-28** — **« Détail des branchements » retiré de Câblage › GPIO** (demande de l'utilisateur) : lignes de config.txt toujours calculées par `GpioWiring::bootConfig()` et vérifiées par `make deploy`.
- **2026-12-28** — **Onglets Câblage capteurs et Circuit 12 V supprimés** (demande de l'utilisateur ; circuit 12 V : `git show 146399b:templates/cablage/_12v.html.twig` ; schémas contact sec, DS18B20, détecteur de fuite et sondes pH : voir `git show 146399b:templates/cablage/_capteurs.html.twig`). Broches des capteurs : Câblage › GPIO et Connecteurs.
- **2026-12-28** — **Câblage › Connecteurs : 4 cartes par ligne** (≥ 1200 px), comme la façade du boîtier (4 × 4), demande de l'utilisateur.
- **2026-12-28** — **Blocs Détrompage et Montage retirés de Câblage › Connecteurs** (demande de l'utilisateur ; `Connectors::lookalikes()` supprimé).
- **2026-12-28** — **Analyse d'eau : bornes de la zone cible** écrites sous chaque jauge (demande de l'utilisateur).
- **2026-12-28** — **Fonctions désactivées dans la barre du haut** (`DisabledFeatures`, liste au survol avec liens, relue avec `/urgence`) et marge dans la surbrillance des réglages modifiés (demandes de l'utilisateur).
- **2026-12-28** — **v4.2.0** : toutes les entrées du 2026-12-28 ci-dessous.
- **2026-12-28** — **Message de chargement propre à chaque action** (`data-loader="…"` sur le formulaire, « Amorçage des pompes en cours… ») : « Enregistrement… » réservé aux réglages.
- **2026-12-28** — **Valeurs par défaut dans les bulles « i » de Configuration** (`ConfigRepository::defaultLabel()` : `BOUNDS` ou `DEFAULTS`, à compléter
  pour tout nouveau réglage) et **cartes d'Analyse d'eau sur 2 lignes pleines** (4 + 3), demandes de l'utilisateur.
- **2026-12-28** — **Schéma de branchement retiré de la page Filtre à rouleau** (demande de l'utilisateur) : voir Câblage › GPIO et Connecteurs.
- **2026-12-28** — **« Préparer 5 L de solution » en haut de l'onglet Programmation** (avant : Conseils), demande de l'utilisateur.
- **2026-12-28** — **Onglet Câblage retiré de la page Pompes doseuses** (demande de l'utilisateur) : voir Câblage › GPIO et Connecteurs.
- **2026-12-28** — **Réglages modifiés non enregistrés en surbrillance** (demande de l'utilisateur) : `unsaved.js`, formulaires
  marqués `data-unsaved` (à mettre sur tout nouveau formulaire de réglages ; pas sur les actions ni les saisies ponctuelles).
- **2026-12-28** — **Messages d'état en français, température trop basse / trop haute** (demande de l'utilisateur) :
  `Levels::temperature()`, tuile « trop basse : 19,25 °C (minimum 23 °C) », migration 050 (messages déjà enregistrés).
  Températures eau et air enregistrées toutes les 5 min (avant : 15) et points visibles sur les courbes.
- **2026-12-28** — **Affichage téléphone revu sur toutes les pages** (demande de l'utilisateur, iPhone 17 Pro, 402 px) : bloc
  « Téléphone » en fin de `reef.scss` (≤ 767 px). Tableaux larges : classe `m-cards` (une fiche par ligne, libellé dans
  `data-label` de chaque `td`, `m-head` / `m-full`) ou `m-list` (historiques compacts) ; tout nouveau tableau large doit en
  porter une. Champs à 16 px sur écran tactile (sinon Safari zoome). Thermomètre dessiné en CSS (absent de Font Awesome 4.6),
  schémas sur fond clair en thème sombre.
- **2026-12-28** — **Toutes les pages actualisées sans rechargement** (demande de l'utilisateur) : `live.js`, blocs `data-live`
  sur l'accueil et toutes les pages à états ; réglages en cours de saisie jamais touchés ; LED d'urgence relue toutes les 10 s.
- **2026-12-28** — **Page Capteurs en direct** (demande de l'utilisateur) : contacts et états relus chaque seconde sans
  recharger, bouton « Relire les capteurs » retiré.
- **2026-12-28** — **Page Relais : chauffage et écumeur testables sans automatisme** (demande de l'utilisateur) : test direct
  de 5 min (`RelayTest`), testé par `RelayDirectTest`.
- **2026-12-28** — **GPIO des brassages 2 et 3 échangés, et ceux du brassage 1 et de la pompe du refuge** (montage
  réel, demande de l'utilisateur) : brassage 1 GPIO 16 (broche 36), brassage 2 GPIO 10 (broche 19), brassage 3 GPIO 27
  (broche 13), pompe du refuge GPIO 17 (broche 11) ; prises, bornes NC et `config.txt` inchangés.
- **2026-12-28** — **GPIO du chauffage et de la pompe de remontée échangés** (montage réel des relais, demande de
  l'utilisateur) : relais 5 chauffage GPIO 9 (broche 21), relais 7 pompe de remontée GPIO 25 (broche 22) ; numéros de
  prises, bornes NC et `config.txt` inchangés.
- **2026-12-20** — Base `aqua` et volumes `aqua_db_data` / `aqua_aqua_var` **supprimés du Pi** (demande de
  l'utilisateur), ainsi que `~/config.json.avant-myreefpi` et le dump de `~` ; reste le dump d'avant migration sur
  le Mac (`~/Workspaces/AQUA/backup-pi-20261218/`).

- **2026-12-20** — **Redémarrage inexpliqué du Pi** à 18 h 29 pendant un déploiement (pas débranché par l'utilisateur ;
  aucune sous-tension depuis, `throttled=0x0` ; cause inconnue : pas de journal persistant). Déploiement terminé
  (conteneurs relancés). Journal système rendu persistant (50 Mo max) pour diagnostiquer le prochain.

- **2026-12-20** — **Module 8 relais sur la page Relais** (l'utilisateur : « ya pas les 8 relais dans le boîtier ? » ;
  relais 11-15 masqués exprès, `dashboard: false`) : encart K1-K8 (appareil, IN / GPIO / broche, connecteur, état) et
  bouton « Tester 1 s » (refusé si déjà en marche). Tests (`RelayTest`, e2e), déployé sur le Pi.

- **2026-12-18** — **Alimentation en direct sur la page Monitoring** (l'utilisateur voyait l'alerte de sous-tension
  avec une alim 5 V 5 A ; vérifié sur le Pi : 36 « Undervoltage detected » en 23 min pendant la migration, `throttled=0x50000` ;
  explication : chute de tension dans le câble / réglage du convertisseur, pas l'intensité). Demande : « affiche la
  tension en live » ; le Pi 4 ne la mesure pas ⇒ choix de l'utilisateur : alarme en direct (état chaque seconde,
  baisses dans l'heure / depuis le démarrage, dernière, frise de 5 min, CPU). `PowerEvents` + test, route JSON, e2e.
  Puis (« pas possible de récup le passé au chargement ? », « fais les deux ») : frises remplies dès l'ouverture
  (lectures du cron des 5 dernières minutes) + 2e frise de la dernière heure à la minute.

- **2026-12-18** — **Pi migré vers `myreefpi`** (l'utilisateur : « le pi est allumé ») : dump de la base `aqua`
  (copie `~/Workspaces/AQUA/backup-pi-20261218/`), ancienne pile arrêtée, `~/aqua` → `~/myreefpi` (remote, `git fetch`
  + `reset --hard` sur le nouvel historique), volumes copiés (`aqua_db_data` → `myreefpi_db_data`, `aqua_aqua_var` →
  `myreefpi_var_data` ; anciens gardés), `config.json` (copie `~/config.json.avant-myreefpi`) sur la base `myreefpi`
  (copie de `aqua`, gardée pour l'instant), `make deploy` (contrôles OK), conteneurs healthy, `/`, `/aqua/`,
  `/myreefpi/` OK ; pont MQTT sur l'identifiant `myreefpi` (réglage en base) : connecté. Home Assistant : entités
  `*.myreefpi_*`, alias, exposition Google, carte du dashboard. Puis (« lance les commandes toi-même ») : hostname
  et nom Tailscale `myreefpi`, `tailscale serve` relancé ⇒ https://myreefpi.tailb43714.ts.net/ (200, certificat
  valide). Reste : iPhone, `/etc/hosts` du Mac, suppression de la base et des volumes `aqua` dans une semaine.

- **2026-12-18** — **Fichiers de configuration dans la sauvegarde de la nuit** (demande de l'utilisateur : « rajoute
  les fichiers de config dans le mail aussi, dans un zip ») : le zip de `app:cron:dump` contient `config/config.json`,
  `config/pi.env` et `config/gpio.json` ; `pi.env` monté en lecture seule dans les conteneurs du Pi
  (docker-compose.pi.yml : prise en compte au prochain déploiement) ; sujet du mail « Backup BDD + configuration ».

- **2026-12-18** — **Notice de montage du boîtier v2 + générateurs des PDF dans le dépôt** (demande de l'utilisateur,
  points 2 et 3 de mes propositions) : `scripts/tools/pdf/` (`fiche_soudure.php`, `plan_broches.php`,
  `notice_boitier_v2.php`, `guide_percage.py`, `scenes-v2.scad`, `merge.py`, `build.sh`) et **`make notices`** qui
  régénère les 3 PDF en ≈ 10 s. Notice v2 (`boitier-myreefpi-v2/notices/notice-de-montage.pdf`, 4 pages) : pièces /
  visserie / matériel à cocher, façade lue dans `rangees` du .scad (17 connecteurs, erreur si ce n'est plus 17),
  5 étapes avec 4 vues OpenSCAD, relais 8-15 → IN, GPIO, broche, sortie (depuis `Connectors`), masses directes
  (`SENSOR_GROUNDS`), signaux, rallonges, vérifications avant mise sous tension ; copie dans Téléchargements.
  Les notices de montage v1 et du filtre restent sans générateur. Question de l'utilisateur sur l'export par mail :
  toujours actif (`app:cron:dump` à minuit, zip de la base, 30 jours dans `var/backup` sur la carte SD).

- **2026-12-18** — Fiche de soudure, page 1 : **GPIO (BCM) et broche du Pi** à côté de chaque entrée, commande de
  relais et DATA 1-Wire (demande de l'utilisateur) ; dessins des connecteurs réduits pour tenir sur la page ; copie
  dans Téléchargements.

- **2026-12-18** — **Historique git réduit à 2026** (demande de l'utilisateur : « supprimer tous les commits d'avant
  2026 ») : sauvegarde complète `~/Workspaces/AQUA/backup-git-myreefpi-avant-reecriture-2026-12-18.bundle` (tout
  l'historique), branches locales `symfony` / `upgrade-php85` supprimées (déjà dans master), `git replace --graft` sur le
  premier commit de 2026 (2 novembre, « Montée de version PHP 8.5… ») puis `git filter-branch` : **92 commits**, arbre
  du dernier commit identique, force-push (`--force-with-lease`), branche Dependabot fermée disparue, `.git` 177 →
  158 Mo (le poids vient des STL / 3MF de 2026). Tous les hash ont changé (ceux cités plus bas dans ce journal sont
  les anciens). **Sur le Pi** : `git fetch && git reset --hard origin/master` au lieu de `git pull` (une fois). Les
  refs `refs/pull/*` de GitHub (lecture seule) gardent l'ancien historique accessible par les PR fermées.

- **2026-12-18** — **Masses des capteurs en direct sur le Pi + PDF renommés** (demande de l'utilisateur : « sur le pdf
  schéma branchement, ceux à brancher en prio direct sur le Pi, pour pas avoir de parasite, et pour utiliser les 7 GND
  dispo (8e pour l'alim), et rajoute à côté le numéro du pin ») : `GpioWiring::SENSOR_GROUNDS` (broche GND => libellé,
  connecteurs, entrées ; ordre = priorité : 20 osmolateur, 25 fuite, 9 trop-plein du refuge (+ futures sondes I²C),
  6 sondes DS18B20, 30 filtre, 14 écumeur, 34 bailling + cuve partagée), `POWER_GROUND` 39, `sensorGround()`,
  `groundPriority()` ; `nearestGround()` supprimé (Câblage › capteurs affichait la plus proche, différente des
  connecteurs) ; `Connectors` : trop-plein 25 → **9**, cuve 30 → **34** ; masses 14 / 20 / 34 ajoutées au schéma GPIO ;
  textes « bornier de masse » remplacés par « fil direct » ; test qui vérifie que les 8 GND sont utilisées et que
  chaque GND de `Connectors` suit `SENSOR_GROUNDS`. **Fiche de soudure** (générateur `scratchpad/pdf/gen_fiche.php`
  + `gen_brochage.php`, lancés dans `myreefpi-web`, Chrome headless) : priorité et « GND direct · broche N » sur chaque
  connecteur, page 3 = plan des broches (titre MyReefPi, priorités sur les GND, « masse broche N » à côté de chaque
  capteur) ; copie dans Téléchargements. **Notices** : guide de perçage régénéré (générateur retrouvé dans
  l'historique de la conversation) ; notices de montage du boîtier et du filtre corrigées **dans le PDF** (générateurs
  perdus : glyphes remplacés dans le flux de texte, police de même famille si une lettre manque) : « AQUA » /
  « Reef Pi » → « MyReefPi ». La notice du boîtier v1 parle encore d'un bornier de masse sur la plaque.
  **Mosquitto** (demande de l'utilisateur) : identifiant `aqua` → **`myreefpi`** dans les options du module de Home
  Assistant (même mot de passe, sauvegarde dans `backups/` du dossier HOMEASSISTANT, module redémarré) ; le pont du
  Pi devra utiliser `myreefpi` à la migration.

- **2026-12-18** — **README en anglais** (demande de l'utilisateur : « readme faudrait faire une version EN ») :
  `README.en.md` = traduction de la vitrine (mêmes captures, interface en français signalée), lien de langue
  « 🇫🇷 Français · 🇬🇧 English » en tête des deux README. À tenir à jour avec README.md.

- **2026-12-18** — **Renommage technique complet en `myreefpi`** (demande de l'utilisateur : dépôt, dossiers, URLs ; choix :
  `myreefpi`, volumes copiés, base et MQTT renommés aussi, `gh` connecté par lui). Fait : dépôt GitHub renommé
  (`gh repo rename`), compose (`name: myreefpi`, conteneurs, image `myreefpi-app:prod`, volume `var_data`), Apache
  (`myreefpi.conf` / `myreefpi-ssl.conf`, `/myreefpi` + ancien `/aqua`, healthchecks sur `/login`), base `myreefpi`,
  MQTT `myreefpi` + `legacyCleanup()` (test), HTTPS local `myreefpi.app.local` (certificat mkcert refait), dossiers
  `impression-3d/boitier-myreefpi*`, CI et e2e-ci sur `/myreefpi`. **Local migré** : dump de sauvegarde, `docker compose
  -p aqua down`, volume `aqua_db_data` copié dans `myreefpi_db_data` (l'ancien gardé), base `aqua` copiée dans
  `myreefpi` puis supprimée ; tests 203 + Python, PHPStan, lints, e2e et e2e-ci OK. **Reste à faire (Pi éteint, Mac
  hors du réseau de la maison)** : migration du Pi, Tailscale / nom d'hôte, Home Assistant, iPhone, `/etc/hosts` du
  Mac — liste détaillée donnée à l'utilisateur et dans la mémoire de Claude (`migration-pi-myreefpi`).

- **2026-12-18** — **Nom affiché : MyReefPi** (demande de l'utilisateur : « un plus beau nom que aqua » avec
  reef et pi ; ReefPilot écarté : appli « Reef Pilot » d'ATI Aquaristik ; MyReefPi libre sur le web et GitHub) :
  titres, menu, barre du haut, connexion, manifeste iPhone (`name` / `short_name`), sujets des tests mail / iPhone,
  fabricant et logiciel de l'appareil Home Assistant (identifiants inchangés : entités intactes), gravure des boîtiers
  v1 (couvercle) et v2 (dessus : texte de 50 mm, poisson décalé en x −28, texte en x 24), STL / aperçu v2, README,
  DOCUMENTATION, READMEs d'impression, captures refaites (même procédure). Pas encore renommés : dépôt GitHub,
  dossiers, conteneurs, base, URLs (`aqua`, `/aqua`, `reef-pi.*`).

- **2026-12-18** — **Sécurité / perfs** (demande de l'utilisateur : « corrige 1 2 3 4 pour sécurité et 1 2 pour perf ») :
  phpMyAdmin du Pi sur `127.0.0.1:8081` ; `/api/etat` n'accepte plus le jeton dans l'URL (le YAML HA envoie déjà
  l'en-tête ; e2e : jeton valide en `?token=` ⇒ 401) ; en-têtes `nosniff`, `X-Frame-Options SAMEORIGIN`,
  `Referrer-Policy same-origin`, `Permissions-Policy` (`aqua.conf`) et `ServerTokens Prod` / `ServerSignature Off`
  (sed sur `security.conf` dans le Dockerfile) ; JSON des graphiques en `JSON_HEX_TAG|JSON_HEX_AMP` ; filtre Twig
  `mail_html` (`AppExtension::mailHtml` : p, br, ul, li, b, strong, span et seul `style`, sans `url(`/`expression`/
  `javascript:`) pour les mails de la page Logs. Perfs : migration 049 (index `created_at` sur `data_temperature_*`,
  `log`, `log_mail` : plan `ALL` → `range`) ; `App\Asset\MtimeVersionStrategy` (`?v=` = date de modification en base
  36) et cache `/build/` : 1 an `immutable` si versionné, 1 jour sinon (images et polices appelées par le CSS).
  Tests `AppExtensionTest` (202 OK), PHPStan, e2e OK. **Au prochain déploiement** : image reconstruite (aqua.conf,
  Dockerfile) — `make deploy` le fait. **README vitrine** (« fais un readme avec des captures pour le présenter, mets
  des données test ») : ancien README → `DOCUMENTATION.md` (git mv) ; nouveau README (en bref, visite guidée,
  matériel, schéma mermaid, essai local) ; 14 captures dans `captures/` faites par Playwright (image Docker
  `mcr.microsoft.com/playwright/python:v1.49.0-noble`, `LANG=fr_FR.UTF-8` sinon heures en AM/PM, `device_scale_factor`
  2, panneaux capturés par `.x_panel` + texte) sur la base locale **sauvegardée puis restaurée** (planificateur arrêté
  pendant les captures) et remplie de données de démo : 30 jours de températures toutes les 5 min, 6 mois d'analyses
  hebdomadaires, appoint d'osmolateur, pompes calibrées et programmées, repas, état disque forcé à OK. Page
  Configuration non capturée (adresse mail, SMTP).

- **2026-12-17** — **Boîtier Reef Pi v2 compact** (`impression-3d/boitier-reef-pi-v2/`, demande de l'utilisateur :
  « beaucoup plus compact », carte en T supprimée, connecteurs rapprochés, trous dans le fond, couvercle = arrière,
  17ᵉ trou pour les sondes ; choix : posé sur une étagère, numéros seuls, ventilateur gardé, plaque à souder réduite
  de moitié, décor réduit, nouveau dossier, entrée 12 V sur un côté). **150 × 80 × 102 mm, ≈ 1,2 L** (v1 : 2,9 L) :
  façade imprimée sur le plateau, 17 GX-12 en 3 × 6 à 22 × 22 (numéros 1-16 inchangés, 17 = SONDES I²C, emplacement
  libre à droite de la rangée du milieu), GX-16 « IN 12 V » sur le flanc droit à cette hauteur ; module 8 relais
  parallèle à la façade sur 4 colonnes nervurées (`p_relais` 38) ; platine amovible sur 4 appuis à 45°
  (`p_platine` 63) avec le Pi (USB à gauche, USB-C coudée en bas, GPIO en haut), le convertisseur debout et une
  demi-plaque 2 × 6 cm (2 trous à percer, gabarit) ; ventilateur 40 mm sur le couvercle (extraction arrière, fentes
  du dessus et des flancs) ; poisson et « Reef-pi » gravés sur le dessus. Asserts d'implantation, collisions
  vérifiées (contacts de volume nul), sans support. Pas encore dans l'appli : le 17ᵉ connecteur n'est pas dans
  `Connectors` (page Câblage, fiche de soudure) ; `ConnectorsTest` lit toujours la v1. Pas de notice v2.

- **2026-12-16** — **Appli à la racine en HTTP** (demande de l'utilisateur : « possible d'enlever le /aqua/ » de
  https://reef-pi.tailb43714.ts.net/aqua/) : `aqua.conf` = `Alias /aqua` puis `Alias /` vers `public/`
  (`FallbackResource /index.php` ; un `DocumentRoot` serait écrasé par le site par défaut d'Apache), redirection
  `/` → `/aqua/` supprimée ; `/aqua/…` reste servi **sans redirection** (anciens liens, icône iPhone, capteur Home
  Assistant `/aqua/api/etat` : une redirection peut perdre l'en-tête Authorization). Symfony déduit le préfixe de
  SCRIPT_NAME : liens générés selon l'adresse utilisée. e2e OK aux deux adresses (`make e2e` par défaut à la racine,
  CI toujours sur `/aqua`). Aussi : le PC de l'utilisateur n'avait pas accès à l'adresse Tailscale (pas de Tailscale
  installé, tailnet = Pi + iPhone) ; conseil : installer Tailscale ou utiliser http://192.168.1.16/ à la maison. Puis (« mets à jour le
  capteur HA vers /api/etat ») : `rest:` de `configuration.yaml` de HA → `http://192.168.1.16/api/etat`, rechargé, vérifié
  dans les journaux d'Apache du Pi.

- **2026-12-16** — **Pont MQTT vers Home Assistant** (demande de l'utilisateur, après la comparaison avec reef-pi : « fais
  l'export MQTT vers Home Assistant. J'aimerais bien dire "ok google allume/éteins pompe de remontée" », puis : prises 1-7 +
  éclairage refuge + un repas des nourrisseurs (« nourris poisson / coraux »), filtre (« change filtre »), amorçage des
  doseuses, liste des phrases dans l'appli). Vérifié sur son Home Assistant (API) : module Mosquitto démarré, intégration
  MQTT chargée, HA en 192.168.1.133. Côté AQUA : conteneur `mqtt`, appareil « Aquarium » par découverte, encarts MQTT et
  Commandes vocales (cf. Fonctionnement). Essayé en local avec le broker de test (prise de remontée éteinte / rallumée,
  repas, commandes invalides et relais non exposés ignorés). Puis (« commit et push, déploie et fais les configs, ajoute
  une card aqua sur le dashboard ») : identifiant Mosquitto `aqua` (devenu `myreefpi` le 2026-12-18 ; mot de passe dans le `.env` du dossier
  HOMEASSISTANT, jamais affiché), déployé sur le Pi et pont réglé (connecté), 18 entités dans HA, alias courts
  (**« Chauffage aquarium »** : « chauffage » seul viserait celui de la maison), exposition à Google (sans les
  capteurs erreurs / tâches / état / problème) + synchro, carte **« AQUARIUM 🐠 »** du dashboard (état, températures,
  erreurs et tâches, 8 interrupteurs, 4 actions avec confirmation, lien vers AQUA). Essai réel : éclairage du refuge
  allumé / éteint depuis HA. **Déploiement** : `var/` est un volume (`aqua_var`) qui masquait le cache Symfony de
  la nouvelle image (cache du 29 novembre : « no commands in app:mqtt ») ⇒ `make pi-deploy` fait maintenant
  `build`, `run --rm web cache:clear`, puis `up -d --wait`. `check_deploy.py` essayé sur le vrai Pi (refus attendu :
  lignes de config.txt et changements de brochage listés) ; Pi nu ⇒ déployé avec `SKIP_DEPLOY_CHECKS`. Puis
  config.txt du Pi mis à jour (script `~/aqua-config-txt.sh` : 2 lignes `gpio=` + `force_eeprom_read=0`, copie de
  l'ancien fichier) et Pi redémarré : broches des relais 8-15 hautes au repos, `check_deploy.py` ✓, pont reconnecté.
  Le mot de passe sudo du compte `pi` ne marchait plus (changé le 2026-10-06) : remis à la demande de l'utilisateur
  via le groupe docker (ancien `/etc/shadow` copié sur le Pi). Reste : fil de la cuve broche 8 → 28, câbler le module.

- **2026-12-16** — Boîtier Reef Pi : **étagère refaite pour le module 8 relais** de l'utilisateur (photo, HW-281
  ≈ 138 × 56, relais FL-3FF-S-Z 12 V) à la place des 2 modules 4 relais : dans la longueur à côté du Pi, **contre le
  fond entre les 2 arcs** des tubes des coins (demande de l'utilisateur), borniers vers le flanc gauche (fente le long
  du flanc), entrées côté Pi (fente) ; dépasse de 9 mm devant l'étagère (languette) au-dessus de l'arrière des GX-12
  POMPE OSMO / ÉCL. REFUGE (`gx_arriere_max` 18, option « étagère seule » choisie plutôt qu'un boîtier plus profond) ;
  butées de gauche déplacées ; `relais` / `relais_x` gardés pour la fente de la nappe et le support GPIO : **boîtier
  identique à l'octet**. Entraxe des trous **51 × 132 mesuré** par l'utilisateur. Étagère et assemblage régénérés, copie dans
  Téléchargements. **Fiche de soudure refaite** (page 2) : relais 8 à 15 = IN1-IN8 / K1-K8 (K1 côté façade),
  VCC au 3,3 V du Pi, cavalier JD-VCC retiré et JD-VCC au + 12 V ; avertissement : module **actif à l'état bas**
  (optocoupleurs) alors que gpio.json a `active_low: false` ⇒ ne pas brancher IN sur le Pi avant d'avoir changé ce
  réglage et la ligne `gpio=…=op,dl` (→ `op,dh`). **Fait ensuite** (« oui fais le réglage active_low ») : relais 8-15
  en `active_low: true` dans gpio.json, 2 lignes `gpio=` (testées par `GpioWiringTest`), `check_deploy.py` signale
  aussi un changement de sens d'un relais, tests du service GPIO adaptés aux deux sens, onglets Câblage relais /
  Circuit 12 V / Câblage GPIO réécrits pour le module 8 relais. Tests 189 PHP + 15 Python, PHPStan, lints, e2e OK.

- **2026-12-16** — Améliorations demandées par l'utilisateur (parmi mes propositions : 2, 6, 7, 8) :
  **`make deploy` vérifie le Pi avant de déployer** (`scripts/tools/check_deploy.py`, testé par
  `tests/Python/test_check_deploy.py`) : lignes `gpio=…=op,dl` et `force_eeprom_read=0` de config.txt (même calcul que
  `GpioWiring::bootConfig`), sinon refus avec les lignes à mettre ; brochage changé entre le Pi et le commit local ⇒
  liste (ex. cuve GPIO 14 → 1, relais 15 sur GPIO 14) et « oui » à taper ; Pi injoignable ⇒ refus après 10 s. Pas
  encore essayé sur le vrai Pi (éteint). **CLAUDE.md allégé** : journal de novembre résumé, faits dépassés corrigés
  (15 relais, bailling 2 sur GPIO 6, filtre sur le relais 10, éclairage du refuge sur le relais 9, bouton des
  nourrisseurs). **`git gc`** : `.git` 303 → 178 Mo (= l'historique encore référencé, surtout des STL / 3MF).
  **CI** : `gh` est installé (`/opt/homebrew/bin/gh`) mais pas connecté (`gh auth login` à faire par l'utilisateur) ;
  en attendant, état lisible par l'API publique (`api.github.com/repos/alexandreBoussemart/aqua/actions/runs`).

- **2026-12-16** — Nourrisseur : **disques doseurs de 5,6 mm** au lieu de 6,2 (demande de l'utilisateur, après en avoir
  imprimé) : `disque_ep` 5,6 et `jeu_dessus` 0,6 → 1,2 pour garder le socle (11,8) ; socle et trémie identiques à
  l'octet, disques (dont `stl/coraux/`) et assemblage régénérés ; alvéoles ≈ 0,11 / 0,05 ml (portion à recalibrer).

- **2026-12-14** — Couvercle du refuge : **gravure du dessus du corps retirée** (coraux, poissons, bulles, « REFUGE » ;
  demande de l'utilisateur) : `decor()` / `decor_trait()` supprimés, corps et assemblage régénérés, Téléchargements à jour.

- **2026-12-12** — **Nourrisseur des coraux** (demande de l'utilisateur : nourriture sèche en poudre, « interface qui
  s'inspire de nourriture poissons », STL dupliqués avec un signe distinctif) : relais 15 `nourrisseur_coraux` sur
  **GPIO 14** (broche 8) et **flotteur de la cuve déplacé sur GPIO 1** (broche 28, masse 30) : un relais sur GPIO 1
  (tiré à l'état haut au démarrage) aurait pu faire tourner le moteur au boot, choix expliqué à l'utilisateur ;
  connecteur n° 11 « pH ORP SAL » devenu « CORAUX » (12 V en 1 / 2), bus I²C toujours réservé sans connecteur.
  `Feeding::FEEDERS`, colonne `feeder` (migration 047), page Nourrissage en 2 panneaux identiques + bloc commun
  (aujourd'hui, mode nourrissage), câblage et historique par nourrisseur, calendrier fusionnant poissons + coraux à la
  même heure, tests (189). STL : `variante = "coraux"` → `feeder/stl/coraux/` (corail en relief sur le capuchon,
  corail gravé sur le socle, disque fin), `apercu-coraux.png` ; boîtier régénéré (façade « CORAUX ») ; fiche de soudure
  régénérée (relais 15 = module arrière IN4) et copiée dans Téléchargements. **Au déploiement** : ligne `gpio=…=op,dl`
  de config.txt à refaire (ajoute 14), fil de la cuve à passer de la broche 8 à la broche 28 **avant** (sinon la
  sortie du relais 15 serait court-circuitée par le flotteur).

- **2026-12-12** — Nourrisseur **en forme d'œuf** (concept « C1 Œuf récif » choisi par l'utilisateur parmi des images
  de concepts ; « moins grand, pas besoin de stocker autant », « fais en sorte que les parties s'emboîtent bien ») :
  Ø 75 au joint, demi-ellipse de 72 au-dessus (`r_oeuf`), socle droit sous le joint puis congé de 8 et cône à 45°
  jusqu'à Ø 31 (`r_dessous`, sortie du tube de la potence recalculée par dichotomie `t_sortie`) ; trémie de 50 mm
  (**≈ 53 ml** au lieu de 150) avec **bague rouge de 45 cannelures** (changement de filament à 41 mm, STL renommé
  `4. Trémie noir - bague rouge.stl`), décor récifal en relief de 0,8 sur l'avant, réserve = œuf ∩ entonnoir à 45°
  fermée sous l'alésage du couvercle ; **couvercle en dôme** (Ø 54 × 19,5) : portée plate de 0,8 + portée conique à
  45° + bout cylindrique (jeu 0,25), **ergot de détrompage** côté aquarium, chambre à dessiccant ≈ 6 ml (cône à 45°,
  fond à fentes) ; **capuchon** posé sur un cône à 45°, goulot à méplat, dépasse de 0,4. Verrou, disque, potence et
  bouchon inchangés. Vérifié par intersections : verrou (entrée libre, effort croissant, clic, serrage 2,5 mm³, butée,
  mauvais sens bloqué), disque libre, couvercle et capuchon en contact sans interférence (bloqués s'ils sont
  enfoncés de 0,1 / 0,05), couvercle tourné bloqué, potence / moteur / bouchon / vitre sans collision ; deux défauts
  trouvés ainsi et corrigés (alésage ouvert d'un côté : détrompeur inopérant à 180° ; disque du capuchon flottant
  0,15 au-dessus de son cône). Surplombs : trémie 49 mm² (relief), couvercle 179 (bord de 1 mm), capuchon 11, socle
  278 (plafonds du logement du moteur et des gravures). Asserts : dôme ≤ 45°, paroi derrière les rainures, bande des
  cadenas, chambre. Aperçus, READMEs et Téléchargements à jour ; concepts dans « Nourrisseur - concepts ».

- **2026-12-12** — Nourrisseur, verrou « plus franc, beau, pratique, fiable » (demande de l'utilisateur : il ne voyait
  pas le verrou) : ergots **2,5 mm de saillie × 12 / 9 / 9 mm**, manchon de **10 mm** ; **clic refait** : bosse de 0,2
  sous chaque ergot qui tombe dans un creux du fond de rainure (la bosse dans le fond frottait sous tout l'ergot sur
  ~24°) ; **bande de 39 nervures de prise** (demi-joncs, haut en biais pour l'impression à l'envers) ; **repères
  gravés** : index ▼ sur la trémie, cadenas 🔓 / 🔒 + flèche sur une **bande verticale de 6 mm** ajoutée au socle sous
  le manchon (`bande`, cône du dessous recalculé : `k_cone`, `t_sortie`), côté pièce (`repere_a`) ; embout de la
  potence prolongé (+ 9, sinon son bout sortait du tube en surplomb). Simulation du verrou (entrée libre, effort
  croissant sur les 15 derniers degrés, chute au clic, serrage, butée, mauvais sens bloqué), potence collée sans
  collision, surplombs : trémie 0, socle et potences comme avant. Trémie Ø 71,4, couvercle Ø 74. Rendus des
  aperçus en `--render` (l'aperçu OpenCSG sortait vide). Téléchargements « Nourrisseur - à imprimer » à jour.

- **2026-12-12** — Nourrisseur : manchon à nervures **remplacé par un verrou quart de tour** (demande de l'utilisateur) :
  3 ergots sur le socle (90° large de 7,5 mm = détrompage, 210°, 330° ; saillie 1,4, dessous à 45°, dessus à
  z 8,4), 3 rainures en L dans le manchon de la trémie (entrée verticale, course de 35° dans le sens horaire vu de
  dessus, fond parallèle au dessous de l'ergot : rampe 0,5 → 0, bosse de 0,15 = clic, serrage 0,05 ; `verrou_jeu()`,
  tranches de 0,5°). Ergots sur le socle et rainures dans la trémie : seul sens où les faces porteuses sont à 45°
  et imprimables des deux côtés. Trémie Ø 69,2 (paroi de 1,8 derrière les rainures), couvercle Ø 72. Encoche et
  ergot de détrompage supprimés : **socle à réimprimer**. Vérifié en simulant les positions (entrée et descente
  libres, rampe au contact, cran et serrage en légère interférence, butée de fin, mauvais sens bloqué), aucun
  surplomb ajouté (socle identique, trémie 0 mm²). `apercu-verrou.png`. Copie dans Téléchargements
  « Nourrisseur - à imprimer » (le dossier n'est pas listable depuis le terminal, mais on peut y écrire).

- **2026-12-12** — Nourrisseur, après impression du socle et de la trémie (l'utilisateur : « elles s'emboîtent pas »,
  le disque frotte) : la **jupe de la trémie ne touchait le corps que par l'ergot** (anneau Ø 62,4-66,8 contre un
  corps Ø 62 : imprimée dans le vide) et le jeu était de 0,2 mm ; jeu du disque de 0,4 mm, cotes hors couches de
  0,2 (socle 11,9). Recherche web (aimants, emboîtement à force, manchon, vis ; nervures écrasables) ⇒ **manchon de
  8 mm d'un seul tenant avec la paroi** (trémie Ø 67,2, réserve `r_int` 31,6, `entonnoir_h` 46 pour garder ≥ 45°,
  assert), jeu 0,4, **6 nervures écrasables** (− 0,1 mm, `nervure_serrage`, pointe en biais), entrée chanfreinée,
  ergot de 5 dans l'encoche de 6 ; **disque Ø 49,4 × 6,2** (jeu 0,7 autour, 0,6 dessus, bord du dessous chanfreiné
  contre la patte d'éléphant, chanfrein d'entrée des alvéoles corrigé : il était hors du disque) ; socle : `logement_d`
  50,8 inchangé, `socle_h` 11,8, bord chanfreiné, `encoche` séparée de `jupe`. Compatible avec le socle déjà
  imprimé (vérifié par intersection avec le STL de l'ancien : seules les nervures mordent de 0,1 mm). Couvercle
  agrandi (Ø 70, godet Ø 59). STL socle / disques / trémie / couvercle / capuchon, assemblage et aperçus régénérés.

- **2026-12-11** — Calendrier : l'entretien déjà fait n'est plus affiché (demande de l'utilisateur : « si y a rien
  à faire pas besoin d'afficher ») ; seulement « à faire » le jour prévu et « en retard » sur aujourd'hui.

- **2026-12-11** — Calendrier : **entretien** ajouté (demande de l'utilisateur) : `Reminders::schedule()` (dernière
  fois + délai `check_*` = date prévue, jamais fait ⇒ aujourd'hui) passé à `WeekCalendar::build()` ; par jour « à faire »
  le jour prévu, **en retard ⇒ affiché seulement aujourd'hui** (« en retard de N j », donc reporté de jour en jour
  jusqu'à l'enregistrement), « fait » le jour où il l'a été cette semaine ; tests d'eau de même état regroupés. Testé.

- **2026-12-11** — Page Filtre à rouleau : le modèle 3D montrait encore l'**ancien filtre en U** (`Assembly_all.stl`) ;
  regénéré depuis l'assemblage du **filtre en V** (`Assembly_triangle.3mf`) par le nouveau `scripts/tools/3mf_to_glb.py`
  (remplace `stl_to_glb.py` : couleurs du 3MF gardées, un maillage par couleur), couleurs et légende de la page
  adaptées (bac et supports noirs, pièces rouges, papier propre / usagé, tuyaux), image de secours refaite.

- **2026-12-11** — Corrigé : JS des boutons Start / Stop cassé (filtre à rouleau, calibrage des pompes doseuses) :
  `Aqua.heldRun` appelé au chargement alors que `app.js` est en `defer` (`Aqua` pas encore défini) ⇒ scripts de page
  lancés au `DOMContentLoaded`. **Règle** : un script de page qui appelle `Aqua` hors d'un gestionnaire d'événement
  doit attendre `DOMContentLoaded`.

- **2026-12-11** — Bouton de l'accueil renommé « Désactiver / Réactiver le nourrisseur automatique aujourd'hui »,
  bulle et confirmation précisant qu'il ne concerne que le nourrisseur (pas coraux / bactéries, donnés à la main) ;
  message flash et bandeau assortis (demande de l'utilisateur).

- **2026-12-11** — Agenda du calendrier : lignes « Lumière allumée / éteinte » retirées (demande de l'utilisateur),
  l'éclairage reste sur la barre jour / nuit ; `events` ne contient plus que les repas.

- **2026-12-11** — Calendrier de l'accueil refait **en agenda** (« pas très compréhensible », carte blanche) : par jour,
  nom + date, barre jour / nuit horizontale 0-24 h (repas en points, maintenant), puis liste ordonnée « Lumière
  allumée / Repas poissons (+ Coraux, + Bactéries à 19 h 30) / Lumière éteinte » ; aujourd'hui : passés grisés,
  prochain encadré, état du repas. `WeekCalendar` : `date`, `events` (kind light_on|feed|light_off, day, past, next).

- **2026-12-11** — **Page introuvable ⇒ accueil** (demande de l'utilisateur, après l'erreur sur `/entretien`) :
  `EventSubscriber/NotFoundRedirectSubscriber` redirige toute 404 d'une page (GET navigateur) vers le dashboard ;
  AJAX et `/api/` gardent leur 404. e2e : `/budget`, `/entretien`, `/schema` et une adresse inventée redirigées.

- **2026-12-11** — Page Entretien séparée **annulée** à la demande de l'utilisateur (« remets-le dans la page
  configuration ») : de nouveau l'onglet Configuration › Entretien, comme au commit précédent (contenu inchangé, il ne
  manquait rien) ; `EntretienController`, `entretien.html.twig`, `_macros.html.twig` et l'entrée du menu supprimés.

- **2026-12-11** — Accueil (demande de l'utilisateur) : coraux et bactéries placés sur la frise à **19 h 30**
  (`WeekCalendar::EXTRAS_TIME`, pastilles dans le repas de 19 h 30, ou repas seul s'il n'y en a pas) ; graphique
  d'appoint, changement d'eau et **prises tout en bas** (après les contrôles des crons) ; liseré dégradé du haut de la
  To Do en rouge.

- **2026-12-11** — **v4.1.1**, grosse demande de l'utilisateur :
  - Accueil : bouton **« Amorcer les pompes »** (Actions rapides, `dosage_prime`, `Dosing::primeAll` : les 3 pompes
    ensemble via `TimedRelay::runAll`, durée `duree_amorcage_pompes` 15 s, 1-120, Configuration › Réglages) ; To Do
    en rouge ; tuiles en **3 lignes de 4** groupées par type (`DashboardController::TILE_ROWS` / `TILE_GROUPS`, fond
    teinté `.tile-g-*`) ; **« Calendrier & nourrissage »** fusionnés (`_calendar.html.twig`, `Domain/WeekCalendar`) :
    frise jour / nuit par jour d'après `eclairage_aquarium_debut|fin` (10:00-22:00), repas du nourrisseur à leur heure
    (« Nourriture poisson », remplace « Nourriture congelée » ; « algue » supprimée), trait de l'heure actuelle, noms
    des jours centrés, padding des cases. « Aucun créneau aujourd'hui » venait de la table `feeding_schedule` vide :
    créneaux 11:00 / 16:00 / 19:30 ajoutés si elle est vide (migration 046, qui ajoute aussi les réglages et met
    `debit_pompe_osmolateur` à 10 L/min s'il valait 0 ; pompe 10 L/min 0,5 bar).
  - **Page Schéma supprimée** (route, gabarit, menu).
  - Prises 8-10 sans relais **sur la rallonge 2** : plus de rallonge 3.
  - Pompes doseuses : espace entre « dose manuelle » et Run ; **calibrage Start / Stop** jusqu'au trait 50 ou 100 ml
    (`Service/HeldRun` : marche tenue par la page, confirmée chaque seconde, `var/state/marche-<relais>.json` ;
    `Dosing::calibrationStep`, route `dosage_calib_step`, 300 s max., une seule pompe à la fois) ; Conseils : Balling 3
    expliqué dans « Réglages du calcul », 3 encarts **« Préparer 5 L de solution »** (`BallingAdvisor::recipes()` :
    poudre d'après les g/L, oligo-éléments Zoanthus 25 ml : 1 et 2 dans le Balling 1, 3 dans le Balling 2).
  - Filtre à rouleau : **marche manuelle Start / Stop** sous le modèle 3D (`calibrationStart(mode=manuel)`, 120 s max.,
    ne change pas la vitesse) ; chrono au **dixième** (composant commun `Aqua.heldRun` dans `app.js`).
  - PHPStan : 12 remarques corrigées (dont 3 déjà présentes au commit précédent). Tests 186 OK, e2e OK.

- **2026-12-11** — Connecteur 2 « Éclairage refuge » : broches 3 = **+12 V commuté par le relais 9** et 4 = **−12 V**
  ajoutées pour le ventilateur du couvercle (demande de l'utilisateur ; il tourne avec l'éclairage).
  `Connectors.php`, README et commentaire du couvercle du refuge à jour ; `ConnectorsTest` : un relais sort par un
  seul connecteur (plusieurs broches permises) ; fiche de soudure régénérée (relais 9 → « broches 2 et 3 »), copiée
  dans Téléchargements (dossier « Boîtier Reef Pi - à imprimer » recréé, il n'existait plus).

- **2026-12-11** — Demande : « on sait pas quelle sonde va être lue en premier, faire une config pour affecter les
  sondes à eau ou air ». Réponse : l'appli désignait déjà chaque sonde par son numéro, mais à la main dans config.json ;
  ajout de la carte « Sondes de température » (Configuration › Entretien) qui liste les sondes du bus et enregistre
  l'affectation en base (migration 045), utilisée par les crons, l'accueil et les alertes ; config.json en repli.
  Tests ajoutés (183 OK), essayé dans Docker (affectation, refus du doublon, relecture). Page Câblage à jour.

- **2026-12-11** — Support de la sonde de l'eau : le câble fait **5 à 6 mm** (et non 4) → petits ponts et tunnel
  (passage Ø 4,5 à enfiler) remplacés par des **clips ouverts** (`pince_c_2d` paramétrée : Ø 6,4, ouverture 4,4,
  gousset à 45° et goutte, sans support), 5 sur la plaque + 1 au-dessus de la vitre ouvert vers le haut. Option
  choisie par l'utilisateur. Téléchargements à jour.

- **2026-12-11** — Supports rallongés, imprimés sur le côté **en diagonale du plateau** (demande de l'utilisateur ;
  assert : (longueur + largeur) / √2 ≤ 174) : support de l'osmolateur `z_bas` −155 → **−195** (218 mm, règle de
  **9 à 23 cm**, 6e pont des fils) ; support de la sonde de l'eau `z_bas` −168 → **−209** (221 mm, 5e pont, pointe de
  la sonde à 9,3 cm du fond au réglage d'origine). Téléchargements à jour.

- **2026-12-10** — Couvercle du refuge : poisson gravé du moyeu du capot du ventilateur retiré (demande de l'utilisateur).

- **2026-12-10** — Détecteur de fuite : le fil commun (COM) du détecteur de l'utilisateur est **vert** (et non marron) :
  page Câblage (schéma, texte, tableau du connecteur 6 « Fuite » via `Connectors`) mise à jour.

- **2026-12-10** — Couvercle du refuge : ventilateur de l'utilisateur **60 × 60 × 10** (`vent = [60, 10]`), capot avec
  **2 mm de jeu** en largeur et en hauteur (`jeu_vent`, demande de l'utilisateur) : capot 79 × 79 × 14, grille
  `grille_r = [11, 27.5]`, vis du capot rapprochées (`vis_capot_xy = 34.5`), poisson du moyeu 18 mm. Corps à
  réimprimer aussi (grille et passages des vis) ; collisions revérifiées ; Téléchargements à jour.

- **2026-12-10** — Filtre à rouleau : il manquait les **2 crochets** sur lesquels se suspend le support de la
  fixation sur la vitre (4. Filter Holder - P2, une poche à chaque bout ; crochets sur la paroi du bac d'origine,
  perdus au passage au bac en V). Le bac s'arrête à la lèvre et les plaques côté vitre sont devant : crochets moulés
  sur les 2 plaques « right ». Premier jet en T sans support, puis (demande de l'utilisateur) **forme d'origine**,
  découpée dans `1. Kosz.stl` (printables 80776, fourni par l'utilisateur ; téléchargement direct bloqué) à partir de
  la face des plaques → `sources/Crochets P2 - bac d origine.stl`, `crochet()` l'importe ; **supports sous la tête**
  (accepté par l'utilisateur). P2 repose dessus comme sur l'original (contact, volume nul). Notice (étapes 1 et 5,
  vue de détail), README ; les 2 plaques à réimprimer dans Téléchargements.

- **2026-12-10** — Couvercle du refuge : **vis au lieu des clips** (demande de l'utilisateur) : vis de 2 mm
  autotaraudeuses à tête fraisée (`passage_fraise`, avant-trous Ø 1,7). Capot du ventilateur : pattes à clip remplacées
  par 4 vis M2 × 10 passées côté LED dans ses bossages ; boîtier de soudure : goupilles supprimées (STL 7 retiré),
  2 plots dans la cavité + 2 vis M2 × 10 côté LED ; cadre du plexi : bourrelet, rainure et encoches supprimés, 4 vis
  M2 × 8 dans 4 **colonnes d'angle** du corps (triangle de 16 mm, du fond au cadre) → **plexi aux coins coupés à 45°
  à 17 mm** ; pieds : ergots remplacés par 2 vis par pied (M2 × 10 branche du flanc, M2 × 12 branche du bout) dans les
  colonnes. Collisions revérifiées (volume nul), sans support hors petits trous horizontaux ; Téléchargements à jour.

- **2026-12-10** — Boîtier Reef Pi, étagère : les 2 modules relais et le Pi sont **vissés** (demande de l'utilisateur :
  vis comme ailleurs) au lieu d'être clipsés : 12 pions fendus remplacés par des plots pleins (`plot_vis`, même hauteur,
  pied évasé, avant-trou Ø 1,7), 12 vis M2 × 6 autotaraudeuses ; README, visserie et notice de montage (étapes 5-6,
  images) mises à jour.

- **2026-12-09** — Couvercle du refuge : plexi de **4 mm** (`plexi_ep = 4`, au lieu de 3 supposé) : cadre et rainure du clip
  1 mm plus loin du fond ; collisions revérifiées.

- **2026-12-09** — Couvercle du refuge : ventilateur de l'utilisateur **80 × 80 × 10** (au lieu de 25) : `vent = [80, 10]`,
  capot ramené à 99 × 99 × 18 ; collisions revérifiées.

- **2026-12-09** — Couvercle du refuge, 3e version : **tout tient sur le plateau** (« ça rentre pas » : refuge de
  181 × 161 à l'extérieur, avec un **rebord de 10 mm** en haut tout autour). Idée de l'utilisateur : pieds et côtés
  séparés. **Corps** de 179 × 162 × 23 sans montants (`corps()`), **4 pieds d'angle rouges** (`pied()`, repère monté :
  coin du rebord en (0, 0), son dessus à z = 0) : cornière en L de 3 mm (branches de 26 mm) qui emboîte le coin du
  corps et descend de 11 mm autour du coin du rebord, cale de 1,5 mm contre le bout du corps (179 centré sur 181),
  **bloc d'angle** triangulaire de 18 mm posé sur le rebord qui porte le corps (bas du corps à 11 mm, dessus à 34 :
  hauteurs du modèle d'origine), **ergots** de clip (Ø 3, 0,5 mm) dans des creux des parois du corps, bulles
  gravées. Pieds imprimés couchés sur la face extérieure de la branche y (2 droits + 2 en miroir dans un STL). Plexi
  172 × 155, cadre 174 × 157 ; décor, ventilateur et boîtier recadrés. STL renumérotés de 1 à 7 ; collisions
  vérifiées avec un refuge schématique (volume nul) ; surplombs : plafonds de gravure et départ des arrondis
  (< 1 mm) seulement. L'épaisseur réelle du rebord n'est pas connue : les pieds l'entourent avec 0,5 mm de jeu.

- **2026-12-09** — Couvercle du refuge, 2e version (demandes de l'utilisateur) :
  - **Plexi tenu par un cadre** rouge de 7 mm (choix de l'utilisateur parmi rainure / cadre / plexi plus haut) : le
    plexi reste posé sur les rebords, le cadre se clipse dessous (bourrelet de 0,8 mm dans une rainure triangulaire de
    1 mm des parois, haut à 45°) et cache sa tranche ; pas de colle, 2 encoches pour le déclipser. Le cadre fait
    186 × 162 (plus grand que le plateau, comme le couvercle).
  - **Ventilateur 80 × 80 × 25 en 12 V au centre** (`vent_uv`, choix de l'utilisateur) : grille d'aspiration dans le
    fond (anneaux et rayons courbes), fentes d'entrée d'air en pointe dans les 4 parois entre le fond et le plexi.
    **Capot-grille rouge** avec poisson-clown sur le moyeu, 4 pattes à clip aux coins (sans vis) : le ventilateur
    est pris entre le couvercle et le capot. Ses fils passent par la grille et l'espace des LED jusqu'au boîtier de
    soudure, en parallèle du ruban.
  - **Trou des fils Ø 10** (au lieu de 8) : le trou du fond du boîtier existait déjà (l'utilisateur ne l'avait pas
    vu).
  - Décor recadré autour du capot. « Sans support au max » : poissons et coraux **gravés au trait** de 1,2 mm
    (`decor_trait()`, `trait_grav`) au lieu de silhouettes pleines, donc des ponts de 1,2 mm au lieu de 30 mm sur
    la face du plateau.
  - STL renumérotés de 1 à 6 (cadre et capot ajoutés). Collisions vérifiées (volume nul), surplombs : seulement les
    plafonds des gravures.

- **2026-12-09** — **Couvercle du refuge** (`impression-3d/refuge/`, demande de l'utilisateur, d'après son modèle SketchUp
  `couvercle refuge.skp` du Bureau, cotes extraites par un script Ruby dans une 2e instance de SketchUp, copie dans
  `sources/`) : plateau 191 × 167 (plus grand que le plateau 180 : « reste sur 191 je vais me débrouiller »), parois de
  23 mm, 4 montants en L 20 × 20 jusqu'à 45 mm (l'angle à 46 ramené à 45), tablettes triangulaires à 32-34 mm portées
  par un gousset à 45°. Monté à l'envers de l'impression (fond = dessus, ruban LED dessous) : **rebords du plexi** tout
  autour, dessus à **10 mm du fond** (plexi 184 × 160 × 3 supposé, collé), dessous à 45° ; congé de 2 mm fond-parois,
  arête du plateau chanfreinée, entrée chanfreinée au bout des montants. **Décor gravé** en miroir sur la face du
  plateau (`decor()` : coraux, poisson-clown, chirurgien, chelmon, bulles, « REFUGE », modules de `decor.scad`).
  **Boîtier de soudure** 36 × 60 × 28 sur le dessus (`boite_uv` côté gauche vu de dessus), trou des fils Ø 8, tenu par
  **2 goupilles à clip** passées depuis la cavité (crochet fendu sous le couvercle), capuchon rouge à **embase GX-12 4
  broches** (éclairage refuge : 1 = −12 V, 2 = +12 V). Hypothèses par défaut (questions refusées) : plexi 3 mm,
  boîtier près d'un petit côté. Surplombs : seulement les plafonds de gravure (≈ 3 000 mm² de ponts à 0,6 mm) ;
  collisions vérifiées (volume nul). `make impression-3d`, Téléchargements « Couvercle refuge - à imprimer ».

- **2026-12-09** — Pause du **filtre à rouleau** (demande de l'utilisateur) : ajouté à `Equipment::PAUSABLE` (effet « aucune
  avance du papier »), donc mis en pause par « Changement d'eau » et bouton « Pause filtre à rouleau » (icône fa-film) dans les
  Actions rapides, avec ✕. Le cron, pendant la pause, passe en `state_97` sans lire le niveau et remet à zéro le début du
  niveau haut (le délai repart à la reprise). Durée `timer_filtre_rouleau` (25 min, migration 044, Configuration › Durées de
  pause). Routes pause/reprise, smoke E2E et README mis à jour ; test `testNoAdvanceDuringPauseAndHighLevelRestartsAfterIt`.

- **2026-12-08** — CI rouge sur PHPStan (`staticMethod.alreadyNarrowedType`) : retrait dans `PausesTest` de
  l'`assertSame` comparant les clés de `Equipment::PAUSABLE` et `PAUSE_EFFECTS` (constantes, donc toujours vrai) ;
  la correspondance reste vérifiée par PHPStan via `PAUSE_EFFECTS[$type]` dans `DashboardController`.
- **2026-12-08** — Boîtier de soudure du filtre (`11. Splice Box - P1`, demande de l'utilisateur) : la fente
  d'entrée 12 × 6 côté filtre devient un **trou Ø 4 en goutte** pour les 2 petits fils du flotteur (`trou_flotteur`) ;
  **trou Ø 6 en goutte sur le bout +y** (côté rouleau sale, `trou_moteur`, `moteur_x` 96 au droit des passe-câbles
  de la plaque) pour les fils du moteur (`goutte_y`) ; assert ; sans support. README et notice du filtre à jour.

- **2026-12-08** — **Entrée 12 V en GX-16 2 broches** au lieu du jack DC-022 (demande de l'utilisateur ; GX-16
  conseillée : ≈ 10 A, et seule embase 2 broches du boîtier, la fiche du 12 V n'entre dans aucun connecteur de la
  façade) : `prise_in` Ø 16,2 en goutte à u = largeur − 25 (x = 25, z = 22), `collerette` 22 ; vis du fond B
  35 → 46 (corps de l'embase, 28 mm derrière la paroi) ; asserts (tube du coin arrière, hauteur) ; corps de
  l'embase sans collision ; broche 1 = − 12 V, 2 = + 12 V, fiche femelle côté alimentation. Boîtier, assemblage,
  README, notice (plan, matériel, étape 3, schéma, images) et fiche de soudure (encadré page 2) à jour.

- **2026-12-07** — **Rallonge 2 en GX-12 7 broches** comme la rallonge 1 (demande de l'utilisateur ; embases 7 broches
  aussi côté rallonges) : `rallonge_2` complétée par 3 broches `NC` (5 à 7), même brochage que la rallonge 1
  (1 = GND, 2 = + 5 V, 3 à 7 = IN), `rangees` du scad (géométrie inchangée), tests (rallonges en 7 broches, GND / + 5 V
  en 1-2 ; groupes enfichables : 14 connecteurs 4 broches, les 2 rallonges), texte Détrompage, README, fiche de
  soudure régénérée. À acheter : 17 paires 4 broches, 4 paires 7 broches (réserve écumeur / bailling comprise).

- **2026-12-07** — **Gabarit de perçage imprimé** de la plaque à souder (demande de l'utilisateur : le guide en STL) :
  `gabarit_percage()` (piece `gabarit_percage`, `5. Gabarit percage plaque rouge.stl`, Makefile) : cadre de 5 mm +
  logement de 1,2 mm au jeu de 0,3 (coins dégagés), 4 trous guides Ø 2,6 aux `colonnes_plaque`, fenêtre, encoche,
  « FACADE » et « Ø 2,5 » gravés en miroir sur la face du plateau ; sans support (31 mm² de plafonds de gravure).
  Notice (pièces imprimées, étape 4) et Téléchargements mis à jour.

- **2026-12-07** — Boîtier Reef Pi : **4 colonnes pour une plaque à souder** au niveau de la carte en T (demande de
  l'utilisateur : 4 × 4 cm, taille adaptable) : plaque standard **4 × 6 cm** retenue, en travers, centrée sur l'axe
  de la carte en T, devant son support (`plaque` [60, 40], `plaque_trous` 56 × 36 à mesurer, `plaque_y` 38,
  `plaque_z` = dessous de la carte en T), colonnes Ø 8 à pied évasé moulées avec le fond, avant-trous pour vis de
  2 mm (comme la carte en T) ; `plaque_fantome()` dans les vues et l'assemblage ; asserts (GX-12, support,
  convertisseur, ventilateur, vis du fond, étagère) ; collisions vérifiées (contacts seulement) ; sans support
  (surplombs inchangés). STL du boîtier et assemblage régénérés.
  Puis notice de montage refaite (plan avec la plaque et ses colonnes, matériel, 4 vis M2 × 6, étape 4
  « Support, carte en T et plaque à souder », images 3 à 7 re-rendues, bornier de masse sur la plaque) et **guide de
  perçage 1:1** (`notices/guide-percage-plaque.pdf`, 2 gabarits, règle de contrôle, coordonnées des trous) ;
  Téléchargements : boîtier, notice, guide et fiche de soudure dans « Boîtier Reef Pi - à imprimer ».

- **2026-12-07** — **GX-12 4 broches partout** sauf la rallonge 1 (7) (demande de l'utilisateur, par économie : une
  seule référence). `Connectors` : type `NC` (« Non câblée », blanc) ; disposition choisie pour qu'une interversion
  soit sans danger : 12 V à 2 fils en 1 (−) / 2 (+), 3-4 libres ; contacts secs à 2 fils en 3 (entrée) / 4 (GND),
  1-2 libres (comme filtre et fuite) ; sondes DS18B20 1 = 3,3 V, 2 libre, 3 = DATA, 4 = GND ; osmolateur 1 = niveau
  OK, 2 libre, 3 = trop haut, 4 = GND. `rangees` du scad à 4 (la géométrie ne change pas), tests
  (`testPinLayoutMakesWrongPluggingHarmless`, lookalikes = un seul groupe de 15), texte Détrompage de la page,
  README du nourrisseur, fiche de soudure régénérée.

- **2026-12-07** — Fiche de soudure GX-12 (`boitier-reef-pi/notices/fiche-de-soudure-gx12.pdf` et
  `~/Downloads/Connecteurs GX-12 - fiche de soudure.pdf`) : **page 2 « Les relais »** ajoutée (demande de
  l'utilisateur) : relais 8 à 14 du boîtier (module avant IN1–IN4 = 8–11, arrière IN1–IN3 = 12–14, IN4 libre :
  répartition proposée), relais 1 à 7 des rallonges, GPIO BCM et broche physique, COM + 12 V / NO, connecteur et
  broche. Page 1 (vue d'ensemble) resserrée : la légende du bas était coupée. Remarque : les modules 4 relais bleus
  (SRD-05VDC) sont souvent actifs à l'état bas (optocoupleur, JD-VCC) alors que gpio.json a `active_low: false` :
  mesure de IN à faire avant de brancher (note sur la fiche).

- **2026-12-07** — Filtre à rouleau : **embase GX-12 4 broches sur le boîtier de soudure** (choix de l'utilisateur :
  embase directement sur l'appareil, sur le dessus du boîtier, pas sur la face arrière ; rien pour l'écumeur et le
  bailling pour l'instant). `splice-box.scad` : trou Ø 12,2 dans le capuchon (`gx_y = -20`, bossage Ø 22 × 1 dessous
  → 3 mm de plaque), poisson déplacé vers +y, trou de sortie Ø 6,5 du câble supprimé, `z_haut` 234 → 245 (cavité de
  25 mm sous la plaque, boîtier 35 × 80 × 58). Câble boîtier du Pi ↔ filtre : fiche femelle aux 2 bouts, broche à
  broche. Sans collision (fiche branchée comprise), sans support. Notice du filtre pas encore refaite.
- **2026-12-06** — **Supports des sondes de température imprimables sans support** (demande de l'utilisateur) : surplombs > 45° mesurés sur les STL (sens d'impression) 86 → ≈ 25 mm² (eau, ponts de 1 mm restants) et 72 → ≈ 5 mm² (air). Eau (imprimée sur le côté) : trou de la pince en goutte tronquée vers le haut d'impression (`pince_c_2d(…, goutte = true)`, `goutte_tronque` 0,8), lèvre haute de l'ouverture évasée à 45°, mâchoire épaissie par l'extérieur (`goutte_epais` 1,2). Air (imprimé debout, tête en bas) : pente à 45° sous chaque pince en C (`pince_pente()`, percée du trou du tube et fendue). Tube Ø 6 libre dans les pinces (intersection vide) ; asserts ajoutés ; encombrements inchangés.
- **2026-12-06** — **Boîtier Reef Pi réorganisé : le Pi se pose en dernier** (demande de l'utilisateur ; options proposées : boîtier rehaussé ≈ 146 × 114 × 128, bande arrière ≈ 146 × 173, réorganisation retenue, estimée 155 × 150 puis corrigée à 155 × 162 avant de dessiner : les borniers des cartes relais sont sur leurs grands côtés) : boîtier **164 × 165 × 103** (`largeur` 164, `profondeur` 164, 107 couvercle compris). L'étagère amovible (`4. Etagere relais et Pi rouge.stl`) porte les 2 cartes relais **l'une derrière l'autre, en travers** (`relais` [75, 55], `relais_x` 12, `relais_y` [38, 98], borniers devant / derrière par fentes ouvertes, entrées au milieu) et, à côté, le **Pi en long** sur 4 pions à clipser (tige fendue Ø 2,4, `entretoise_pi` 4 ; GPIO côté relais, fente de la nappe 7 × 60 où passe la fiche IDC ; USB-C vers le flanc droit, câble coudé par une fente, `usb_c_jeu` 9 ; microSD vers la façade, `pi_y0` 70) ; entraxe des trous des relais **68 × 48 mesuré** par l'utilisateur (`trous_relais`, 49 × 69 supposé avant) ; pions des relais et du Pi = un seul module `pion(d, entretoise, pied)`. Support GPIO sans colonnes (`3. Support GPIO rouge.stl`), carte en T sous la fente de la nappe (`support_x` calculé) ; ventilateur sous le Pi (`ventilo_centre` y 110), fentes d'entrée d'air du flanc droit au niveau du Pi (`fentes_pi`) ; vis du fond recalées ; décor des flancs à échelle fixe centré (`decor_echelle` 1,05). Asserts refaits (Pi / relais / fentes / butées / coins / support / vis du fond) ; collisions vérifiées (contacts seulement ; pions dans les cartes fantômes sans trous). **`assemblage.stl` / `.3mf` sans le couvercle** (demande de l'utilisateur). Notice de montage refaite (plan, vues, 7 étapes : relais à l'étape 5, « En dernier : le Raspberry Pi » à l'étape 6).
- **2026-12-06** — **Bac du filtre à rouleau imprimable sans support** (demande de l'utilisateur, plaques pas encore imprimées) : surplombs > 45° du STL ramenés de ≈ 5 200 à ≈ 60 mm² (petits ponts restants : haut tronqué du lamage des têtes de tige, logement de 1 mm de la butée) : dessous du bec à ≈ 48° (`z_bec_bas`), bourrelet des lèvres raccordé aux parois (`bourrelets()` : chanfrein à 45° dehors, congé presque vertical dedans, plus de dessous plat de 2,2 mm côté papier), pions des plaques, cales et bossages en goutte pointe en bas (`goutte_bas`, bossages coupés au plateau), trous des tiges, lamages et trou de la languette en goutte pointe en haut (`goutte_haut`), haut des fentes en pointe, dessous de la languette chanfreiné ; **trous des 4 plaques en goutte** comme les pions (au lieu d'une goutte tronquée sur les pions : meilleure solution, plaques réimprimables) ; collisions vérifiées (aucune avec les plaques, même volume qu'avant avec les pièces conservées).
- **2026-12-06** — Équerre du flotteur vertical (`7. Float Mount - P5`) : les 2 renforts sous la tablette dépassaient du bord de la tablette (pendaient dans le vide à l'impression, signalé par l'utilisateur) : rentrés vers le milieu (`nervure_x` 9, entre l'écrou du capteur et le bord) et coupés au contour de la tablette ; asserts (écrou, tête de vis, bout sous la tablette).
- **2026-12-06** — **2 modules 4 relais dans le boîtier Reef Pi** (oubliés, signalés par l'utilisateur avec photo) : d'abord tête en bas sous le couvercle (option choisie), puis, à la demande de l'utilisateur (« rien sur le couvercle, pour l'ouvrir facilement »), sur une **étagère amovible** (`4. Etagere relais rouge.stl`, `etagere_relais()`) posée sur 2 appuis à 45° des flancs (`etagere_z` 77), calée par 4 butées qui touchent le couvercle fermé (pas de loquet), sortie par le haut avec ses relais pour accéder au Pi ; cartes 75 × 55 relais vers le haut (`relais_x` 16 / 75, `relais_y` 33), clipsées sur 8 pions imprimés (tige fendue Ø 2,9, entraxe 49 × 69 supposé, `trous_relais`), fentes pour les fils ; convertisseur descendu (`alim5_z` 70 → 58, fentes `[48, 68]`) et ventilateur descendu (`ventilo_centre` z 78 → 52) ; asserts (GX-12, parois, coins, convertisseur, ventilateur, Pi, couvercle, butées) ; collisions vérifiées ; taille inchangée ; notice de montage refaite (étape 6 « Relais »).
- **2026-12-06** — **Notice de montage du filtre à rouleau** (demande de l'utilisateur) : `impression-3d/roller-filter-triangle/notices/notice-de-montage.pdf` (vues 3D des étapes rendues depuis l'assemblage, coupe du chemin du papier dessinée en SVG, 8 étapes, GX-12 n° 3, vérifications), lien dans le README du filtre ; placement du support et du clamp du moteur déduit de l'assemblage, à confirmer.
- **2026-12-06** — Boîtier des connecteurs **réduit** de 175 × 121 × 117 à **146 × 114 × 103** (demande de l'utilisateur, options 1 et 2 proposées) : GX-12 resserrés (entraxe 38 × 27,5 → **32 × 24**, « N broches » retiré de la façade : sur la fiche de soudure et la page), profondeur 120 → 113 (`recul_carte` 3, `gx_prof` 28 = embase + soudures derrière la façade, assert du support), Pi recalé entre le convertisseur et le ventilateur (`support_x` 74,5, `pi_y0` calculé, `pi_z` 48,5 : fiche USB-C entre les rangées 3 et 4, assert colonnes **ou** rangées), ventilateur à (75, 78), vis du fond et prise IN 12 V recalées, décor des flancs mis à l'échelle (`profondeur / 120`) ; collisions vérifiées. Notice de montage (`notices/notice-de-montage.pdf`) refaite à la nouvelle taille (plan, vues, textes) ; fiche de soudure inchangée.
- **2026-12-06** — Accueil : **bulle au survol du bouton « Changement d'eau »** (et au focus clavier, CSS seule, `.pause-pop`, mode sombre) qui liste ce qu'il met en pause (`Equipment::PAUSABLE` + effet `Equipment::PAUSE_EFFECTS`) et la durée de chaque pause (`Pauses::minutes()`, réglage `timer_<type>`, testé). Notices du boîtier ajoutées au dépôt : `impression-3d/boitier-reef-pi/notices/` (notice de montage, fiche de soudure GX-12).
- **2026-12-06** — Boîtier des connecteurs renforcé (demande de l'utilisateur) : façade 2 → **3 mm** (côtés, fond, couvercle déjà à 3,5, gardés), tubes des vis épaissis : coins du couvercle Ø 7 → 10, colonnes du Pi Ø 7 → 9 (pied Ø 15), entretoises de la carte en T Ø 7 → 8 (maximum du pied), plots du support Ø 6,5 → 9, plots du convertisseur Ø 8 → 10 ; Pi avancé de 1 mm (`pi_y0` 39) et support allongé de 1 mm (`support_p`) pour les pieds des colonnes ; couvercle régénéré (trous des coins décalés de 1 mm avec la façade) ; collisions vérifiées.
- **2026-12-06** — **Raspberry Pi dans le boîtier des connecteurs** (demande de l'utilisateur) : Pi 4 **nu, à plat au-dessus de la carte en T** sur 4 colonnes Ø 7 du support GPIO (`3. Support GPIO et Pi rouge.stl`, `pi_z` 58, `pi_y0` 40), GPIO au droit du connecteur de la carte (nappe en boucle courte), USB-C vers la façade entre les colonnes 2 et 3 de GX-12 (`support_x` 105) ; debout contre la paroi arrière (proposé d'abord) écarté : la fiche USB-C tombait sur la fiche de la nappe de la carte en T ; **ventilateur 40 mm 12 V en extraction sur le flanc droit** (choix de l'utilisateur), entrée d'air par les fentes du convertisseur (flanc gauche) ; pas d'ouverture USB / Ethernet (choix de l'utilisateur) ; prises OUT 12 V / OUT 5 V et fente de la nappe supprimées (seule « IN 12 V » au dos) ; `boitier-pi.scad` et ses STL supprimés ; asserts (Pi devant le connecteur de la carte, colonnes hors de la carte et des vis, USB-C entre les GX-12, Pi loin du convertisseur et du ventilateur) ; collisions vérifiées.
- **2026-12-06** — **Plaque de montage supprimée** (demande de l'utilisateur) : le **convertisseur 12 V → 5 V** est vissé dans le boîtier des connecteurs (flanc gauche, pattes sur 2 plots en goutte de 4 mm, M2 × 6 + rondelles, 8 fentes d'aération verticales dans le flanc) ; le **boîtier du Pi** est vissé debout **contre la paroi arrière, dehors** (fond contre la paroi, ventilateur vers l'extérieur, GPIO en bas au droit du support, `pose_pi()` / `sur_pi()`, 4 vis M2 × 20 dans la paroi + 4 plots intérieurs de 5 mm) ; fentes du fond du Pi supprimées (fond plein) ; la nappe sort du couvercle du Pi et fait demi-tour dessous jusqu'à la fente (`nappe_u` = `largeur − support_x`, nappe ≥ 20 cm) ; presse-étoupes remplacés par 3 prises jack en colonne à u = 155 (IN 12 V Ø 11 en bas, OUT 12 V, OUT 5 V) ; boîtier fixé au meuble par **4 vis à bois Ø 4** fraisées dans le fond (`vis_fond`, choix de l'utilisateur) ; `plaque.scad` → `ensemble.scad` (ensemble monté seulement), `6. Plaque noir.stl` et `scene_equerre` supprimés ; asserts (nappe, Pi hors des prises et de la fente, convertisseur entre GX-12 et prises) ; collisions vérifiées (contacts de volume nul seulement).
- **2026-12-05** — Filtre à rouleau : **boîtier de soudure** (`roller-filter-triangle/splice-box.scad`, choix de l'utilisateur : flotteur + moteur → câble 4 fils, côté vitre) à cheval sur le haut de P5 (cotes mesurées sur le STL : plaque 7,1 mm, trous 13,5 × 12,8 à y = ±24,85, z = 199,7), 2 goupilles imprimées, partie haute élargie au-dessus des plaques des supports de rouleau (x ≥ 96,2 jusqu'à z = 206), cavité + capuchon comme l'osmolateur ; passe-câbles à coller (×8 : 5 sur la paroi extérieure côté rouleau sale sous la lèvre, 3 sur la plaque du rouleau sale côté vitre, montrés dans l'assemblage ; trou Ø 8 dans les 2 plaques du rouleau sale dans l'axe des passe-câbles de la paroi, `pc_axe`, plaques à réimprimer) ; STL `11. Splice Box - P1 à P3`, `12. Cable Clip` ; sans collision dans l'assemblage.
- **2026-12-05** — Couvercle du boîtier du Pi : **framboise gravée supprimée** (demande de l'utilisateur ; module `framboise()` retiré de `decor.scad`, `use <decor.scad>` retiré de `boitier-pi.scad`).
- **2026-12-05** — Filtre à rouleau : **équerre du flotteur vertical** (`impression-3d/roller-filter-triangle/float-adapter.scad`, demande de l'utilisateur : même flotteur M10 que l'osmolateur au lieu du flotteur à 90° d'origine) : patte sur la face +y de la barre de `7. Float Mount - P1` (tenon dans le lamage 17 × 4,5 de la fente, cotes mesurées sur le STL), tablette percée M10, vis et écrou à molette imprimés (filet rond excentré Ø 12, pas 3) ; STL `7. Float Mount - P5 / P6 / P7` ; entretoises P4 retirées de l'assemblage ; réglage `flotteur_z` 68 → 135 (bascule 60 → 127, asserts : dans la fente, sous le déversoir, flotteur à ≥ 3 mm du papier en bas) ; sans collision avec P1, le bac et le papier.
- **2026-12-05** — Boîtier des connecteurs épaissi (demande de l'utilisateur) : parois, fond et couvercle de 2,4 / 2,4 / 2 à **3,5 mm** (façade inchangée à 2 mm pour les écrous des GX-12 ; encombrement extérieur inchangé) ; collisions boîtier / support GPIO / carte vérifiées (contacts de volume nul seulement). **Couvercle sans rebord de centrage** (plaque de 3,5 mm vissée aux 4 coins) pour l'imprimer **face gravée vers le haut** (gravure plus nette) : gravure et fraisures sur le dessus, plus de miroir, posé tel quel dans les assemblages ; poisson et textes aux tailles d'origine (essai à −40 % abandonné). **Boîtier du Pi** épaissi aussi : parois, fond et dessus de 2 / 2,5 / 2 à 3,5 mm, paroi renfoncée à 2 mm devant l'USB-C, les micro-HDMI et l'audio (`paroi_ports`, fiches enfoncées comme avant) ; `pi_z` 69 → 70,5 (oreilles du bas toujours à 2 mm de la plaque), GPIO du Pi à z = 18 (fente à 17,5, assert OK), 13,5 mm d'air devant le ventilateur (16 avant), vis des oreilles M2 × 14 → **M2 × 16** (4 mm dans l'équerre) ; collisions Pi / plaque / boîtier / convertisseur vérifiées. Plaque laissée à 4 mm (déjà le minimum demandé). Entraxe du convertisseur laissé à 51 mm (50 mesuré, rattrapé par le jeu des trous Ø 4, choix de l'utilisateur).
- **2026-12-04** — **Support de la carte GPIO en T** corrigé après impression (photos quadrillées de l'utilisateur `boitier-reef-pi/photo-carte-gpio-*.heic`, échelle prise sur le pas de 2,54 des broches) : entretoises Ø 7 percées Ø 2 (demande de l'utilisateur), entraxe 14,4, trous à 2,8 du bout ; appuis d'un seul morceau (appui et rebord étaient séparés de 1,1 mm) déplacés devant le connecteur gris (`connecteur_p` 9, `profondeur_barre` 13,7 : les rebords tombaient sur le connecteur qui déborde de la carte), rebord de centrage devant le bord avant de la barre. Fente de la nappe à l'arrière agrandie à 68 × 16 (fiche IDC avec serre-câble) et recentrée (`nappe_u` 97) entre le connecteur GPIO du Pi et celui de la carte ; puis **abaissée à la hauteur du connecteur GPIO du Pi** (`nappe_z` 62 → 17,5 : la nappe montait de 45 mm devant le ventilateur du couvercle), alignement largeur + hauteur vérifié par `assert` dans `plaque.scad` (`connecteurs_nappe()` renvoie aussi la taille de la fente).
- **2026-12-04** — `impression-3d/` réorganisé (demande de l'utilisateur) : les 5 dossiers au même format (README, sources, aperçus PNG, `stl/`, `svg/`) ; sources du boîtier Reef Pi (`boitier-connecteurs.scad`, `boitier-pi.scad`, `plaque.scad`, `decor.scad`, `svg/`) déplacées de la racine dans `boitier-reef-pi/`, STL renommés `1.` à `6.` avec la couleur ; STL du filtre à rouleau dans `stl/` (noms anglais conservés, `ICI = "stl/"`) ; osmolateur avec sa propre copie des SVG du poisson et photo renommée `photo-capteurs.avif` ; filtre à rouleau ajouté à `make impression-3d` ; `impression-3d/README.md` = sommaire, détail du boîtier dans `boitier-reef-pi/README.md`. STL régénérés identiques à l'octet près.
- **2026-12-04** — **Supports des sondes DS18B20** (`impression-3d/sondes-temperature/sondes.scad`, modules repris de `osmolateur.scad` par `use<>`, `make impression-3d` → `sondes-temperature/stl/`, noirs) : pince sur vitre de 8 mm, sonde (tube Ø 6 × 50) clipsée dans des pinces en C (Ø 6,1, ouverture 4,8), sans vis ni colle. **Eau** : à côté de l'osmolateur dans la décante, plaque jusqu'à −168 mm, pince en bas (pointe à 134 mm du fond, sous le déclenchement bas de l'osmolateur ; tube glissant pour descendre), câble sous 4 petits ponts puis tunnel au-dessus de la vitre, imprimé sur le côté (dessous des pinces en gousset à 45°). **Air** : petite pince discrète de 12 mm sur la vitre du fond de l'aquarium, sonde côté pièce pointe en haut, imprimée debout. Pas de boîte de soudure (demande de l'utilisateur).
- **2026-12-04** — **Support des capteurs de l'osmolateur** (`impression-3d/osmolateur/osmolateur.scad`, `make impression-3d` → `osmolateur/stl/`) : pince sur la vitre de 8 mm de la décante (vitre 340 mm, eau 150, capteur bas 140, haut 180), plaque côté eau avec 2 rainures en queue d'aronde, **sans vis** (demande de l'utilisateur : imprimé ou collé) : curseurs rouges bloqués par goupilles imprimées dans des trous tous les 5 mm = graduations de la règle (13-23 cm de niveau d'eau, `z_vis()`), petits ponts pour les fils (arches en trapèze à flancs à 45°), bloc « OSMO » + poisson-clown au sommet avec cavité de soudure à noyer de silicone, sortie Ø 7 côté extérieur. Capteurs ZP4510 supposés M10, bascule estimée 30 mm sous la tablette (`declenchement`, à vérifier). Collisions vérifiées. Capuchon rouge des soudures (rebord creux dans la cavité, collé par le silicone, poisson-clown à bandes gravé comme sur le bloc).
- **2026-12-04** — Couvercle du **boîtier du Pi** : **framboise gravée** (0,6 mm, pas de relief : face contre le plateau, choix de l'utilisateur) dans le coin libre du dessus entre la fente de la nappe, les fentes et le bout ouvert (`framboise_l` 14 mm, `framboise_xy`, tournée de 180° : à l'endroit Pi debout) ; module `framboise()` dans `decor.scad` (dessin maison, pas le logo officiel : 12 grains en quinconce séparés par des arêtes de 0,6 mm, 3 feuilles, queue). D'abord mise par erreur sur le couvercle des connecteurs, retirée.
- **2026-12-04** — STL du boîtier Reef Pi nommés avec la couleur à imprimer (demande de l'utilisateur ; `boitier noir`, `couvercle rouge`, `support_gpio rouge`, `pi_base noir`, `pi_couvercle rouge`, `plaque noir`, couleurs de l'ensemble monté ; `make impression-3d` les produit sous ces noms). Nourrisseur et filtre portaient déjà la couleur.
- **2026-12-04** — `impression-3d/roller-filter-triangle/` : noms de fichiers en anglais (demande de l'utilisateur ; polonais / français auparavant : `filter-triangle.scad`, `preview-*.png`, « - reprint » = pièces à réimprimer, noir / rouge → black / red), références mises à jour, assemblage régénéré identique à l'octet près.
- **2026-12-04** — Boîtier du Pi redessiné d'après celui de l'utilisateur (`impression-3d/boitier-reef-pi/boitier pi/` : `pi4_bottom.stl`, `TOPrpi4_fan_40mm.stl`, référence seulement, dossier supprimé par l'utilisateur le 2026-12-04, dans l'historique au commit `b9e56497`) en gardant le montage debout et les vis par l'arrière de l'équerre : ventilateur 40 mm **dehors** sur le dessus (trou Ø 38), couvercle bas (17 mm au-dessus de la carte), bout USB / Ethernet ouvert à 2 languettes, 8 fentes dans le fond **reprises dans l'équerre** (`pi_fentes_fond()`), vis du fond déplacées (y = 7,5 / 48,5) ; 16 mm d'air entre ventilateur et boîtier des connecteurs, collisions vérifiées (contacts de volume nul seulement). Puis équerre rehaussée de 74 à 81 mm (hauteur calculée d'après `pi_oreilles()`) : l'oreille du haut du boîtier du Pi était dans le vide ; oreilles percées de part en part et 4 avant-trous dans l'équerre (vis M2 × 14 couvercle + base + équerre) ; vis du fond (4 × M2 × 8 par l'arrière de l'équerre, plots `vis_plaque`) supprimées à la demande de l'utilisateur : les oreilles sont la seule fixation.
- **2026-12-04** — Câblage › Connecteurs : paires GX-12 standard pour les 16 connecteurs (plus d'embase femelle sous tension), connecteurs à repérer regroupés par nombre de broches seulement ; numéros 1 à 16 gravés sur la façade du boîtier (à reporter sur les câbles) et affichés sur la page, dans le même ordre (STL régénérés).
- **2026-12-03** — Dépendances mises à jour (`composer update` dans les contraintes : Symfony 7.4.24/25, Twig 3.31.1, PHPStan 2.3.7…) : `composer audit` passe de 32 avis (11 paquets, alertes Dependabot) à 0 ; condition redondante de `Reserves::roll()` relevée par PHPStan retirée.
- **2026-12-03** — **Nourrisseur à imprimer** (`impression-3d/feeder/`, `make impression-3d`) : disque doseur à 12 alvéoles traversantes (Ø 5 ≈ 0,13 ml, disque fin Ø 3,5 ≈ 0,06 ml) sous une trémie à entonnoir (≈ 150 ml, fenêtre côté vitre, vidage à 180° dans le trou de chute), motoréducteur **N20 12 V 10 tr/min** (1 alvéole / 0,5 s = plus petite portion de l'appli, sens indifférent), socle à pince pour vitre de **8 mm et 10 mm** (deux STL), tout sans support (dessous du socle en tronc de cône, trémie imprimée ouverture en bas), moteur logé debout dans le socle sous le disque (entré par-dessous, tenu par le bouchon), vue éclatée `apercu-eclate.png`, collisions vérifiées. Puis **version extérieure** (demande de l'utilisateur, contre l'humidité ; vitre de côté de 8 mm sans renfort) : corps côté pièce à ≈ 4 cm au-dessus du haut de la vitre, **potence** séparée (pince + tube Ø 16 / Ø 8 à 50°, bout coupé à 45° vers le bas, embout à méplat collé dans une prise inclinée sous le socle ; d'un seul tenant c'était imprimable ni debout ni à l'envers), sortie du câble côté pièce, **couvercle à godet de dessiccant** (fond à fentes, plafond à 45°) + **capuchon** au poisson-clown en relief (`feeder/svg/`) ; « AQUA » retiré ; essai d'un poisson enroulé sur la trémie abandonné (facettes non manifold).
- **2026-12-03** — Filtre à rouleau en triangle : **bord de déversement** comme le bac d'origine (paroi côté moteur, échancrure de 60 mm, crête 20 mm sous les lèvres = 125 mm, bec de 20 mm à dessous 45°, `*_deversoir`) ; seul le bac est à réimprimer (151 × 176 × 174), aucune collision nouvelle ; l'assemblage reprend les plaques exportées (`support_stl`)  ; dossier `roller-filter-triangle/` rendu autonome (`ORIG = "sources/"` : les 2 supports 113 mm d'origine, plaques régénérées à l'identique) et `impression-3d/roller-filter/` supprimé (copie des 28 STL d'origine dans `~/Downloads/filtr-automatyczny-…_files`, noir/ et rouge/).
- **2026-12-03** — Boîtier des connecteurs : presse-étoupes renommés « IN 12 V » / « IN 5 V », 2 embases jack DC 5,5 × 2,1 à visser au dos « OUT 12 V » / « OUT 5 V » (Pi et ventilateur, `jack_out_*`, filetage 12 mm d'après `img_2.png`) ; ventilateur du Pi passé en **40 × 40 × 10 mm 12 V** (entraxe 32, centré en y = 24 sur la carte pour ne pas mordre sur la fente de la nappe, `assert` dans `boitier-pi.scad`), alimenté par OUT 12 V.
- **2026-12-03** — Capteur de trop-plein du refuge sur GPIO 0 (coupe la pompe du refuge, rallumage manuel, migration 043, vérifié en local avec le faux GPIO) ; boîtier des connecteurs redessiné en 4 × 4 (16 GX-12, 175 × 121 × 117 mm, plaque inchangée).
- **2026-12-03** — Filtre à rouleau replié en triangle (`impression-3d/roller-filter-triangle/`, OpenSCAD) : bac en V 130 × 176 × 174 (V de 145 mm), rouleaux au-dessus (entraxe 182 pour un tuyau Ø 50 + un Ø 25 en quinconce entre eux, 280 mm hors tout au lieu de ≈ 356, décante 32 cm de profondeur max.), supports en 4 plaques plates collées sur 12 pions Ø 6 imprimés avec le bac (pas de vis métallique, demande de l'utilisateur) dont la tête est reprise des supports 113 mm ; toutes les autres pièces déjà imprimées conservées ; une seule butée, en bas de la paroi droite entre les têtes des tiges (à ±32 elle tombait derrière P5) ; ensemble monté `Assembly_triangle.stl` / `.3mf`, collisions vérifiées (attention : à l'export OpenSCAD fusionne les pièces conservées, vérifier leurs collisions entre elles à part).
- **Novembre 2026 (résumé ; le détail des 63 entrées est dans l'historique git, avant le commit du 2026-12-16)** :
  - 2 → 3 nov. : Docker local, sécurisation de l'ancien Pi (`.htaccess`, SSH, phpMyAdmin, MariaDB), montée PHP 8.5 /
    MariaDB 11.8, **refonte Symfony 7.4** (Twig, DBAL, Security, migrations SQL, planificateur unique), thème « Récif »,
    graphiques Chart.js, Makefile, e2e, **service GPIO permanent** (remplace les scripts Python), healthchecks et
    auto-redémarrage, PHPStan niveau 8, CI GitHub, HTTPS local `reef-pi.app.local` (Traefik en passthrough).
  - 28 nov. : prises / relais et câblage (modules JQC3F actifs à l'état haut, appareils sur GPIO ≥ 9, circuit 12 V),
    page Câblage en onglets, capteurs (cuve, fuite, page Capteurs et sens), sécurité chauffage, mails SMTP en base,
    notifications iPhone ntfy, filtre à rouleau, pompes doseuses, nourrisseur, mode nourrissage, pauses minutées,
    LED d'urgence virtuelle, API Home Assistant / Google, web app iPhone, Balling (Zoanthus), redémarrages, évaporation,
    mode sombre, **v4.1.0 front sans jQuery**, e2e en CI.
  - 29 nov. : **déploiement sur le nouveau Pi** (trixie 64 bits, Docker, watchdog, IP fixe), MariaDB en `TZ` Paris
    (relances en boucle corrigées), Tailscale, Home Assistant configuré, réserves (bidons, rouleau), santé du Pi.
  - 30 nov. : boîtier des connecteurs GX-12 imprimable et décor récifal gravé, page Câblage › Connecteurs.
