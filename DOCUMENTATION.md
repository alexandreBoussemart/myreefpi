# MyReefPi · documentation

Documentation complète, page par page, et guide technique. Présentation et captures d'écran : [README](README.md).

Application de supervision et de pilotage d'un aquarium récifal (150 L) sur Raspberry Pi 4 : capteurs, prises sur relais, osmolateur, écumeur, pompes doseuses Balling, deux nourrisseurs (poissons et coraux), filtre à rouleau, alertes mail et iPhone, commande vocale « Ok Google ». Version **4.3.0**.

**Stack** : Symfony 7.4 · PHP 8.5 · MariaDB 11.8 · Doctrine DBAL · Twig · JavaScript natif (sans jQuery) · Python 3.13 (service GPIO) · Chart.js · Docker.

## Fonctionnalités

Toutes les pages se mettent à jour **sans rechargement** : états, prises, graphiques, journaux et historiques toutes les 5 s environ, capteurs chaque seconde. Un réglage en cours de saisie n'est jamais effacé.

### Accueil (tableau de bord)
- **To Do list** (titre, bordure et liseré du haut en rouge) : tâches signalées par les capteurs (cuve d'eau osmosée vide, fuite, refuge sur le point de déborder, filtre à rouleau bloqué, bidon Balling ou rouleau de papier bientôt vide, alimentation trop faible ou surchauffe du Pi, carte SD presque pleine) et entretiens en retard (analyses, changement d'eau, nettoyages).
- **Actions rapides** : interrupteur « Activer l'osmolateur » et boutons de pause minutée, chacun avec sa croix ✕ pour reprendre tout de suite.
  - **Pause écumeur**, **Pause osmolateur**, **Pause brassage**, **Pause pompe de remontée** : seules les pompes qui tournaient sont coupées, et seules elles sont rallumées à la fin. Pause refusée, avec un message, si les prises ne répondent pas.
  - **Pause filtre à rouleau** : le papier n'avance plus pendant la pause ; à la reprise, le niveau haut doit de nouveau durer le délai réglé avant une avance.
  - **Changement d'eau** : met les cinq en pause d'un coup ; au survol, une bulle liste ce qu'il met en pause et pour combien de minutes (durées réglées dans Configuration › Réglages).
  - Durées réglables, 25 min par défaut.
  - **Amorcer les pompes** : fait tourner les 3 pompes doseuses ensemble pendant 15 s (durée réglable dans Configuration › Réglages › Pompes doseuses, 1 à 120 s).
