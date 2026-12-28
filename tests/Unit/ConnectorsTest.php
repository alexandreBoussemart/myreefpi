<?php

namespace App\Tests\Unit;

use App\Domain\Connectors;
use App\Domain\GpioWiring;
use PHPUnit\Framework\TestCase;

/** Connecteurs GX-12 du boîtier (page Câblage › Connecteurs) : cohérence avec config/gpio.json et le connecteur du Pi. */
final class ConnectorsTest extends TestCase
{
    /** @return array{inputs: array<string, int>, relays: array<string, array{n: int, pin: int, circuit?: string}>} */
    private static function gpioConfig(): array
    {
        return json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/config/gpio.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testEveryInputAndRelayLeavesByExactlyOneConnector(): void
    {
        $config = self::gpioConfig();
        $names = [];
        foreach (Connectors::CONNECTORS as $connector) {
            // un relais peut alimenter plusieurs broches d'un même connecteur (refuge : éclairage + ventilateur)
            $own = [];
            foreach ($connector['pins'] as $pin) {
                if (in_array($pin[0], [Connectors::INPUT, Connectors::RELAY, Connectors::SW12], true)) {
                    $own[] = $pin[1];
                }
            }
            $names = [...$names, ...array_unique($own)];
        }
        $expected = [...array_keys($config['inputs']), ...array_keys($config['relays'])];
        sort($expected);
        sort($names);
        self::assertSame($expected, $names);
    }

    public function testRelaysOutsideTheBoxAreTheSocketRelays(): void
    {
        $config = self::gpioConfig();
        foreach (Connectors::CONNECTORS as $connector) {
            foreach ($connector['pins'] as $pin) {
                if ($pin[0] === Connectors::RELAY) {
                    self::assertArrayNotHasKey('circuit', $config['relays'][$pin[1]], "{$pin[1]} : relais de prise (rallonge)");
                } elseif ($pin[0] === Connectors::SW12) {
                    self::assertSame('12v', $config['relays'][$pin[1]]['circuit'] ?? null, "{$pin[1]} : relais 12 V");
                }
            }
        }
    }

    public function testFixedPinsMatchTheHeader(): void
    {
        $expected = [Connectors::GND => 'GND', Connectors::V3 => '3V3'];
        foreach (Connectors::all(self::gpioConfig()) as $c) {
            self::assertGreaterThanOrEqual(2, $c['count']);
            self::assertLessThanOrEqual(7, $c['count'], "{$c['label']} : 7 broches au plus en GX-12");
            self::assertCount($c['count'], $c['face']);
            foreach ($c['pins'] as $p) {
                if (isset($expected[$p['kind']])) {
                    self::assertSame($expected[$p['kind']], GpioWiring::HEADER[$p['pin']][0], "{$c['label']} broche {$p['n']}");
                }
                if ($p['bcm'] !== null && $p['pin'] !== null) {
                    self::assertSame($p['bcm'], GpioWiring::HEADER[$p['pin']][1], "{$c['label']} broche {$p['n']}");
                }
            }
        }
    }

    public function testTwelveVoltMinusIsAlwaysPinOne(): void
    {
        foreach (Connectors::all(self::gpioConfig()) as $c) {
            $kinds = array_column($c['pins'], 'kind');
            if (in_array(Connectors::V12N, $kinds, true)) {
                self::assertSame(Connectors::V12N, $kinds[0], "{$c['label']} : − 12 V en broche 1");
            }
            self::assertSame($c['powered'], (bool)array_intersect($kinds, [Connectors::V3, Connectors::V5, Connectors::V12N, Connectors::V12P, Connectors::SW12]));
        }
    }

    /**
     * GX-12 4 broches partout (sauf les rallonges, 7 broches, même brochage) : 12 V sur les broches 1 (−) et 2 (+), contacts secs sur 3 (entrée)
     * et 4 (GND) ; un appareil 12 V à 2 fils branché sur un capteur à 2 fils (ou l'inverse) ne touche que des broches
     * non câblées, et une sonde n'a ni + 3,3 V ni DATA sur la broche 2 (+ 12 V des connecteurs 12 V).
     */
    public function testPinLayoutMakesWrongPluggingHarmless(): void
    {
        foreach (Connectors::all(self::gpioConfig()) as $c) {
            $kinds = array_column($c['pins'], 'kind');
            if (str_starts_with($c['key'], 'rallonge_')) {
                self::assertSame(7, $c['count'], "{$c['label']} : GX-12 7 broches");
                self::assertSame([Connectors::GND, Connectors::V5], array_slice($kinds, 0, 2), "{$c['label']} : GND et + 5 V en 1 et 2");
            } else {
                self::assertSame(4, $c['count'], "{$c['label']} : GX-12 4 broches");
            }
            $used = array_keys(array_filter($kinds, fn($k) => $k !== Connectors::NC));
            if ($kinds[0] === Connectors::V12N && count($used) === 2) {
                self::assertSame([0, 1], $used, "{$c['label']} : 12 V sur les broches 1 et 2");
            }
            if (!$c['powered'] && count($used) === 2) {
                self::assertSame([Connectors::INPUT, Connectors::GND], [$kinds[2], $kinds[3]], "{$c['label']} : contact sec sur les broches 3 et 4");
            }
            if (in_array(Connectors::ONEWIRE, $kinds, true)) {
                self::assertSame(Connectors::NC, $kinds[1], "{$c['label']} : rien en broche 2");
            }
        }
    }

    /** Numéros gravés sur la façade : même ordre et mêmes nombres de broches que rangees dans boitier-connecteurs.scad. */
    public function testNumbersFollowTheFacadeOfThePrintedBox(): void
    {
        $scad = (string)file_get_contents(dirname(__DIR__, 2) . '/impression-3d/boitier-myreefpi/boitier-connecteurs.scad');
        self::assertSame(1, preg_match('/^rangees = \[(.*?)^\];/ms', $scad, $m));
        preg_match_all('/\["[^"]+", (\d+)\]/', $m[1], $pins);
        $connectors = Connectors::all(self::gpioConfig());
        self::assertSame(range(1, count($connectors)), array_column($connectors, 'number'));
        self::assertSame(array_map('intval', $pins[1]), array_column($connectors, 'count'));
    }
}
