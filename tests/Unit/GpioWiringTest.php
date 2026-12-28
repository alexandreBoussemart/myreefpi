<?php

namespace App\Tests\Unit;

use App\Domain\Connectors;
use App\Domain\Equipment;
use App\Domain\GpioWiring;
use App\Domain\Levels;
use PHPUnit\Framework\TestCase;

/** Le schéma de câblage (page Câblage GPIO) doit correspondre au brochage du service GPIO (config/gpio.json). */
final class GpioWiringTest extends TestCase
{
    /** @return array{inputs: array<string, int>, relays: array<string, array{n: int, pin: int, active_low?: bool, contact: string, watchdog?: int, circuit?: string}>} */
    private static function gpioConfig(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/config/gpio.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testWiringMatchesGpioConfig(): void
    {
        $config = self::gpioConfig();
        $declared = [];
        foreach (GpioWiring::CONNECTIONS as $pin => $connection) {
            if (empty($connection['gpio'])) {
                continue;
            }
            $name = $connection['gpio'];
            $bcm = match ($connection['type']) {
                GpioWiring::TYPE_RELAY => $config['relays'][$name]['pin'] ?? null,
                default => $config['inputs'][$name] ?? null,
            };
            self::assertSame($connection['bcm'], $bcm, "Broche $pin ($name) : config/gpio.json déclare GPIO " . var_export($bcm, true));
            self::assertSame($connection['bcm'], GpioWiring::HEADER[$pin][1], "Broche physique $pin ≠ GPIO {$connection['bcm']}");
            $declared[] = $name;
        }
        sort($declared);
        $expected = [...array_keys($config['inputs']), ...array_keys($config['relays'])];
        sort($expected);
        self::assertSame($expected, $declared, 'Chaque entrée / relais de config/gpio.json doit figurer sur le schéma');
    }

    public function testNamesUsedByPhpExistInGpioConfig(): void
    {
        $config = self::gpioConfig();
        self::assertSame(array_keys(Equipment::RELAYS), array_keys($config['relays']));
        foreach ([...Levels::ECUMEUR_INPUTS, ...Levels::OSMOLATEUR_INPUTS, ...Levels::BAILLING_INPUTS, ...Levels::CUVE_OSMOSE_INPUTS, ...Levels::FILTRE_ROULEAU_INPUTS, ...Levels::FUITE_INPUTS, ...Levels::REFUGE_TROP_PLEIN_INPUTS] as $input) {
            self::assertArrayHasKey($input, $config['inputs']);
        }
    }

    public function testEverySensorHasSettings(): void
    {
        self::assertEqualsCanonicalizing(array_keys(self::gpioConfig()['inputs']), array_keys(Levels::SENSORS), 'page Capteurs : un réglage par entrée de config/gpio.json');
        $migration = implode("\n", array_map(fn(string $f) => (string)file_get_contents($f), glob(dirname(__DIR__, 2) . '/migrations/*.sql') ?: []));
        foreach (array_keys(Levels::SENSORS) as $name) {
            self::assertStringContainsString("('$name')", $migration, "$name : ligne de core_config_sensor");
        }
    }

    public function testNoPinUsedTwice(): void
    {
        $config = self::gpioConfig();
        $pins = [...array_values($config['inputs']), ...array_column($config['relays'], 'pin'), 4];
        self::assertCount(count($pins), array_unique($pins));
    }

    public function testPumpHasWatchdog(): void
    {
        self::assertGreaterThan(0, self::gpioConfig()['relays']['pompe_osmolateur']['watchdog'] ?? 0, 'la pompe doit être coupée si le cron ne la confirme plus');
    }

    public function testRelaysAreNumberedSocketsWithKnownContact(): void
    {
        $relays = self::gpioConfig()['relays'];
        self::assertSame(range(1, 15), array_column($relays, 'n'), 'relais numérotés 1 à 15, dans l\'ordre (prises 1 à 7, puis 12 V)');
        self::assertSame(array_keys(Equipment::RELAYS), array_keys($relays), 'même ordre que Equipment::RELAYS (accueil)');
        foreach ($relays as $name => $relay) {
            self::assertContains($relay['contact'], ['NO', 'NC'], $name);
        }
    }

    public function testTwelveVoltRelays(): void
    {
        $relays = self::gpioConfig()['relays'];
        foreach (['pompe_osmolateur', 'refuge_eclairage'] as $name) {
            self::assertSame('12v', $relays[$name]['circuit'] ?? null, "$name : alimentation 12 V commune, hors rallonges");
            self::assertSame('NO', $relays[$name]['contact'], "$name : coupé si le Pi est éteint");
        }
        self::assertSame(['pompe_osmolateur', 'refuge_eclairage', 'moteur_filtre_rouleau', 'dose_1', 'dose_2', 'dose_3', 'nourrisseur', 'nourrisseur_coraux'], array_column(GpioWiring::sockets($relays, true), 'name'));
        foreach (['dose_1', 'dose_2', 'dose_3', 'nourrisseur', 'nourrisseur_coraux'] as $name) {
            self::assertSame('NO', $relays[$name]['contact'], "$name : pompe doseuse arrêtée si le Pi est éteint");
            self::assertSame(3, $relays[$name]['watchdog'] ?? 0, "$name : coupée si l'appli ne la confirme plus");
            self::assertGreaterThanOrEqual(9, $relays[$name]['pin'], "$name : broche tirée à l'état bas au démarrage (pas de dose au boot)");
        }
        self::assertSame('NO', $relays['moteur_filtre_rouleau']['contact']);
        self::assertLessThanOrEqual(5, $relays['moteur_filtre_rouleau']['watchdog'] ?? 0, 'moteur coupé par le service GPIO s\'il n\'est plus confirmé');
        self::assertGreaterThan(0, $relays['moteur_filtre_rouleau']['watchdog'] ?? 0);
    }

    public function testFailSafeWiring(): void
    {
        $relays = self::gpioConfig()['relays'];
        self::assertSame('NO', $relays['pompe_osmolateur']['contact'], 'pompe de l\'osmolateur coupée si le Pi est éteint');
        self::assertSame('NC', $relays['chauffage']['contact'], 'chauffage alimenté si le Pi est éteint (son thermostat reste actif)');
        self::assertSame('NC', $relays['pompe_remontee']['contact'], 'pompe de remontée alimentée si le Pi est éteint');
        foreach (['eclairage_aquarium', 'eclairage_decante', 'alimentation_raspberry'] as $name) {
            self::assertArrayNotHasKey($name, $relays, "$name : rallonge 2, sans relais (toujours alimentée)");
            self::assertContains($name, array_column(Equipment::DIRECT_SOCKETS, 'name'));
        }
        // rallonges : modules relais 5 V actifs à l'état haut (VCC / GND / IN) ; circuit 12 V : module 8 relais à
        // optocoupleurs actif à l'état bas (mis au repos par la ligne gpio=…=op,dh de config.txt). Les GPIO 9 à 27, tirés à
        // l'état bas à la mise sous tension, gardent les relais des rallonges au repos ; le tirage (≈ 50 kΩ) ne suffit pas à
        // allumer un optocoupleur : relais 12 V au repos aussi. GPIO 0 à 8 (tirés à l'état haut) réservés aux prises libres
        foreach ($relays as $name => $relay) {
            $is12v = ($relay['circuit'] ?? '') === '12v';
            self::assertSame($is12v, $relay['active_low'] ?? true, $is12v ? "$name : module 8 relais actif à l'état bas" : "$name : module relais 5 V actif à l'état haut");
            if (!str_starts_with($name, 'prise_')) {
                self::assertGreaterThanOrEqual(9, $relay['pin'], "$name : broche tirée à l'état bas au démarrage");
            }
        }
    }

    public function testBootConfigCoversAllRelays(): void
    {
        $relays = self::gpioConfig()['relays'];
        $lines = GpioWiring::bootConfig($relays);
        self::assertCount(2, $lines);
        self::assertMatchesRegularExpression('/^gpio=[\d,]+=op,dl$/', $lines[0]);
        self::assertMatchesRegularExpression('/^gpio=[\d,]+=op,dh$/', $lines[1]);
        $pins = array_map('intval', [...explode(',', explode('=', $lines[0])[1]), ...explode(',', explode('=', $lines[1])[1])]);
        self::assertEqualsCanonicalizing(array_column($relays, 'pin'), $pins);
        $dh = array_map('intval', explode(',', explode('=', $lines[1])[1]));
        $relais12v = array_column(array_filter($relays, fn(array $r) => ($r['circuit'] ?? '') === '12v'), 'pin');
        self::assertEqualsCanonicalizing($relais12v, $dh, 'relais 12 V (module actif à l\'état bas) mis à l\'état haut au démarrage');
    }

    public function testSocketsFillTwoStripsOfFive(): void
    {
        $relays = self::gpioConfig()['relays'];
        $strips = GpioWiring::strips($relays);
        $names = array_map(fn(array $strip) => array_column($strip['sockets'], 'name'), $strips);
        self::assertSame([[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]], array_map(fn(array $s) => array_column($s['sockets'], 'n'), $strips));
        self::assertSame(['brassage_1', 'brassage_2', 'brassage_3', 'pompe_refuge', 'chauffage'], $names[0], 'rallonge 1');
        self::assertSame([3], array_column(array_filter($strips[0]['sockets'], fn(array $s) => $s['free']), 'n'), 'prise 3 non attribuée');
        self::assertSame(['ecumeur', 'pompe_remontee', 'eclairage_decante', 'eclairage_aquarium', 'alimentation_raspberry'], $names[1], 'rallonge 2');
        self::assertSame([true, true, false, false, false], array_column($strips[1]['sockets'], 'relay'), 'prises 8 à 10 sans relais');
        self::assertSame('prises 6 à 10 · relais 6 à 7 · prises 8, 9 et 10 sans relais', $strips[1]['summary']);
        self::assertCount(2, $strips, '2 rallonges seulement');
        foreach ([...GpioWiring::sockets(self::gpioConfig()['relays']), ...GpioWiring::sockets(self::gpioConfig()['relays'], true)] as $socket) {
            self::assertSame($socket['bcm'], GpioWiring::HEADER[$socket['pin']][1], "prise {$socket['n']} : broche physique");
            self::assertSame($socket['name'], GpioWiring::CONNECTIONS[$socket['pin']]['gpio'] ?? null, "prise {$socket['n']} : schéma GPIO");
        }
    }

    public function testSensorGrounds(): void
    {
        foreach (array_keys(self::gpioConfig()['inputs']) as $name) {
            self::assertSame('GND', GpioWiring::HEADER[GpioWiring::sensorGround($name)][0], "{$name} : la masse conseillée est une broche GND");
        }
        self::assertSame(25, GpioWiring::sensorGround('fuite'), 'détecteur de fuite : masse broche 25');
        self::assertSame(9, GpioWiring::sensorGround('refuge_trop_plein'), 'trop-plein du refuge : masse broche 9');
        self::assertSame(34, GpioWiring::sensorGround('cuve_osmose'), "cuve d'eau osmosée : masse broche 34 (partagée avec les bailling)");
        self::assertSame(20, GpioWiring::sensorGround('osmolateur_niveau_ok'), 'osmolateur : masse directe n° 1');
        self::assertSame(1, GpioWiring::groundPriority(20));
        self::assertNull(GpioWiring::groundPriority(GpioWiring::POWER_GROUND));
    }

    public function testEachSensorConnectorHasItsGroundAndAllGroundsAreUsed(): void
    {
        $grounds = array_keys(array_filter(GpioWiring::HEADER, fn(array $h) => $h[0] === 'GND'));
        sort($grounds);
        $used = [...array_keys(GpioWiring::SENSOR_GROUNDS), GpioWiring::POWER_GROUND];
        sort($used);
        self::assertSame($grounds, $used, '7 GND pour les capteurs + 1 pour les modules relais');
        $byConnector = [];
        foreach (GpioWiring::SENSOR_GROUNDS as $pin => $g) {
            foreach ($g['connectors'] as $key) {
                $byConnector[$key] = $pin;
            }
        }
        $inputs = array_keys(self::gpioConfig()['inputs']);
        self::assertEqualsCanonicalizing($inputs, array_merge(...array_column(GpioWiring::SENSOR_GROUNDS, 'inputs')), 'chaque entrée a sa masse');
        foreach (Connectors::all(self::gpioConfig()) as $c) {
            foreach ($c['pins'] as $p) {
                if ($p['kind'] === Connectors::GND) {
                    self::assertSame($byConnector[$c['key']] ?? GpioWiring::POWER_GROUND, $p['pin'], "connecteur {$c['key']} : broche GND");
                }
            }
        }
    }

    public function testProbeConnectorIsReservedAndFree(): void
    {
        $config = self::gpioConfig();
        $used = [4, ...array_values($config['inputs']), ...array_column($config['relays'], 'pin')];
        self::assertNotContains(2, $used, 'GPIO 2 (SDA) réservé aux sondes');
        self::assertNotContains(3, $used, 'GPIO 3 (SCL) réservé aux sondes');
        foreach (array_keys(GpioWiring::PROBE_CONNECTOR) as $pin) {
            if ($pin === 9) {
                self::assertStringContainsString('sondes I²C', GpioWiring::CONNECTIONS[$pin]['detail'], 'GND 9 partagée avec le trop-plein du refuge');
                continue;
            }
            self::assertStringStartsWith('Sondes I²C (réservé)', GpioWiring::CONNECTIONS[$pin]['label'], "broche $pin sur le schéma");
        }
    }

    public function testHeaderHas40Pins(): void
    {
        self::assertCount(20, GpioWiring::rows());
    }
}
