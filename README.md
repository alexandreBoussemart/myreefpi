# MyReefPi — supervision d'aquarium récifal

🇫🇷 Français · 🇬🇧 [English](README.en.md)

[![CI](https://github.com/alexandreBoussemart/myreefpi/actions/workflows/ci.yml/badge.svg)](https://github.com/alexandreBoussemart/myreefpi/actions/workflows/ci.yml)

Un **Raspberry Pi 4** caché sous le meuble d'un récifal de 150 L, et une application web qui le pilote :
températures, osmolateur, écumeur, pompes doseuses Balling, deux nourrisseurs, filtre à rouleau, 15 relais (7 prises 230 V et 8 sorties 12 V),
alertes mail et iPhone, Home Assistant et « Ok Google ». Tout est fait maison : le logiciel, le câblage et les boîtiers
imprimés en 3D.

![Tableau de bord](captures/01-dashboard.jpg)

<sub>Captures faites avec des données de démonstration (30 jours de mesures).</sub>

## En bref

| | |
|---|---|
| 🌡️ **Surveille** | eau, air et CPU du Pi, niveaux (osmolateur, cuve, écumeur, refuge, 3 bidons Balling), fuite, évaporation, espace disque, alimentation du Pi |
| ⚙️ **Pilote** | 15 relais. **7 prises 230 V** : brassage 1 et 2, une non attribuée, pompe du refuge, chauffage, écumeur, remontée. **8 sorties 12 V** : pompe de l'osmolateur, éclairage du refuge, moteur du filtre, 3 pompes doseuses, 2 nourrisseurs |
| 🧪 **Suit** | analyses d'eau (Ca, KH, Mg, densité, NO₃, PO₄, K) avec cibles et tendances, entretien, réserves des bidons et du rouleau de papier |
| 🔔 **Prévient** | voyant d'urgence dans la barre du haut de l'appli, To Do list, mails (rapport de 8 h, relances), notifications iPhone (heures calmes), Home Assistant, Google Home |
| 🛡️ **Protège** | sécurités matérielles : relais au repos si le Pi s'arrête, watchdogs de 3 à 15 s, coupure du chauffage, trop-plein du refuge |

## Visite guidée

### Tableau de bord

Actions rapides (pauses minutées, changement d'eau), suivi de l'entretien, calendrier de la semaine (repas, éclairage, entretien prévu),
une tuile d'état par équipement et toutes les prises, avec leur état réel.

| Températures sur 24 h | Appoint d'eau osmosée sur 30 jours |
|---|---|
| ![Températures](captures/03-temperatures.png) | ![Évaporation](captures/04-evaporation.png) |

![Calendrier et nourrissage](captures/05-calendrier.png)

![Prises sur relais](captures/06-prises.png)

### Analyses d'eau

Une carte par paramètre (cible, dernière valeur, tendance sur 7 jours) et un graphique par paramètre, avec les changements d'eau.

![Analyses d'eau](captures/07-analyses.jpg)

### Pompes doseuses Balling

Créneaux programmables, calibrage à l'éprouvette, niveau des bidons avec jours restants, et un onglet **Conseils** qui
recalcule les doses à partir des deux dernières analyses de Ca et de KH.

![Pompes doseuses](captures/08-doseuses.jpg)

### Nourrissage

Deux nourrisseurs (poissons et coraux). Avant chaque repas, le brassage est coupé, puis l'appli attend que l'eau se calme.

![Nourrissage](captures/11-nourrissage.jpg)

### Filtre à rouleau

Le papier avance quand le niveau monte, et on suit le rouleau restant. Le modèle 3D interactif est celui des pièces imprimées.

![Filtre à rouleau](captures/09-filtre-rouleau.jpg)

### Câblage

Le brochage GPIO, les prises, le circuit 12 V, les relais et les capteurs sont documentés dans l'appli, à partir de la même configuration que le code.

![Câblage GPIO](captures/10-cablage.jpg)

### Système

Santé du Pi (sous-tension, surchauffe), température du CPU, espace disque, journal, test des relais, capteurs en direct et planification des tâches.

![Température du Pi](captures/12-monitoring.png)

### Mode sombre et iPhone

L'appli s'installe sur l'écran d'accueil de l'iPhone et s'ouvre en plein écran. Elle est accessible de partout par Tailscale, en HTTPS. Le thème suit l'appareil.

| Sombre | iPhone | iPhone, sombre |
|---|---|---|
| ![Mode sombre](captures/02-dashboard-sombre.jpg) | ![iPhone](captures/13-mobile.png) | ![iPhone sombre](captures/14-mobile-sombre.png) |

## Matériel

- **Raspberry Pi 4** sous Raspberry Pi OS 64 bits, avec Docker.
- **Relais** : 7 modules 1 relais (JQC3F) pour les prises 1 à 7, et un module 8 relais (HW-281) pour les 8 sorties 12 V. Les prises 8 à 10 sont sans relais, toujours alimentées.
- **Sondes de température** DS18B20 (1-Wire), avec emplacement réservé pour des sondes pH / ORP (I²C).
- **Capteurs** : flotteurs, détecteur de fuite, et capteurs de niveau en contact sec.
- **Boîtier** imprimé en 3D, modélisé en OpenSCAD et paramétrique. Ses 17 connecteurs aviation GX-12 sont numérotés en façade, comme sur les câbles.

![Boîtier MyReefPi v2](impression-3d/boitier-myreefpi-v2/apercu.png)

Les pièces imprimées sont dans [`impression-3d/`](impression-3d/README.md) : boîtier, nourrisseur, filtre à rouleau, osmolateur et supports de sondes.

## Architecture

```mermaid
flowchart LR
    iPhone["iPhone / navigateur"] -->|HTTPS Tailscale| web
    HA["Home Assistant"] -->|MQTT| mqtt
    HA -->|"GET /api/etat (jeton)"| web
    subgraph Pi["Raspberry Pi 4 · Docker"]
        web["web<br/>Symfony 7.4 · PHP 8.5"]
        scheduler["scheduler<br/>tâches app:cron:*"]
        mqtt["mqtt<br/>pont Home Assistant"]
        gpio["gpio<br/>service Python"]
        db[("MariaDB 11.8")]
        web --- db
        scheduler --- db
        mqtt --- db
        web -->|TCP| gpio
        scheduler -->|TCP| gpio
        mqtt -->|TCP| gpio
    end
    gpio --> Relais["Relais 230 V / 12 V"]
    Capteurs["Flotteurs, fuite, sondes 1-Wire"] --> gpio
```

- **Un seul processus touche aux broches** : le service GPIO, en Python. Il garde l'état des relais et coupe tout seul les appareils 12 V qui ne sont plus confirmés (watchdog). Toute la logique métier est en PHP.
- **Un planificateur unique** remplace la crontab. Les fréquences se règlent depuis l'appli, et il se relance s'il se fige.
- **Stack** : Symfony 7.4 · PHP 8.5 · MariaDB · Doctrine DBAL · Twig · JavaScript natif · Chart.js · three.js · Python 3.13 · Docker.
- **Qualité** : CI GitHub à chaque push. Elle lance PHPUnit (200+ tests), PHPStan niveau 8, les lints Symfony, les tests du service GPIO et un test de bout en bout dans Docker.
- **Sécurité** :
  - connexion obligatoire, avec blocage après 5 essais ratés ;
  - jeton CSRF sur toutes les actions ;
  - requêtes SQL préparées ;
  - en-têtes HTTP de sécurité ;
  - API Home Assistant protégée par un jeton passé dans l'en-tête ;
  - phpMyAdmin accessible seulement depuis le Pi lui-même.

## Essayer en local

```bash
make up        # construit et démarre les conteneurs (GPIO simulé, Mailpit)
make migrate   # crée les tables
```

Ouvrir ensuite http://localhost:8080/ (identifiants `admin` / `admin`). `make` liste toutes les commandes.

## Pour aller plus loin

- [DOCUMENTATION.md](DOCUMENTATION.md) : toutes les fonctionnalités page par page, les commandes, la mise en production sur le Pi et le câblage.
- [CLAUDE.md](CLAUDE.md) : l'architecture détaillée, les conventions et l'historique des évolutions.
