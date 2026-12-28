<?php

namespace App\Domain;

/**
 * Câblage du connecteur GPIO 40 broches du Raspberry Pi 4 (numérotation BCM).
 * Source de la page « Câblage GPIO » ; tests/Unit/GpioWiringTest.php vérifie la cohérence avec config/gpio.json
 * (brochage utilisé par le service GPIO scripts/gpio_service.py).
 */
final class GpioWiring
{
    public const TYPE_POWER_3V3 = 'power-3v3';
    public const TYPE_POWER_5V = 'power-5v';
    public const TYPE_GROUND = 'ground';
    public const TYPE_GPIO = 'gpio';
    public const TYPE_ONEWIRE = 'onewire';
    public const TYPE_SENSOR = 'sensor';
    public const TYPE_RELAY = 'relay';
    public const TYPE_I2C = 'i2c';

    /**
     * Bus I²C réservé aux futures sondes pH / ORP / salinité (cartes isolées type Atlas EZO) : broche => fil. Plus de
     * connecteur en façade (repris par le nourrisseur des coraux) : à faire sortir du boîtier le jour où les sondes arrivent.
     */
    public const PROBE_CONNECTOR = [
        3 => 'SDA (données I²C)',
        5 => 'SCL (horloge I²C)',
        17 => '+ 3,3 V',
        9 => 'GND',
    ];

    /** broche physique => [nom, numéro BCM ou null] */
    public const HEADER = [
        1 => ['3V3', null], 2 => ['5V', null],
        3 => ['GPIO 2 (SDA)', 2], 4 => ['5V', null],
        5 => ['GPIO 3 (SCL)', 3], 6 => ['GND', null],
        7 => ['GPIO 4', 4], 8 => ['GPIO 14 (TXD)', 14],
        9 => ['GND', null], 10 => ['GPIO 15 (RXD)', 15],
        11 => ['GPIO 17', 17], 12 => ['GPIO 18', 18],
        13 => ['GPIO 27', 27], 14 => ['GND', null],
        15 => ['GPIO 22', 22], 16 => ['GPIO 23', 23],
        17 => ['3V3', null], 18 => ['GPIO 24', 24],
        19 => ['GPIO 10 (MOSI)', 10], 20 => ['GND', null],
        21 => ['GPIO 9 (MISO)', 9], 22 => ['GPIO 25', 25],
        23 => ['GPIO 11 (SCLK)', 11], 24 => ['GPIO 8 (CE0)', 8],
        25 => ['GND', null], 26 => ['GPIO 7 (CE1)', 7],
        27 => ['GPIO 0 (ID_SD)', 0], 28 => ['GPIO 1 (ID_SC)', 1],
        29 => ['GPIO 5', 5], 30 => ['GND', null],
        31 => ['GPIO 6', 6], 32 => ['GPIO 12', 12],
        33 => ['GPIO 13', 13], 34 => ['GND', null],
        35 => ['GPIO 19', 19], 36 => ['GPIO 16', 16],
        37 => ['GPIO 26', 26], 38 => ['GPIO 20', 20],
        39 => ['GND', null], 40 => ['GPIO 21', 21],
    ];

