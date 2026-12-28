<?php

namespace App\Domain;

/**
 * Connecteurs aviation GX-12 en façade du boîtier du Pi (onglet « Connecteurs » de la page Câblage).
 * Chaque broche est décrite par [type, nom dans config/gpio.json ou null, broche physique ou null, fil côté appareil].
 * tests/Unit/ConnectorsTest.php vérifie que chaque entrée et chaque relais de gpio.json sort par un seul connecteur.
 */
final class Connectors
{
    public const GND = 'gnd';          // masse du Pi
    public const V3 = 'v3';            // + 3,3 V du Pi
    public const V5 = 'v5';            // + 5 V de l'alim externe des modules relais
    public const V12N = 'v12n';        // − 12 V (commun)
    public const V12P = 'v12p';        // + 12 V permanent
    public const SW12 = 'sw12';        // + 12 V commuté par un relais (borne NO)
    public const INPUT = 'in';         // entrée GPIO (contact sec)
    public const RELAY = 'relay';      // sortie GPIO vers l'entrée IN d'un module relais
    public const ONEWIRE = 'onewire';  // bus 1-Wire (DATA des DS18B20)
    public const I2C = 'i2c';          // bus I²C (SDA / SCL)
    public const NC = 'nc';            // broche non câblée (GX-12 4 broches partout : une seule référence à acheter)

    /** type => [libellé, couleur du dessin] */
    public const KINDS = [
        self::V12N => ['− 12 V', '#111418'],
        self::V12P => ['+ 12 V permanent', '#E03131'],
        self::SW12 => ['+ 12 V commuté (relais)', '#E8590C'],
        self::V5 => ['+ 5 V (alim des relais)', '#D6336C'],
        self::V3 => ['+ 3,3 V du Pi', '#F59F00'],
        self::GND => ['GND du Pi', '#6C757D'],
        self::INPUT => ['Entrée GPIO (capteur)', '#0096C7'],
        self::RELAY => ['Commande relais (IN)', '#FF6F61'],
        self::ONEWIRE => ['Bus 1-Wire', '#9B5DE5'],
        self::I2C => ['Bus I²C', '#12B886'],
        self::NC => ['Non câblée', '#FFFFFF'],
    ];

    /** types qui amènent une tension hors du boîtier */
    private const POWERED = [self::V3, self::V5, self::V12N, self::V12P, self::SW12];

