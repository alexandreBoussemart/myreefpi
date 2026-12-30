# MyReefPi — reef aquarium controller

🇫🇷 [Français](README.md) · 🇬🇧 English

[![CI](https://github.com/alexandreBoussemart/myreefpi/actions/workflows/ci.yml/badge.svg)](https://github.com/alexandreBoussemart/myreefpi/actions/workflows/ci.yml)

A **Raspberry Pi 4** hidden in the cabinet of a 150 L reef tank, and a web app that runs it:
temperatures, auto top-off, protein skimmer, Balling dosing pumps, two feeders, roller filter, 15 relays (7 × 230 V outlets and 8 × 12 V outputs),
email and iPhone alerts, Home Assistant and "Hey Google". Everything is home-made: the software, the wiring and the
3D-printed enclosures.

![Dashboard](captures/01-dashboard.jpg)

<sub>Screenshots taken with demo data (30 days of readings). The app itself is in French.</sub>

## At a glance

| | |
|---|---|
| 🌡️ **Monitors** | water, air and Pi CPU temperature, levels (top-off, RO reservoir, skimmer cup, refugium, 3 Balling containers), leaks, evaporation, disk space, Pi power supply |
| ⚙️ **Controls** | 15 relays. **7 × 230 V outlets**: circulation pumps 1 to 3, refugium pump, heater, skimmer, return pump. **8 × 12 V outputs**: top-off pump, refugium light, filter motor, 3 dosing pumps, 2 feeders |
| 🧪 **Tracks** | water tests (Ca, KH, Mg, salinity, NO₃, PO₄, K) with targets and trends, maintenance, remaining dosing solution and filter paper |
| 🔔 **Alerts** | emergency indicator in the app's top bar, to-do list, emails (8 am report, reminders), iPhone notifications (quiet hours), Home Assistant, Google Home |
| 🛡️ **Protects** | hardware failsafes: relays fall back to their resting state if the Pi stops, 3 to 15 s watchdogs, heater cut-off, refugium overflow |

## Guided tour

### Dashboard

Quick actions (timed pauses, water change), maintenance tracking, a weekly calendar (feeding, lighting, scheduled maintenance),
a status tile per device and every outlet with its actual state.

| Temperatures over 24 h | RO top-off over 30 days |
|---|---|
| ![Temperatures](captures/03-temperatures.png) | ![Evaporation](captures/04-evaporation.png) |

![Calendar and feeding](captures/05-calendrier.png)

![Relay outlets](captures/06-prises.png)

### Water tests

One card per parameter (target, latest value, 7-day trend) and one chart per parameter, with water changes marked.

![Water tests](captures/07-analyses.jpg)

### Balling dosing pumps

Programmable time slots, calibration with a measuring cylinder, container levels with days remaining, and an **Advice** tab
that recalculates the doses from the last two Ca and KH tests.

![Dosing pumps](captures/08-doseuses.jpg)

### Feeding

Two feeders (fish and corals). Before each meal the circulation pumps are switched off, then the app waits for the water to settle.

![Feeding](captures/11-nourrissage.jpg)

### Roller filter

The paper advances when the water level rises, and the remaining roll is tracked.

![Roller filter](captures/09-filtre-rouleau.jpg)

### Wiring

The GPIO pinout, outlets, 12 V circuit, relays and sensors are documented in the app, built from the same configuration as the code.

![GPIO wiring](captures/10-cablage.jpg)

### System

Pi health (undervoltage, overheating), CPU temperature, disk space, log, relay test, live sensors and task scheduling.

![Pi temperature](captures/12-monitoring.png)

### Dark mode and iPhone

The app can be added to the iPhone home screen and opens full screen. It is reachable from anywhere through Tailscale, over HTTPS. The theme follows the device.

| Dark | iPhone | iPhone, dark |
|---|---|---|
| ![Dark mode](captures/02-dashboard-sombre.jpg) | ![iPhone](captures/13-mobile.png) | ![iPhone dark](captures/14-mobile-sombre.png) |

## Hardware

- **Raspberry Pi 4** running Raspberry Pi OS 64-bit, with Docker.
- **Relays**: 7 single-relay modules (JQC3F) for outlets 1 to 7, and one 8-relay module (HW-281) for the 8 × 12 V outputs. Outlets 8 to 10 have no relay and are always powered.
- **Temperature probes**: DS18B20 (1-Wire), with room reserved for pH / ORP probes (I²C).
- **Sensors**: float switches, leak detector and dry-contact level sensors.
- **Enclosure**: 3D-printed, parametric OpenSCAD model. Its 17 GX-12 aviation connectors are numbered on the front panel, like the cables.

![MyReefPi v2 enclosure](impression-3d/boitier-myreefpi-v2/apercu.png)

The printed parts are in [`impression-3d/`](impression-3d/README.md): enclosure, feeder, roller filter, top-off sensor mount and probe holders (documentation in French).

## Architecture

```mermaid
flowchart LR
    iPhone["iPhone / browser"] -->|HTTPS Tailscale| web
    HA["Home Assistant"] -->|MQTT| mqtt
    HA -->|"GET /api/etat (token)"| web
    subgraph Pi["Raspberry Pi 4 · Docker"]
        web["web<br/>Symfony 7.4 · PHP 8.5"]
        scheduler["scheduler<br/>app:cron:* tasks"]
        mqtt["mqtt<br/>Home Assistant bridge"]
        gpio["gpio<br/>Python service"]
        db[("MariaDB 11.8")]
        web --- db
        scheduler --- db
        mqtt --- db
        web -->|TCP| gpio
        scheduler -->|TCP| gpio
        mqtt -->|TCP| gpio
    end
    gpio --> Relais["230 V / 12 V relays"]
    Capteurs["Float switches, leak, 1-Wire probes"] --> gpio
```

- **A single process touches the pins**: the GPIO service, in Python. It keeps the relay states and switches off on its own any 12 V device that is no longer confirmed (watchdog). All the business logic is in PHP.
- **A single scheduler** replaces the crontab. Frequencies are set from the app, and it restarts itself if it hangs.
- **Stack**: Symfony 7.4 · PHP 8.5 · MariaDB · Doctrine DBAL · Twig · vanilla JavaScript · Chart.js · Python 3.13 · Docker.
- **Quality**: GitHub CI on every push. It runs PHPUnit (200+ tests), PHPStan level 8, the Symfony linters, the GPIO service tests and an end-to-end test in Docker.
- **Security**:
  - login required, locked after 5 failed attempts;
  - CSRF token on every action;
  - prepared SQL statements;
  - HTTP security headers;
  - Home Assistant API protected by a token sent in a header;
  - phpMyAdmin reachable only from the Pi itself.

## Try it locally

```bash
make up        # build and start the containers (simulated GPIO, Mailpit)
make migrate   # create the tables
```

Then open http://localhost:8080/ (login `admin` / `admin`). `make` lists every command.

## Learn more

These documents are in French:

- [DOCUMENTATION.md](DOCUMENTATION.md): every feature page by page, the commands, deploying to the Pi and the wiring.
- [CLAUDE.md](CLAUDE.md): detailed architecture, conventions and change history.