    /**
     * Branchements : broche physique => détail.
     * gpio = nom de l'entrée ou du relais dans config/gpio.json (vérifié par test).
     */
    public const CONNECTIONS = [
        1 => ['type' => self::TYPE_POWER_3V3, 'label' => 'Alimentation sondes DS18B20', 'detail' => 'VDD des sondes + résistance de tirage 4,7 kΩ vers DATA'],
        3 => ['type' => self::TYPE_I2C, 'bcm' => 2, 'label' => 'Sondes I²C (réservé) : SDA', 'detail' => 'Réservé : données I²C des futures cartes de sondes pH / ORP / salinité (résistance de tirage 1,8 kΩ sur la carte du Pi ; pas de connecteur en façade)', 'gpio' => null],
        5 => ['type' => self::TYPE_I2C, 'bcm' => 3, 'label' => 'Sondes I²C (réservé) : SCL', 'detail' => 'Réservé : horloge I²C des futures cartes de sondes (résistance de tirage 1,8 kΩ sur la carte du Pi)', 'gpio' => null],
        6 => ['type' => self::TYPE_GROUND, 'label' => 'Masse sondes DS18B20', 'detail' => 'Masse directe n° 4 : fil noir (GND) des 2 sondes de température (connecteurs eau et air, même bus 1-Wire)'],
        7 => ['type' => self::TYPE_ONEWIRE, 'bcm' => 4, 'label' => 'Sondes DS18B20 (eau + air)', 'detail' => 'Bus 1-Wire (dtoverlay=w1-gpio), les deux sondes en parallèle', 'gpio' => null],
        8 => ['type' => self::TYPE_RELAY, 'bcm' => 14, 'label' => 'Relais 15 (12 V) : Nourrisseur coraux', 'detail' => 'Entrée IN du module relais 15, borne NO : + 12 V coupé au repos (Pi éteint) ; watchdog 3 s. Port série désactivé (enable_uart=0, pas de console série)', 'gpio' => 'nourrisseur_coraux'],
        9 => ['type' => self::TYPE_GROUND, 'label' => 'Masse trop-plein du refuge', 'detail' => 'Masse directe n° 3 : deuxième fil du flotteur trop-plein du refuge (broche 27) ; servira aussi aux futures cartes de sondes I²C pH / ORP / salinité'],
        10 => ['type' => self::TYPE_RELAY, 'bcm' => 15, 'label' => 'Relais 12 (12 V) : Pompe doseuse 2', 'detail' => 'Entrée IN du module relais 12, borne NO : + 12 V coupé au repos (Pi éteint) ; watchdog 3 s', 'gpio' => 'dose_2'],
        11 => ['type' => self::TYPE_RELAY, 'bcm' => 17, 'label' => 'Prise 1 : Pompe de brassage 1', 'detail' => 'Entrée IN du module relais 1, borne NC : prise alimentée au repos (Pi éteint)', 'gpio' => 'brassage_1'],
        12 => ['type' => self::TYPE_SENSOR, 'bcm' => 18, 'label' => 'Écumeur : niveau du godet', 'detail' => 'Entrée pull-up ; 0 = godet trop plein', 'gpio' => 'ecumeur_godet'],
        13 => ['type' => self::TYPE_RELAY, 'bcm' => 27, 'label' => 'Prise 2 : Pompe de brassage 2', 'detail' => 'Entrée IN du module relais 2, borne NC : prise alimentée au repos (Pi éteint)', 'gpio' => 'brassage_2'],
        14 => ['type' => self::TYPE_GROUND, 'label' => 'Masse écumeur', 'detail' => 'Masse directe n° 6 : deuxième fil du flotteur du godet de l\'écumeur (broche 12)'],
        15 => ['type' => self::TYPE_SENSOR, 'bcm' => 22, 'label' => 'Bailling : capteur 3', 'detail' => 'Entrée pull-up ; 0 = niveau bas', 'gpio' => 'bailling_3'],
        16 => ['type' => self::TYPE_SENSOR, 'bcm' => 23, 'label' => 'Osmolateur : niveau trop haut', 'detail' => 'Entrée pull-up ; 1 = niveau trop haut', 'gpio' => 'osmolateur_trop_haut'],
        17 => ['type' => self::TYPE_POWER_3V3, 'label' => 'Sondes I²C (réservé) : + 3,3 V', 'detail' => 'Alimentation des cartes de sondes (le bus I²C du Pi est en 3,3 V)'],
        18 => ['type' => self::TYPE_SENSOR, 'bcm' => 24, 'label' => 'Osmolateur : niveau OK', 'detail' => 'Entrée pull-up ; 0 = remplissage nécessaire', 'gpio' => 'osmolateur_niveau_ok'],
        19 => ['type' => self::TYPE_RELAY, 'bcm' => 10, 'label' => 'Prise 3 : Pompe de brassage 3', 'detail' => 'Entrée IN du module relais 3, borne NC : prise alimentée au repos (Pi éteint)', 'gpio' => 'brassage_3'],
        20 => ['type' => self::TYPE_GROUND, 'label' => 'Masse osmolateur', 'detail' => 'Masse directe n° 1 : fil commun des 2 flotteurs de l\'osmolateur (broches 16 et 18)'],
        21 => ['type' => self::TYPE_RELAY, 'bcm' => 9, 'label' => 'Prise 5 : Chauffage', 'detail' => 'Entrée IN du module relais 5, borne NC : prise alimentée au repos (Pi éteint)', 'gpio' => 'chauffage'],
        22 => ['type' => self::TYPE_RELAY, 'bcm' => 25, 'label' => 'Prise 7 : Pompe de remontée', 'detail' => 'Entrée IN du module relais 7, borne NC : prise alimentée au repos (Pi éteint)', 'gpio' => 'pompe_remontee'],
        23 => ['type' => self::TYPE_RELAY, 'bcm' => 11, 'label' => 'Prise 6 : Écumeur', 'detail' => 'Entrée IN du module relais 6, borne NC : prise alimentée au repos (Pi éteint)', 'gpio' => 'ecumeur'],
        24 => ['type' => self::TYPE_SENSOR, 'bcm' => 8, 'label' => 'Bailling : capteur 1', 'detail' => 'Entrée pull-up ; 0 = niveau bas', 'gpio' => 'bailling_1'],
        25 => ['type' => self::TYPE_GROUND, 'label' => 'Masse détecteur de fuite', 'detail' => 'Masse directe n° 2 : fil vert (COM) du détecteur de fuite (broche 26)'],
        26 => ['type' => self::TYPE_SENSOR, 'bcm' => 7, 'label' => 'Détecteur de fuite', 'detail' => 'Contact sec entre la broche et la masse (broche 25) ; 0 = fuite détectée (sens réglable, page Capteurs)', 'gpio' => 'fuite'],
        27 => ['type' => self::TYPE_SENSOR, 'bcm' => 0, 'label' => 'Refuge : trop-plein', 'detail' => 'Flotteur anti-débordement entre la broche et la masse (broche 9) ; 0 = refuge trop haut, pompe du refuge coupée (sens réglable, page Capteurs). Broche ID_SD : force_eeprom_read=0 dans config.txt', 'gpio' => 'refuge_trop_plein'],
        28 => ['type' => self::TYPE_SENSOR, 'bcm' => 1, 'label' => "Cuve d'eau osmosée : niveau", 'detail' => 'Entrée pull-up ; 0 = niveau bas (sens réglable, page Capteurs). Masse broche 34. Broche ID_SC : force_eeprom_read=0 dans config.txt', 'gpio' => 'cuve_osmose'],
        29 => ['type' => self::TYPE_SENSOR, 'bcm' => 5, 'label' => 'Filtre à rouleau : niveau', 'detail' => 'Entrée pull-up ; 0 = niveau trop haut, papier encrassé (sens réglable, page Capteurs)', 'gpio' => 'filtre_rouleau'],
        30 => ['type' => self::TYPE_GROUND, 'label' => 'Masse filtre à rouleau', 'detail' => 'Masse directe n° 5 : deuxième fil du flotteur du filtre à rouleau (broche 29)'],
        31 => ['type' => self::TYPE_SENSOR, 'bcm' => 6, 'label' => 'Bailling : capteur 2', 'detail' => 'Entrée pull-up ; 0 = niveau bas', 'gpio' => 'bailling_2'],
        32 => ['type' => self::TYPE_RELAY, 'bcm' => 12, 'label' => 'Relais 14 (12 V) : Nourrisseur', 'detail' => 'Entrée IN du module relais 14, borne NO : + 12 V coupé au repos (Pi éteint) ; watchdog 3 s', 'gpio' => 'nourrisseur'],
        33 => ['type' => self::TYPE_RELAY, 'bcm' => 13, 'label' => 'Relais 13 (12 V) : Pompe doseuse 3', 'detail' => 'Entrée IN du module relais 13, borne NO : + 12 V coupé au repos (Pi éteint) ; watchdog 3 s', 'gpio' => 'dose_3'],
        34 => ['type' => self::TYPE_GROUND, 'label' => 'Masse bailling et cuve', 'detail' => 'Masse directe n° 7, partagée : fil commun des 3 flotteurs bailling (broches 24, 31, 15) et deuxième fil du flotteur de la cuve d\'eau osmosée (broche 28)'],
        35 => ['type' => self::TYPE_RELAY, 'bcm' => 19, 'label' => 'Relais 10 (12 V) : Moteur filtre à rouleau', 'detail' => 'Entrée IN du module relais 10, borne NO : + 12 V coupé au repos (Pi éteint) ; watchdog 3 s', 'gpio' => 'moteur_filtre_rouleau'],
        36 => ['type' => self::TYPE_RELAY, 'bcm' => 16, 'label' => 'Prise 4 : Pompe du refuge', 'detail' => 'Entrée IN du module relais 4, borne NC : prise alimentée au repos (Pi éteint)', 'gpio' => 'pompe_refuge'],
        37 => ['type' => self::TYPE_RELAY, 'bcm' => 26, 'label' => 'Relais 8 (12 V) : Pompe osmolateur', 'detail' => 'Entrée IN du module relais 8, borne NO : + 12 V coupé au repos (Pi éteint) ; watchdog 15 s', 'gpio' => 'pompe_osmolateur'],
        38 => ['type' => self::TYPE_RELAY, 'bcm' => 20, 'label' => 'Relais 11 (12 V) : Pompe doseuse 1', 'detail' => 'Entrée IN du module relais 11, borne NO : + 12 V coupé au repos (Pi éteint) ; watchdog 3 s', 'gpio' => 'dose_1'],
        39 => ['type' => self::TYPE_GROUND, 'label' => 'Masse des modules relais', 'detail' => 'Seule masse côté alimentation : reliée au GND des 15 modules relais et au − de l\'alimentation 5 V (masse commune obligatoire)'],
        40 => ['type' => self::TYPE_RELAY, 'bcm' => 21, 'label' => 'Relais 9 (12 V) : Éclairage refuge', 'detail' => 'Entrée IN du module relais 9, borne NO : + 12 V coupé au repos (Pi éteint)', 'gpio' => 'refuge_eclairage'],
    ];