- **Suivi entretien** : jauges jusqu'au prochain rappel (tests, changement d'eau, nettoyages).
- **Calendrier & nourrissage** (un seul encart) : créneaux du jour des deux nourrisseurs (poissons, coraux ; fait, à venir, manqué, sauté), bouton « Désactiver les nourrisseurs automatiques aujourd'hui » (créneaux restants des deux nourrisseurs, reprise le lendemain) et « Rallumer maintenant » pendant le mode nourrissage, puis la semaine **en agenda** : pour chaque jour, son nom et sa date, une petite barre jour / nuit de 0 h à 24 h (éclairage de l'aquarium, 10 h → 22 h réglable dans Configuration › Réglages ; repas en points, trait rouge à l'heure actuelle), puis les repas dans l'ordre : repas des poissons (11 h, 16 h, 19 h 30 par défaut), des coraux (nourrisseur des coraux, lundi et jeudi à 19 h 30 par défaut, « + Coraux » quand ils mangent avec les poissons) et bactéries (lundi, à la main) avec le repas de 19 h 30, et l'**entretien** prévu ce jour-là (tests d'eau regroupés, changement d'eau, nettoyages, d'après la dernière fois et le délai réglé dans Configuration › Entretien) ; un entretien **pas fait à temps est reporté de jour en jour** sur aujourd'hui (« en retard de N j ») jusqu'à ce qu'il soit enregistré ; rien n'est affiché quand il n'y a rien à faire. Aujourd'hui : événements passés grisés, prochain encadré, état de chaque repas.
- **Tuiles d'état** de chaque équipement, en 3 lignes de 4 regroupées par type avec un fond léger commun (eau : osmolateur, cuve, refuge, fuite ; filtration et vie : écumeur, filtre, température, nourrissage ; dosage : pompes doseuses, bailling 1 à 3), colorées selon l'état : vert OK, corail pulsant en erreur, orange en pause, gris arrêté volontairement, « REPRISE » quand une pause vient d'être levée et que le cron n'a pas encore relu le capteur. Une tuile par capteur de bailling.
- **Graphiques** : températures de l'eau et de l'air sur 24 h (zone de confort, seuils, points hors limites), **appoint d'eau osmosée par jour** sur 30 jours (évaporation, lignes « habituel » et « anormal »).
- **Changement d'eau** : saisie du volume.
- **Contrôle des crons** : une tuile par tâche automatique surveillée, en bas de page.
- **Prises** (tout en bas, sous l'appoint d'eau osmosée et le changement d'eau) : les 10 prises sur relais, état réel et bouton marche / arrêt. La pastille « auto » signale une prise pilotée par un cron. La prise de l'**écumeur** (n° 6) est sa seule commande : elle bascule « Écumeur en marche », et le cron allume la prise si le godet est OK.

- Une adresse qui n'existe pas (page supprimée, faute de frappe) ramène à l'accueil.

### Barre du haut
- **LED d'urgence virtuelle** : rouge pulsante en cas d'erreur, rouge fixe s'il y a une tâche, verte sinon, avec une bulle listant les raisons. Relue toutes les minutes.
- **Horloge** avec soleil le jour, lune pendant l'éclairage du refuge.
- **Thème** ◐ : Auto (suit l'iPhone ou le Mac) → Sombre → Clair, mémorisé.
- **Actualiser** ⟳ (téléphone et appli de l'écran d'accueil, où Safari n'a pas de bouton) : recharge la page. Demande confirmation si des réglages modifiés ne sont pas enregistrés ; si MyReefPi ne répond pas, un message s'affiche et la page reste en place.

### Configuration (4 onglets)
- **Fonctions** : surveillance de chaque équipement, pause de toutes les tâches automatiques (enregistrés dès qu'on les bascule).
- **Réglages** :
  - températures min. et max. ;
  - éclairage du refuge (plage horaire, allumage automatique, « Allumer maintenant ») ;
  - éclairage de l'aquarium (heures d'allumage et d'extinction, pour la frise jour / nuit du calendrier) ;
  - pompes doseuses : durée de l'amorçage (bouton de l'accueil) ;
  - osmolateur : sécurité de durée max., appoint, débit de la pompe (10 L/min, 0,5 bar) ;
  - durées de pause (écumeur, osmolateur, brassage, remontée, filtre à rouleau).
- **Entretien** : rappels (jours), nettoyages (refuge, écumeur, pompes), températures et relecture des sondes, affectation des sondes eau / air, purge manuelle.
- **Notifications** :
  - mails : serveur SMTP, destinataires, mail de test, relance des alertes ;
  - **iPhone** (ntfy) : sujet, seuil, notification de test, **heures calmes** (22 h → 8 h : seules les alertes critiques sonnent, les autres arrivent sans son) ;
  - **criticité** de chaque source d'alerte ;
  - **Home Assistant / Google Home** : jeton, YAML prêt à copier pour « Ok Google, état aquarium » et pour la surveillance extérieure du Pi.
  - **MQTT · Home Assistant** : MyReefPi se connecte au broker Mosquitto de Home Assistant (adresse, port, identifiant, mot de passe jamais réaffiché) et y crée tout seul l'appareil **« Aquarium »** (découverte MQTT) :
    - **interrupteurs** : prises 1 à 7 (brassage 1 et 2, prise 3 non attribuée, pompe du refuge, chauffage, écumeur, pompe de remontée) et éclairage du refuge ; l'écumeur bascule « Écumeur en marche » comme le bouton de l'accueil ; les relais 12 V à coupure automatique (osmolateur, pompes doseuses, nourrisseurs, moteur du filtre) ne sont jamais exposés en interrupteurs ;
    - **boutons** : Nourrir les poissons / Nourrir les coraux (nombre de portions réglable, mode nourrissage compris), Changer le filtre (avance du papier), Amorcer les pompes (les 3 pompes doseuses) ;
    - **capteurs** : températures de l'eau et de l'air, état (OK / Tâches à faire / Erreur, avec la liste et la phrase en attributs), nombre d'erreurs et de tâches, « Problème » ;
    - état du pont (connecté, dernière commande) ; chaque commande reçue est notée dans le journal (« Home Assistant : … ») ;
  - **Commandes vocales** : la liste des phrases « Ok Google, … » (allume / éteins la pompe de remontée, active nourrir les poissons…), avec la façon d'en faire des phrases naturelles par une routine Google Home.

### Analyse d'eau
- Saisie des analyses (Ca, KH, Mg, densité, nitrates, phosphates, potassium) dans des cartes : cible, dernière valeur, état, jauge, tendance.
- Un graphique par paramètre, avec les changements d'eau en traits verticaux.
- Cibles : Ca 400-450 (idéal 420), **KH 8-10 (cible 9)**, Mg 1150-1400.

### Filtre à rouleau
- **Fonctionnement** :
  1. **Le papier s'encrasse** : l'eau passe moins bien et son niveau monte dans le filtre jusqu'au flotteur.
  2. **Confirmation** : le niveau doit rester haut **20 s** d'affilée (réglable), une vague ou un remous ne déclenche rien.
  3. **Avance** : le moteur tourne **5 s** (durée par défaut, réglable) et déroule du papier propre. Le flotteur est lu toutes les 5 s.
  4. **Attente** : 30 s pour laisser le niveau redescendre avant de relire le flotteur.
  5. **Sécurité** : après 3 avances sans retour au niveau normal, le filtre passe en erreur (rouleau vide ou bloqué) : alerte mail et iPhone, tâche dans la To Do list, et plus d'avance jusqu'au retour du niveau normal.
  6. **Moteur** : coupé par le service GPIO s'il n'est plus confirmé pendant 3 s (appli plantée), et coupé si le Pi est éteint (borne NO).
- État, bouton « Avancer maintenant », rouleau et réglages dans un seul bloc, historique en dessous (branchement : page Câblage).
- **Rouleau de papier** : longueur du rouleau (28 m par défaut) et longueur d'une avance (cm), bouton « Rouleau neuf posé » ; chaque seconde de moteur est comptée. Jauge des mètres restants, jours restants d'après les 7 derniers jours, alerte quand il reste 3 jours ou 10 %.
- **Marche manuelle** : boutons Start / Stop (2 min max., moteur coupé tout seul si la page se ferme).
- **Calibrer une avance** : Start fait tourner le moteur (chrono au dixième de seconde), Stop l'arrête (60 s max.), on saisit le papier sorti en cm : la durée de marche devient la **durée d'avance** (au dixième de seconde) et la vitesse du papier en est déduite.

### Pompes doseuses (3 moteurs 12 V, couleurs des produits Balling Zoanthus)
- **Programmation** : créneaux libres (heure, ml, jours), assistant « Répartir », dose manuelle (ml + Run), dosage automatique activable.
- **Calibrage** : amorçage, puis on choisit 50 ou 100 ml, Start, et Stop quand l'éprouvette atteint le trait (chrono au dixième, 5 min max.) : le débit est calculé et enregistré ; vérification sur 50 ml. Jamais de dose sans calibrage. Une seule pompe à la fois.
- **Conseils** (méthode Balling Zoanthus) :
  - **Réglages** : volume du bac (150 L), concentration des solutions 1 et 2 ; le Balling 3 n'a pas de réglage (même volume que le 1, il apporte le magnésium).
  - **Préparer 5 L de solution** (en haut de l'onglet Programmation) : 3 encarts côte à côte avec les quantités de chaque bidon (358 g de Zoa Calcium + 25 ml d'oligo-éléments 1 et 25 ml d'oligo-éléments 2 ; 420 g de Zoa Bicarbo + 25 ml d'oligo-éléments 3 ; 122 g de Zoa Mineral sans oligo-éléments) et les étapes.
  - **Dose de départ** : 20 ml pour 100 L par jour de chaque solution.
  - **Ajustement** : d'après les deux dernières analyses de Ca et de KH et les doses versées, l'onglet calcule la consommation et les ml/jour à programmer. Hausse plafonnée à 20 mg/l de Ca et 0,5 °dKH par jour. Balling 3 au même volume que le Balling 1.
  - **Magnésium** : suivi de la dernière analyse.
  - Le bouton « Répartir » prépare **4 doses par jour**, décalées de **30 min** entre les solutions.
- **Niveau des bidons** (sur chaque pompe) : capacité + bouton « Bidon rempli » ; chaque dose (et amorçage, calibrage, vérification) est déduite. Jauge, jours restants d'après le volume programmé, alerte quand il reste 5 jours ou 10 %.
- **Câblage** et **historique** (volumes versés par jour, dernières opérations).
- Sécurités : une pompe à la fois, 100 ml et 600 s max. par dose, créneau manqué rattrapé dans les 5 min seulement, watchdog de 3 s. Une dose interrompue n'est jamais recommencée : alerte avec le volume estimé.

### Nourrissage
- **Deux nourrisseurs** à moteur 12 V, présentés côte à côte avec la même interface : **poissons** (granulés, relais 14, liseré bleu) et **coraux** (nourriture en poudre, relais 15, liseré rouge corail). Pour chacun : créneaux du jour, « Nourrir maintenant », durée d'une portion (1 s par défaut pour les coraux), test d'une portion, créneaux (heure, portions, jours). En haut : créneaux du jour des deux, bouton « Désactiver aujourd'hui » et réglages du mode nourrissage, communs. Câblage : un schéma par nourrisseur ; historique avec la colonne « Nourrisseur ». Un seul interrupteur « Nourrissage automatique » pour les deux. Nourrisseur à imprimer fourni (`impression-3d/feeder/`, version coraux dans `stl/coraux/`) : disque doseur à 12 alvéoles et moteur N20 12 V 10 tr/min, **0,5 s = 1 alvéole** (≈ 0,06 ou 0,12 ml selon le disque).
- **Mode nourrissage** : à chaque repas, les pompes de brassage qui tournent sont coupées, puis **15 s d'attente pour que l'eau se calme** avant de distribuer (0 à 60 s réglables). Elles repartent seules au bout de 3 min (réglable). L'écumeur n'est pas coupé.

### Système (sous-onglets)
- **Monitoring** : **santé du Pi** (alimentation : sous-tension en ce moment ou depuis le démarrage ; température du CPU et bridage), **alimentation en direct** (relue chaque seconde : « Tension normale » / « SOUS-TENSION en ce moment », baisses de tension dans la dernière heure et depuis le démarrage du Pi, heure de la dernière, frise des 5 dernières minutes (une barre par seconde) et de la dernière heure (une barre par minute), remplies dès l'ouverture de la page ; pratique pour régler le convertisseur 5 V ; le Pi 4 ne mesure pas sa tension en volts, seulement « sous ~4,63 V ou non »), température du Pi, espace disque, dernière activité des crons.
- **Log** : journal, mails envoyés, changements d'eau (tableaux triables et filtrables).
- **Test relais** (prises et relais 12 V à bascule ; **chauffage et écumeur** : ici le bouton agit directement sur le relais et suspend l'automatisme 5 minutes après le dernier appui, puis la prise revient comme avant, bouton « Reprendre l'automatisme maintenant » ; puis encart **« Module 8 relais du boîtier »** : K1 à K8 avec l'appareil, IN / GPIO / broche du Pi, connecteur de sortie, état en direct et bouton **« Tester 1 s »** qui colle le relais une seconde puis le coupe, pour vérifier le câblage ; refusé si l'appareil est déjà en marche), **Capteurs** (contact lu en direct, état, sens réglable de chaque capteur), **Liste crons** (expression modifiable, activation, dernière exécution, bouton Run).

### Câblage et schéma
- **Câblage** : GPIO (connecteur du Pi), prises (2 rallonges), connecteurs du boîtier, bus I²C réservé aux futures sondes pH / ORP / salinité (sans connecteur en façade).
- **Câblage › Connecteurs** : les 16 connecteurs aviation GX-12 en façade du boîtier, **numérotés de 1 à 16** comme sur la façade imprimée (numéro à reporter sur chaque câble) (rallonges 1 et 2, pompe osmolateur, éclairage refuge, filtre à rouleau, pompes doseuses, nourrisseur des poissons, détecteur de fuite, capteurs osmolateur, réserve d'eau osmosée, bailling, écumeur, trop-plein du refuge, sondes de température eau et air, nourrisseur des coraux (n° 11, ex-sondes pH / ORP / salinité)) : dessin de la face avec la couleur de chaque broche, tableau broche par broche (côté boîtier : broche du Pi / relais / alimentation ; côté appareil : fil).

### Automatismes et sécurités
- **Osmolateur** : remplissage, appoint après niveau atteint, sécurité de durée max. (pompe à vide), flotteur « trop haut », watchdog de 15 s sur la pompe.
- **Écumeur** : coupé si le godet est plein ou si le niveau d'eau est trop haut.
- **Cuve d'eau osmosée** vide : alerte et tâche (l'osmolateur continue normalement). Flotteur sur GPIO 1 (broche 28, masse broche 34).
- **Bailling** : surveillance des 3 réservoirs.
- **Détecteur de fuite** : alerte critique.
- **Trop-plein du refuge** : flotteur anti-débordement (GPIO 0, broche 27, masse broche 9). S'il se déclenche, la pompe du refuge (prise n° 4) est coupée tout de suite, et recoupée tant que le niveau reste haut, même si on la rallume ; alerte critique (mail, iPhone) et tâche dans la To Do list. Elle n'est **pas rallumée automatiquement** (l'écoulement est sans doute bouché) : une fois le niveau redescendu, la tuile reste en erreur « pompe toujours coupée » jusqu'à ce qu'on rallume la prise n° 4 depuis l'accueil. Surveillance activable (Configuration › Interrupteurs), sens du flotteur réglable (page Capteurs). Sur le Pi : `force_eeprom_read=0` dans `/boot/firmware/config.txt` (GPIO 0 sert normalement à lire l'EEPROM d'une carte HAT).
- **Sécurité chauffage** : relais coupé au-dessus de la température max., rallumé 0,5 °C en dessous (même si le service GPIO a eu une panne entre-temps).
- **Éclairage du refuge** en plage horaire.
- **Suivi de l'évaporation** : durée de chaque remplissage de l'osmolateur. Alerte chaque matin si l'appoint de la veille est anormal (plus du double de l'habitude : fuite ? ; nul : osmolateur bloqué ?).
- **Redémarrage** du Pi (coupure de courant) ou du service GPIO : une seule notification quand tout est de nouveau en route, ou la liste de ce qui ne marche pas au bout de 5 minutes (une fuite, un débordement ou une eau trop chaude alertent tout de suite) ; les pauses en cours sont réappliquées.
- **Espace disque** : alerte à partir de 85 % de la carte SD.
- **Santé du Pi** (surveillée toutes les 2 s, sous-tension signalée 24 h) : alerte en cas de sous-tension (alimentation trop faible, cause de plantages et de cartes SD abîmées) ou de surchauffe (bridage, CPU à 80 °C).
- **Réserves** (chaque heure) : alerte quand un bidon des pompes doseuses ou le rouleau du filtre est bientôt vide.
- **Purge** chaque nuit (températures et journaux de plus de 30 jours) ; **sauvegarde** chaque nuit à minuit : zip de la base + fichiers de configuration (`config.json`, `pi.env` du Pi, `gpio.json`, dans `config/` du zip), envoyé par mail (30 jours conservés dans `var/backup`). ⚠ Le mail contient donc les mots de passe de l'appli : boîte mail à protéger.
- **Mails** : alertes (réessayées chaque minute si le réseau est coupé), relances, rappel de 19 h, rapport de 8 h, anti-spam (plus de 10 mails en 2 min ⇒ envoi coupé).
  Tous ont la même présentation (claire ou sombre selon l'appareil) : ce qui se passe, depuis quand, quoi faire, et un bouton vers la bonne page de l'appli. Couleur selon le type : **rouge** alerte critique, **orange** alerte importante (criticité réglée dans Configuration › Notifications), **vert** retour à la normale et redémarrage réussi, **bleu** rapport de 8 h, **violet** choses à faire (rappel de 19 h, entretien, analyses), **gris** information, sauvegarde, mail de test.
  Le bouton ouvre la dernière adresse utilisée pour se connecter à l'appli ; une adresse en `https` (Tailscale) est gardée de préférence.

### Accès
- Connexion obligatoire, mémorisée 30 jours ; 5 essais ratés ⇒ blocage de 15 min ; jeton CSRF sur toutes les actions.
- En-têtes de sécurité HTTP sur toutes les réponses (`nosniff`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`), version d'Apache masquée ; corps des mails des logs nettoyé (balises de mise en forme et `style` seulement).
- Fichiers statiques versionnés (`?v=` = date de modification, `App\Asset\MtimeVersionStrategy`) et mis en cache un an par le navigateur.
- **Web app iPhone** : Safari › Partager › Sur l'écran d'accueil (icône poisson-clown, plein écran). Accès de partout, en HTTPS, par **Tailscale** : **https://myreefpi.tailb43714.ts.net/** (appli Tailscale connectée sur l'iPhone ; installer la web app depuis cette adresse). Chez soi : http://192.168.1.16/ ou http://myreefpi.local/ (les anciennes adresses en `/aqua/` marchent toujours).
- **API Home Assistant** en lecture seule (`/api/etat`, jeton dans l'en-tête `Authorization: Bearer …` uniquement : un jeton passé dans l'adresse est refusé, il finirait dans les logs d'Apache) : phrase lue par Google Home.
- **Pont MQTT** (conteneur `mqtt`, `bin/console app:mqtt:bridge`) : prises, actions et capteurs dans Home Assistant, commandes vocales Google ; `make logs-mqtt` / `make pi-logs-mqtt`. En local, un broker Mosquitto de test tourne dans le conteneur `mosquitto` (adresse du broker : `mosquitto`).

## Démarrage rapide (local)

Prérequis : Docker Desktop, `make`, Python 3 (pour le test de bout en bout uniquement).

```bash
# dump de la base (optionnel) : fichier .sql à placer dans docker/db/ (ignoré par git)
make up            # construit et démarre tous les conteneurs
make migrate       # applique les migrations SQL
```

**HTTPS local** (`https://myreefpi.app.local`) : passe par un Traefik local (réseau Docker externe `traefik`, ports 80/443) qui relaie le TLS jusqu'à Apache. Une fois pour toutes :

```bash
make certs                                                     # certificat mkcert (docker/certs/, non versionné)
sudo sh -c 'printf "127.0.0.1 myreefpi.app.local\n::1 myreefpi.app.local\n" >> /etc/hosts'
```

| Service | URL |
|---|---|
| Application | **https://myreefpi.app.local/** (ou http://localhost:8080/) — identifiants **admin / admin** |
| phpMyAdmin | http://localhost:8081 |
| Mailpit (mails interceptés) | http://localhost:8025 |
| MariaDB | `localhost:3307` (root / root, base `myreefpi`) |

En local, le GPIO est simulé : un faux `RPi.GPIO` lit les entrées dans `docker/gpio/<pin>` (ex. `echo 0 > docker/gpio/24` = osmolateur en manque d'eau) et trace les sorties dans `var/log/gpio-fake.log`. `make gpio` affiche l'état des relais et des capteurs. Les sondes de température sont factices (`docker/sensors/`).

## Commandes

`make` affiche la liste complète.

| Commande | Rôle |
|---|---|
| `make up` / `make down` / `make restart` | démarrer / arrêter / redémarrer web + planificateur |
| `make reset` | ⚠ supprime la base locale, réimporte le dump et applique les migrations |
| `make logs` / `make logs-web` | logs du planificateur (crons) / d'Apache |
| `make shell` | shell dans le conteneur web |
| `make migrate` | applique les migrations `migrations/*.sql` |
| `make cron n=osmolateur` / `make crons` | lance un cron à la main / liste des crons |
| `make console c="debug:router"` | commande Symfony quelconque |
| `make composer c="require foo/bar"` | Composer |
| `make cc` | vide le cache Symfony |
| `make gpio` / `make logs-gpio` | état des relais et capteurs (`make gpio a="on refuge_eclairage"` pour piloter) / logs du service GPIO |
| `make test` | tests unitaires PHP et Python |
| `make stan` / `make lint` | analyse statique PHPStan (niveau 8) / lints Twig, YAML et conteneur |
| `make e2e` | test de bout en bout, puis suppression des données qu'il a créées |
| `make e2e-ci` | test de bout en bout dans un environnement neuf, comme la CI GitHub |
| `make css` / `make css-watch` | compile le SCSS (Dart Sass + Autoprefixer) |
| `make notices` | régénère depuis le code les notices PDF : fiche de soudure GX-12 + plan des broches du Pi et guide de perçage (`impression-3d/boitier-myreefpi/notices/`), notice de montage du boîtier v2 (`impression-3d/boitier-myreefpi-v2/notices/`) ; générateurs dans `scripts/tools/pdf/` (conteneur web démarré, Docker, Google Chrome) |
| `make impression-3d` | régénère les STL des dossiers d'`impression-3d/` (boîtier MyReefPi v1 et v2, filtre à rouleau, nourrisseur, osmolateur, sondes de température), chacun dans son sous-dossier `stl/` avec l'ensemble monté `assemblage.stl` / `.3mf` (OpenSCAD dans Docker) |
| `make db` / `make pma` / `make mail` | client MariaDB / phpMyAdmin / Mailpit |
| `make deploy` | depuis le Mac : vérifie le `config.txt` du Pi (ligne `gpio=` des relais, `force_eeprom_read=0`) et demande confirmation si le brochage change, puis met à jour le Pi par SSH (`make pi-deploy` ; planificateur arrêté pendant la mise à jour puis démarré une seule fois : une seule notification) ; `SKIP_DEPLOY_CHECKS=1` pour passer outre |

## Organisation

```
config/          configuration Symfony (security, services…) et brochage GPIO (gpio.json)
src/
  Command/       commandes console : crons (app:cron:*), migrations, planificateur
  Controller/    pages (accueil, configuration, analyse, pompes doseuses, nourrissage, filtre, système, câblage…)
  Domain/        équipements, relais, câblage GPIO, niveaux, criticité des alertes
  Repository/    accès BDD (Doctrine DBAL, sans ORM)
  Scheduler/     planificateur unique (remplace la crontab)
  Service/       sondes, relais, pauses, dosage, nourrissage, conseils Balling, évaporation, graphiques, sauvegarde…
templates/       vues Twig
public/build/    CSS compilée, app.js (script commun), graphiques
scripts/         service GPIO permanent (Python)
migrations/      migrations SQL (appliquées par app:db:migrate)
assets/src/scss/ base.scss (socle) + reef.scss (thème « Récif », mode sombre) → public/build/css
docker/          image PHP (dev/prod), config locale, faux GPIO, sondes factices, base de test CI
tests/           tests unitaires (Unit/, Python/) et de bout en bout (E2E/)
```

## Matériel (GPIO)

Un seul processus touche aux broches : le **service GPIO** (`scripts/gpio_service.py`, conteneur `gpio`). Il lit les capteurs et pilote les relais à la demande de l'application PHP, qui contient toute la logique (`src/Domain/Levels.php`, crons `app:cron:*`). Brochage : `config/gpio.json`, schémas sur la page **Câblage**.

Sécurités :
- au démarrage et à l'arrêt du service, tous les relais sont mis **au repos** (état d'un Pi éteint) : prises NC alimentées (brassage, remontée, chauffage…), appareils 12 V coupés ;
- watchdogs : la pompe de l'osmolateur est coupée sans confirmation pendant 15 s, les pompes doseuses, les deux nourrisseurs et le moteur du filtre au bout de 3 s ;
- en cas d'erreur, le cron osmolateur coupe la pompe avant toute autre action ;
- auto-contrôle du service et du planificateur (relancés par Docker s'ils se figent).

### Impression 3D : boîtiers
Tout s'imprime sur un plateau de 180 × 180 : **boîtier des connecteurs** avec tout dedans : façade aux 16 connecteurs GX-12 nommés, couvercle vissé gravé « MyReefPi » avec le poisson-clown, support de la carte d'extension GPIO en T qui porte aussi le **Raspberry Pi 4 nu** à plat au-dessus d'elle (nappe courte, USB-C alimenté par le convertisseur), **convertisseur 12 V → 5 V 5 A** vissé sur le flanc gauche sous des fentes d'entrée d'air, **ventilateur 40 mm 12 V** en extraction sur le flanc droit, une seule prise au dos (« IN 12 V »), fixé au meuble par 4 vis à bois dans le fond. Décor récifal repris du site : poissons (chirurgiens bleu et jaune, chelmon, poisson-clown), coraux et algues, gravés en creux sur les flancs du boîtier (sans support). Aussi : **support des capteurs de l'osmolateur** sur la vitre de la décante (hauteur réglable sans vis, règle en cm de niveau d'eau, boîte de soudure) et **supports des sondes de température** DS18B20 (eau dans la décante, air sur la vitre du fond, clipsées sans vis). **Boîtier v2 compact** (`impression-3d/boitier-myreefpi-v2/`) : 150 × 80 × 102 mm (≈ 1,2 L au lieu de 2,9), 17 GX-12 (le 17ᵉ pour les sondes I²C) dans le fond imprimé avec leur numéro seul, entrée 12 V en GX-16 sur le flanc droit, module 8 relais derrière les connecteurs puis platine amovible avec le Pi, le convertisseur et une demi-plaque à souder, ventilateur sur le couvercle arrière, sans carte en T, posé sur une étagère. STL prêts à imprimer, ensemble monté à visualiser (`assemblage.3mf`), visserie et montage : [`impression-3d/`](impression-3d/README.md).

**Nourrisseur automatique** (`impression-3d/feeder/`) : **en forme d'œuf** (Ø 75, ≈ 10 cm de haut : socle arrondi dessous, trémie noire avec décor récifal en relief, couvercle en dôme rouge), trémie de ≈ 53 ml à fond en entonnoir, fixée sur le socle par un **verrou quart de tour** (3 ergots, rampe et clic, un seul sens de pose, index ▼ et cadenas 🔓 → 🔒 gravés, bague de prise rouge cannelée), disque doseur à 12 alvéoles (Ø 5 ou Ø 3,5 pour de très petites quantités) entraîné par un motoréducteur N20 12 V 10 tr/min (une alvéole toutes les 0,5 s), tout le nourrisseur hors de l'aquarium, côté pièce (seul le bout d'un tube de descente incliné passe au-dessus de l'eau, contre l'humidité), potence à pince pour vitre de 8 mm ou de 10 mm collée sous le socle, couvercle à chambre de dessiccant centré sur une portée conique avec détrompeur, capuchon au poisson-clown en relief, tout imprimable sans support ; moteur sans polarité à respecter, branché sur le connecteur « NOURRISSEUR ». **Version coraux** (`stl/coraux/`, 2e nourrisseur pour la nourriture en poudre, connecteur « CORAUX ») : mêmes pièces, avec un **corail en relief sur le capuchon** à la place du poisson-clown, un **corail gravé sur le socle** à côté des cadenas pour ne pas confondre les deux socles, et le disque fin (alvéoles Ø 3,5).

## Planification des tâches

Un seul processus, le service `scheduler` (`app:scheduler:work`), exécute toutes les commandes `app:cron:*`. Leur fréquence (expression cron) se règle depuis **Système › Liste crons**, où une tâche peut aussi être lancée à la main.

## Production sur le Raspberry Pi

En service sur **http://192.168.1.16/** (Raspberry Pi 4, Raspberry Pi OS 64 bits « trixie » + Docker, appli dans `~/myreefpi`). L'accès au GPIO passe par `rpi-lgpio` et `/dev/gpiochip0`. Paquets : `docker.io docker-compose docker-buildx make git` ; `/boot/firmware/config.txt` : watchdog, lignes `gpio=…=op,dl` (relais 1-7) et `gpio=…=op,dh` (relais 8-15, module 8 relais actif à l'état bas) (page Câblage), `enable_uart=0`, `dtparam=spi=off`, `dtoverlay=w1-gpio`, et `console=serial0` retiré de `cmdline.txt`.

```bash
cp config.json.sample config.json                  # BDD (host "db"), SMTP, utilisateur
cp docker/pi/pi.env.sample docker/pi/pi.env        # APP_SECRET, mot de passe root MariaDB
make pi-up                                         # docker compose -f docker-compose.pi.yml up -d --build
make pi-migrate
```

Mises à jour suivantes : `make deploy` depuis le Mac (ou `make pi-deploy` sur le Pi). Le mot de passe de connexion se génère avec `bin/console security:hash-password`. Accès à distance : Tailscale installé sur le Pi (`tailscale serve --bg 80`, https://myreefpi.tailb43714.ts.net/). Restent à configurer : notifications iPhone, Home Assistant, calibrages (pompes doseuses, nourrisseur, sens des flotteurs).

> **phpMyAdmin** du Pi n'écoute que sur le Pi lui-même (`127.0.0.1:8081`) : depuis le Mac, `ssh -L 8081:localhost:8081 pi@192.168.1.16` puis http://localhost:8081.

> `config.json`, `docker/pi/pi.env` et les dumps SQL contiennent des secrets : ils sont ignorés par git et ne doivent jamais être commités.

## Qualité

CI GitHub à chaque push : PHPUnit, PHPStan niveau 8, lints Symfony, tests du service GPIO (Python) et test de bout en bout dans Docker. Dependabot propose chaque semaine les mises à jour des dépendances PHP.

## Documentation détaillée

`CLAUDE.md` contient l'architecture, les conventions, les choix techniques et l'historique des évolutions.
