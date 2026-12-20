<?php

namespace App\Tests\Unit;

use App\Domain\Equipment;
use App\Service\Relay;
use App\Tests\Unit\Cron\FakeGpioClient;
use PHPUnit\Framework\TestCase;

/** Prises pilotées depuis l'interface (accueil, page Relais). */
final class RelayTest extends TestCase
{
    public function testManualSwitch(): void
    {
        $gpio = new FakeGpioClient();
        (new Relay($gpio))->switch('chauffage', 'off');
        self::assertSame(['chauffage:off'], $gpio->commands);
    }

    public function testSocketsListAllRelaysInOrderWithState(): void
    {
        $gpio = new FakeGpioClient();
        $gpio->relays = ['brassage_1' => true, 'pompe_osmolateur' => false];
        $osmo = array_search('pompe_osmolateur', array_keys(Equipment::RELAYS), true);
        $sockets = (new Relay($gpio))->sockets();
        $shown = array_keys(array_filter(Equipment::RELAYS, fn(array $r) => ($r['dashboard'] ?? true) !== false));
        self::assertSame($shown, array_column($sockets, 'name'));
        self::assertNotContains('dose_1', array_column($sockets, 'name'), 'pompes doseuses : page dédiée');
        self::assertTrue($sockets[0]['on']);
        self::assertFalse($sockets[$osmo]['on']);
        self::assertNull($sockets[1]['on'], 'état absent = inconnu');
        self::assertSame('cron osmolateur', $sockets[$osmo]['auto']);
        self::assertTrue($sockets[$osmo]['dc12v']);
        self::assertSame('chauffage', $sockets[4]['name']);
    }

    public function testSocketsStateUnknownWhenGpioServiceIsDown(): void
    {
        $gpio = new FakeGpioClient();
        $gpio->down = true;
        self::assertSame([null], array_unique(array_column((new Relay($gpio))->sockets(), 'on')));
    }

    public function testBoardListsTheEightRelaysOfTheBoxModule(): void
    {
        $gpio = new FakeGpioClient();
        $gpio->relays['nourrisseur'] = true;
        $config = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/config/gpio.json'), true, flags: JSON_THROW_ON_ERROR);
        $board = (new Relay($gpio))->board($config);

        self::assertSame(range(1, 8), array_column($board, 'k'), 'K1 à K8');
        self::assertSame(range(8, 15), array_column($board, 'n'), 'relais 8 à 15');
        self::assertSame(['pompe_osmolateur', 37, 1, [2]], [$board[0]['name'], $board[0]['pin'], $board[0]['connector'], $board[0]['connector_pins']]);
        self::assertSame([2, 3], $board[1]['connector_pins'], 'éclairage du refuge : + 12 V commuté en 2 et 3 (ventilateur)');
        self::assertSame([true, 'nourrisseur'], [$board[6]['on'], $board[6]['name']]);

        $gpio->down = true;
        self::assertNull((new Relay($gpio))->board($config)[0]['on'], 'service GPIO injoignable : état inconnu');
    }
}