    public const TYPE_LABELS = [
        self::TYPE_POWER_3V3 => 'Alimentation 3,3 V',
        self::TYPE_POWER_5V => 'Alimentation 5 V',
        self::TYPE_GROUND => 'Masse (GND)',
        self::TYPE_ONEWIRE => 'Bus 1-Wire (températures)',
        self::TYPE_SENSOR => 'Capteur de niveau (entrée)',
        self::TYPE_RELAY => 'Relais / prise (sortie)',
        self::TYPE_I2C => 'Sondes I²C (réservé)',
    ];

    /** rallonges posées à l'horizontale, 5 prises chacune */
    public const SOCKETS_PER_STRIP = 5;

    /**
     * Relais dans l'ordre, avec la broche qui les commande : prises des rallonges, ou appareils 12 V si $dc12v.
     * @param array<string, array{n: int, pin: int, contact?: string, watchdog?: int, circuit?: string}> $relays relais de config/gpio.json
     * @return list<array{n: int, name: string, label: string, icon: string, relay: bool, contact: string, bcm: int, pin: int, auto: ?string, free: bool}>
     */
    public static function sockets(array $relays, bool $dc12v = false): array
    {
        $sockets = [];
        foreach ($relays as $name => $relay) {
            if ((($relay['circuit'] ?? '') === '12v') !== $dc12v) {
                continue;
            }
            $equipment = Equipment::RELAYS[$name] ?? ['label' => $name, 'icon' => 'fa-plug'];
            $sockets[] = [
                'n' => $relay['n'],
                'name' => $name,
                'label' => $equipment['label'],
                'icon' => $equipment['icon'],
                'relay' => true,
                'contact' => $relay['contact'] ?? 'NO',
                'bcm' => $relay['pin'],
                'pin' => self::physicalPin($relay['pin']),
                'auto' => $equipment['auto'] ?? null,
                'free' => str_starts_with($name, 'prise_'),
            ];
        }
        usort($sockets, fn(array $a, array $b) => $a['n'] <=> $b['n']);

        return $sockets;
    }