    /**
     * Dans l'ordre de la façade (rangées de 4, de gauche à droite, de haut en bas : rangees de
     * impression-3d/boitier-myreefpi/boitier-connecteurs.scad) : le numéro gravé à côté de chaque trou est la position dans cette liste.
     * @var array<string, array{label: string, icon: string, detail: string, pins: list<array{string, ?string, ?int, string}>}>
     */
    public const CONNECTORS = [
        'pompe_osmolateur' => ['label' => 'Pompe osmolateur', 'icon' => 'fa-tint', 'detail' => 'pompe 12 V (10 L/min, 0,5 bar), relais 8 dans le boîtier', 'pins' => [
            [self::V12N, null, null, '− pompe'],
            [self::SW12, 'pompe_osmolateur', null, '+ pompe'],
            [self::NC, null, null, '—'],
            [self::NC, null, null, '—'],
        ]],
        'refuge_eclairage' => ['label' => 'Éclairage refuge', 'icon' => 'fa-leaf', 'detail' => 'éclairage 12 V + ventilateur 12 V du couvercle, tous deux commandés par le relais 9 dans le boîtier', 'pins' => [
            [self::V12N, null, null, '− éclairage'],
            [self::SW12, 'refuge_eclairage', null, '+ éclairage'],
            [self::SW12, 'refuge_eclairage', null, '+ ventilateur'],
            [self::V12N, null, null, '− ventilateur'],
        ]],
        'filtre_rouleau' => ['label' => 'Filtre à rouleau', 'icon' => 'fa-film', 'detail' => 'moteur 12 V (relais 10) + flotteur de niveau', 'pins' => [
            [self::V12N, null, null, '− moteur'],
            [self::SW12, 'moteur_filtre_rouleau', null, '+ moteur'],
            [self::INPUT, 'filtre_rouleau', null, 'flotteur, fil 1'],
            [self::GND, null, 30, 'flotteur, fil 2'],
        ]],
        'pompes_doseuses' => ['label' => 'Pompes doseuses', 'icon' => 'fa-eyedropper', 'detail' => '3 moteurs 12 V, relais 11 à 13, − commun', 'pins' => [
            [self::V12N, null, null, '− des 3 moteurs'],
            [self::SW12, 'dose_1', null, '+ moteur 1 (Balling 1)'],
            [self::SW12, 'dose_2', null, '+ moteur 2 (Balling 2)'],
            [self::SW12, 'dose_3', null, '+ moteur 3 (Balling 3)'],
        ]],
        'nourrisseur' => ['label' => 'Nourrisseur poissons', 'icon' => 'fa-cutlery', 'detail' => 'moteur 12 V, relais 14 dans le boîtier', 'pins' => [
            [self::V12N, null, null, '− moteur'],
            [self::SW12, 'nourrisseur', null, '+ moteur'],
            [self::NC, null, null, '—'],
            [self::NC, null, null, '—'],
        ]],
        'fuite' => ['label' => 'Détecteur de fuite', 'icon' => 'fa-tint', 'detail' => 'module 12 V à sortie relais isolée (fil jaune NC isolé, non câblé)', 'pins' => [
            [self::V12N, null, null, 'fil noir'],
            [self::V12P, null, null, 'fil rouge'],
            [self::INPUT, 'fuite', null, 'fil bleu (NO)'],
            [self::GND, null, 25, 'fil vert (COM)'],
        ]],
        'rallonge_1' => ['label' => 'Rallonge 1', 'icon' => 'fa-plug', 'detail' => 'commande des modules relais 1 à 5 logés dans la rallonge (prises 1 à 5)', 'pins' => [
            [self::GND, null, 39, 'GND des 5 modules'],
            [self::V5, null, null, 'VCC des 5 modules'],
            [self::RELAY, 'brassage_1', null, 'IN module 1'],
            [self::RELAY, 'brassage_2', null, 'IN module 2'],
            [self::RELAY, 'brassage_3', null, 'IN module 3'],
            [self::RELAY, 'pompe_refuge', null, 'IN module 4'],
            [self::RELAY, 'chauffage', null, 'IN module 5'],
        ]],
        'rallonge_2' => ['label' => 'Rallonge 2', 'icon' => 'fa-plug', 'detail' => 'commande des modules relais 6 et 7 logés dans la rallonge (prises 6 et 7)', 'pins' => [
            [self::GND, null, 39, 'GND des 2 modules'],
            [self::V5, null, null, 'VCC des 2 modules'],
            [self::RELAY, 'ecumeur', null, 'IN module 6'],
            [self::RELAY, 'pompe_remontee', null, 'IN module 7'],
            [self::NC, null, null, '—'],
            [self::NC, null, null, '—'],
            [self::NC, null, null, '—'],
        ]],
        'temperature_eau' => ['label' => 'Sonde température eau', 'icon' => 'fa-thermometer-half', 'detail' => 'DS18B20 ; résistance 4,7 kΩ DATA ↔ 3,3 V dans le boîtier (une seule pour les 2 sondes)', 'pins' => [
            [self::V3, null, 1, 'fil rouge (VDD)'],
            [self::NC, null, null, '—'],
            [self::ONEWIRE, null, 7, 'fil jaune (DATA)'],
            [self::GND, null, 6, 'fil noir (GND)'],
        ]],
        'temperature_air' => ['label' => 'Sonde température air', 'icon' => 'fa-thermometer-quarter', 'detail' => 'DS18B20, en parallèle sur le même bus que la sonde eau', 'pins' => [
            [self::V3, null, 1, 'fil rouge (VDD)'],
            [self::NC, null, null, '—'],
            [self::ONEWIRE, null, 7, 'fil jaune (DATA)'],
            [self::GND, null, 6, 'fil noir (GND)'],
        ]],
        'nourrisseur_coraux' => ['label' => 'Nourrisseur coraux', 'icon' => 'fa-pagelines', 'detail' => 'moteur 12 V, relais 15 dans le boîtier (ex-connecteur des sondes pH / ORP / salinité)', 'pins' => [
            [self::V12N, null, null, '− moteur'],
            [self::SW12, 'nourrisseur_coraux', null, '+ moteur'],
            [self::NC, null, null, '—'],
            [self::NC, null, null, '—'],
        ]],
        'osmolateur_capteurs' => ['label' => 'Capteurs osmolateur', 'icon' => 'fa-tint', 'detail' => '2 flotteurs, masse commune', 'pins' => [
            [self::INPUT, 'osmolateur_niveau_ok', null, 'flotteur niveau OK'],
            [self::NC, null, null, '—'],
            [self::INPUT, 'osmolateur_trop_haut', null, 'flotteur trop haut'],
            [self::GND, null, 20, 'fil commun des 2 flotteurs'],
        ]],
        'cuve_osmose' => ['label' => 'Niveau réserve d\'eau osmosée', 'icon' => 'fa-database', 'detail' => 'flotteur de la cuve', 'pins' => [
            [self::NC, null, null, '—'],
            [self::NC, null, null, '—'],
            [self::INPUT, 'cuve_osmose', null, 'flotteur, fil 1'],
            [self::GND, null, 34, 'flotteur, fil 2'],
        ]],
        'bailling' => ['label' => 'Niveaux bailling', 'icon' => 'fa-flask', 'detail' => '3 flotteurs (un par bidon), masse commune', 'pins' => [
            [self::INPUT, 'bailling_1', null, 'flotteur bidon 1'],
            [self::INPUT, 'bailling_2', null, 'flotteur bidon 2'],
            [self::INPUT, 'bailling_3', null, 'flotteur bidon 3'],
            [self::GND, null, 34, 'fil commun des 3 flotteurs'],
        ]],
        'ecumeur_godet' => ['label' => 'Capteur écumeur', 'icon' => 'fa-filter', 'detail' => 'flotteur du godet', 'pins' => [
            [self::NC, null, null, '—'],
            [self::NC, null, null, '—'],
            [self::INPUT, 'ecumeur_godet', null, 'flotteur, fil 1'],
            [self::GND, null, 14, 'flotteur, fil 2'],
        ]],
        'refuge_trop_plein' => ['label' => 'Trop-plein refuge', 'icon' => 'fa-leaf', 'detail' => 'flotteur anti-débordement du refuge (coupe la pompe du refuge)', 'pins' => [
            [self::NC, null, null, '—'],
            [self::NC, null, null, '—'],
            [self::INPUT, 'refuge_trop_plein', null, 'flotteur, fil 1'],
            [self::GND, null, 9, 'flotteur, fil 2'],
        ]],
    ];