    /**
     * Les 2 rallonges (onglet « Câblage prises ») : 5 prises chacune, sur relais (prises 1 à 7) ou directes (8 à 10).
     * @param array<string, array{n: int, pin: int, contact?: string, watchdog?: int, circuit?: string}> $relays relais de config/gpio.json
     * @return list<array{sockets: list<array<string, mixed>>, summary: string, direct: bool}>
     */
    public static function strips(array $relays): array
    {
        $positions = array_column(self::sockets($relays), null, 'n');
        foreach (Equipment::DIRECT_SOCKETS as $n => $equipment) {
            $positions[$n] = [
                'n' => $n,
                'name' => $equipment['name'],
                'label' => $equipment['label'],
                'icon' => $equipment['icon'],
                'relay' => false,
                'auto' => null,
                'free' => false,
            ];
        }
        ksort($positions);
        $strips = [];
        foreach (array_chunk(array_values($positions), self::SOCKETS_PER_STRIP) as $sockets) {
            $onRelay = array_column(array_filter($sockets, fn(array $s) => $s['relay']), 'n');
            $direct = array_column(array_filter($sockets, fn(array $s) => !$s['relay']), 'n');
            $summary = sprintf('prises %d à %d', $sockets[0]['n'], $sockets[count($sockets) - 1]['n']);
            if ($onRelay) {
                $summary .= sprintf(' · relais %d à %d', min($onRelay), max($onRelay));
            }
            if ($direct) {
                $last = array_pop($direct);
                $list = $direct ? implode(', ', $direct) . ' et ' . $last : (string)$last;
                $summary .= $onRelay ? sprintf(' · prise%s %s sans relais', $direct ? 's' : '', $list) : ' · sans relais, branchée directement au secteur';
            }
            $strips[] = ['sockets' => $sockets, 'summary' => $summary, 'direct' => !$onRelay];
        }

        return $strips;
    }