    /**
     * Connecteurs avec leurs broches résolues (GPIO, broche physique, relais), positions du dessin et famille.
     * @param array{inputs: array<string, int>, relays: array<string, array{n: int, pin: int}>} $config config/gpio.json
     * @return list<array<string, mixed>>
     */
    public static function all(array $config): array
    {
        $list = [];
        $number = 0;
        foreach (self::CONNECTORS as $key => $connector) {
            $number++;
            $pins = [];
            $powered = false;
            foreach ($connector['pins'] as $i => $def) {
                [$kind, $name, $physical, $device] = $def;
                $powered = $powered || in_array($kind, self::POWERED, true);
                $pins[] = ['n' => $i + 1, 'kind' => $kind, 'color' => self::KINDS[$kind][1], 'device' => $device, ...self::describe($kind, $name, $physical, $config)];
            }
            $list[] = [
                'key' => $key,
                'number' => $number,
                'label' => $connector['label'],
                'icon' => $connector['icon'],
                'detail' => $connector['detail'],
                'count' => count($pins),
                'powered' => $powered,
                'pins' => $pins,
                'face' => self::face(count($pins)),
            ];
        }

        return $list;
    }

    /**
     * Positions des broches sur la face (vue de face, ergot en haut), repère centré, rayon 18.
     * 2 à 5 broches en cercle, 6 et 7 : 5 ou 6 autour + 1 au centre.
     * @return list<array{x: float, y: float}>
     */
    public static function face(int $count): array
    {
        if ($count === 2) {
            return [['x' => -14.0, 'y' => 0.0], ['x' => 14.0, 'y' => 0.0]];
        }
        $around = $count >= 6 ? $count - 1 : $count;
        $start = $count === 4 ? -135 : -90 - 180 / $around; // première broche à gauche de l'ergot, puis sens horaire
        $positions = [];
        for ($i = 0; $i < $around; $i++) {
            $angle = deg2rad($start + $i * 360 / $around);
            $positions[] = ['x' => round(18 * cos($angle), 1), 'y' => round(18 * sin($angle), 1)];
        }
        if ($count >= 6) {
            $positions[] = ['x' => 0.0, 'y' => 0.0];
        }

        return $positions;
    }