    /**
     * Masses des capteurs : chaque connecteur de capteur a sa broche GND du Pi, reliée par un fil direct (pas de bornier
     * de masse commun : moins de parasites sur les entrées). 7 GND pour les capteurs, la 8e (POWER_GROUND) pour les modules
     * relais. Dans l'ordre de priorité (sécurité d'abord) : les derniers partagent leur broche.
     * broche GND => [libellé, connecteurs (clés de Connectors), entrées de gpio.json]
     * @var array<int, array{label: string, connectors: list<string>, inputs: list<string>}>
     */
    public const SENSOR_GROUNDS = [
        20 => ['label' => 'Capteurs osmolateur', 'connectors' => ['osmolateur_capteurs'], 'inputs' => ['osmolateur_niveau_ok', 'osmolateur_trop_haut']],
        25 => ['label' => 'Détecteur de fuite', 'connectors' => ['fuite'], 'inputs' => ['fuite']],
        9 => ['label' => 'Trop-plein refuge', 'connectors' => ['refuge_trop_plein'], 'inputs' => ['refuge_trop_plein']],
        6 => ['label' => 'Sondes température (eau + air)', 'connectors' => ['temperature_eau', 'temperature_air'], 'inputs' => []],
        30 => ['label' => 'Filtre à rouleau', 'connectors' => ['filtre_rouleau'], 'inputs' => ['filtre_rouleau']],
        14 => ['label' => 'Capteur écumeur', 'connectors' => ['ecumeur_godet'], 'inputs' => ['ecumeur_godet']],
        34 => ['label' => 'Bailling + réserve d\'eau osmosée', 'connectors' => ['bailling', 'cuve_osmose'], 'inputs' => ['bailling_1', 'bailling_2', 'bailling_3', 'cuve_osmose']],
    ];

    /** Masse des modules relais (GND des rallonges et du module 8 relais). */
    public const POWER_GROUND = 39;