    /**
     * Côté boîtier : où va le fil de chaque broche.
     * @param array{inputs: array<string, int>, relays: array<string, array{n: int, pin: int}>} $config
     * @return array{role: string, box: string, gpio: ?string, bcm: ?int, pin: ?int}
     */
    private static function describe(string $kind, ?string $name, ?int $physical, array $config): array
    {
        $bcm = null;
        switch ($kind) {
            case self::RELAY:
                $relay = $config['relays'][(string)$name];
                $bcm = $relay['pin'];
                $physical = GpioWiring::physicalPin($bcm);
                $role = sprintf('IN relais %d · %s', $relay['n'], Equipment::RELAYS[(string)$name]['label'] ?? $name);
                $box = sprintf('broche %d · GPIO %d', $physical, $bcm);
                break;
            case self::SW12:
                $relay = $config['relays'][(string)$name];
                $bcm = $relay['pin'];
                $role = '+ 12 V ' . (Equipment::RELAYS[(string)$name]['label'] ?? $name);
                $box = sprintf('relais %d, borne NO (GPIO %d)', $relay['n'], $bcm);
                break;
            case self::INPUT:
                $bcm = $config['inputs'][(string)$name];
                $physical = GpioWiring::physicalPin($bcm);
                $role = Levels::SENSORS[(string)$name]['label'] ?? (string)$name;
                $box = sprintf('broche %d · GPIO %d', $physical, $bcm);
                break;
            case self::NC:
                $role = 'non câblée';
                $box = '—';
                break;
            case self::ONEWIRE:
            case self::I2C:
                $bcm = GpioWiring::HEADER[(int)$physical][1];
                $role = GpioWiring::HEADER[(int)$physical][0];
                $box = sprintf('broche %d · GPIO %d', $physical, $bcm);
                break;
            case self::GND:
                $role = 'GND';
                $box = sprintf('broche %d · GND', $physical);
                break;
            case self::V3:
                $role = '+ 3,3 V';
                $box = sprintf('broche %d · 3,3 V', $physical);
                break;
            case self::V5:
                $role = '+ 5 V';
                $box = '+ de l\'alim 5 V des relais';
                break;
            case self::V12P:
                $role = '+ 12 V';
                $box = '+ de l\'alim 12 V commune';
                break;
            default:
                $role = '− 12 V';
                $box = '− de l\'alim 12 V commune';
        }

        return ['role' => $role, 'box' => $box, 'gpio' => $name, 'bcm' => $bcm, 'pin' => $physical];
    }
}