    /** Broche GND dédiée d'une entrée (SENSOR_GROUNDS). */
    public static function sensorGround(string $input): int
    {
        foreach (self::SENSOR_GROUNDS as $pin => $ground) {
            if (in_array($input, $ground['inputs'], true)) {
                return $pin;
            }
        }
        throw new \LogicException(sprintf('Entrée %s sans masse dans SENSOR_GROUNDS', $input));
    }

    /** Priorité (1 = la plus haute) d'une masse de capteur, null si ce n'en est pas une. */
    public static function groundPriority(int $pin): ?int
    {
        $index = array_search($pin, array_keys(self::SENSOR_GROUNDS), true);

        return $index === false ? null : $index + 1;
    }

    /**
     * Capteurs de niveau / contacts (onglet « Câblage capteurs ») : broche du signal, masse dédiée, sens réglé.
     * @param array<string, int> $inputs entrées de config/gpio.json
     * @param array<string, bool> $inversions sens inversé par capteur (page Capteurs)
     * @return list<array{name: string, label: string, alert: string, bcm: int, pin: int, ground: int, closed_means: string, open_means: string}>
     */
    public static function sensors(array $inputs, array $inversions): array
    {
        $sensors = [];
        foreach (Levels::SENSORS as $name => $sensor) {
            if (!isset($inputs[$name])) {
                continue;
            }
            $pin = self::physicalPin($inputs[$name]);
            // valeur brute qui signale l'alerte : 0 = contact fermé
            $alertRaw = !empty($inversions[$name]) ? 1 - $sensor['alert_raw'] : $sensor['alert_raw'];
            $sensors[] = [
                'name' => $name,
                'label' => $sensor['label'],
                'alert' => $sensor['alert'],
                'bcm' => $inputs[$name],
                'pin' => $pin,
                'ground' => self::sensorGround($name),
                'closed_means' => $alertRaw === 0 ? $sensor['alert'] : $sensor['ok'],
                'open_means' => $alertRaw === 0 ? $sensor['ok'] : $sensor['alert'],
            ];
        }

        return $sensors;
    }

    /** Broche physique (1 à 40) d'un numéro BCM. */
    public static function physicalPin(int $bcm): int
    {
        foreach (self::HEADER as $pin => [, $number]) {
            if ($number === $bcm) {
                return $pin;
            }
        }
        throw new \LogicException(sprintf('GPIO %d absent du connecteur', $bcm));
    }

    /**
     * Ligne à ajouter dans /boot/firmware/config.txt : le firmware met les broches des relais au repos (bobine
     * non alimentée) dès la mise sous tension, avant le démarrage du service GPIO.
     * @param array<string, array{pin: int, active_low?: bool}> $relays relais de config/gpio.json
     * @return list<string>
     */
    public static function bootConfig(array $relays): array
    {
        $levels = [];
        foreach ($relays as $relay) {
            $levels[($relay['active_low'] ?? true) ? 'dh' : 'dl'][] = $relay['pin'];
        }
        $lines = [];
        foreach ($levels as $level => $pins) {
            sort($pins);
            $lines[] = sprintf('gpio=%s=op,%s', implode(',', $pins), $level);
        }

        return $lines;
    }

    public static function pinType(int $pin): string
    {
        if (isset(self::CONNECTIONS[$pin])) {
            return self::CONNECTIONS[$pin]['type'];
        }
        return match (self::HEADER[$pin][0]) {
            '3V3' => self::TYPE_POWER_3V3,
            '5V' => self::TYPE_POWER_5V,
            'GND' => self::TYPE_GROUND,
            default => self::TYPE_GPIO,
        };
    }

    /**
     * Lignes du connecteur (broche impaire à gauche, paire à droite). @return list<array<string, mixed>>
     * @return list<array{left: array<string, mixed>, right: array<string, mixed>}>
     */
    public static function rows(): array
    {
        $rows = [];
        for ($odd = 1; $odd < 40; $odd += 2) {
            $rows[] = ['left' => self::pin($odd), 'right' => self::pin($odd + 1)];
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private static function pin(int $pin): array
    {
        return [
            'number' => $pin,
            'name' => self::HEADER[$pin][0],
            'type' => self::pinType($pin),
            'connection' => self::CONNECTIONS[$pin] ?? null,
        ];
    }
}
