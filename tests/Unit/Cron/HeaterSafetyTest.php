<?php

namespace App\Tests\Unit\Cron;

use App\Command\Cron\HeaterSafety;

/** Coupure du chauffage au-dessus de la température max. (cron température). */
final class HeaterSafetyTest extends CronTestCase
{
    private HeaterSafety $heater;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->insert('core_config_value', ['name' => 'temperature_max', 'value' => '27', 'type' => 'numeric', 'groupe' => 1, 'label' => 'max']);
        $this->enable(HeaterSafety::STATUS);
        $this->gpio->relays['chauffage'] = true; // prise NC : alimentée au repos
        $this->heater = new HeaterSafety($this->tools);
    }

    private function heating(): bool
    {
        return $this->gpio->relays['chauffage'];
    }

    public function testTooHotCutsHeaterAndRaisesError(): void
    {
        $this->heater->apply(27.3);
        self::assertFalse($this->heating());
        self::assertSame(['state_1', 1], [$this->state('chauffage')['value'], $this->state('chauffage')['error']]);
        self::assertStringContainsString('27,30 °C > 27 °C', $this->state('chauffage')['message']);
    }

    public function testBelowMaxDoesNothing(): void
    {
        $this->heater->apply(25.0);
        self::assertTrue($this->heating());
        self::assertSame([], $this->gpio->commands, 'aucune commande de relais en temps normal');
        self::assertSame('state_2', $this->state('chauffage')['value']);
    }

    public function testRestartsOnlyBelowHysteresis(): void
    {
        $this->heater->apply(27.5);
        $this->heater->apply(26.8); // sous le max mais pas encore 0,5 °C en dessous : reste coupé
        self::assertFalse($this->heating());
        self::assertSame('state_1', $this->state('chauffage')['value']);

        $this->heater->apply(26.5);
        self::assertTrue($this->heating());
        self::assertSame(['state_2', 0], [$this->state('chauffage')['value'], $this->state('chauffage')['error']]);
    }

    public function testManualStopIsNeverUndone(): void
    {
        $this->gpio->relays['chauffage'] = false; // éteint à la main depuis l'accueil
        $this->heater->apply(24.0);
        self::assertFalse($this->heating());
        self::assertSame([], $this->gpio->commands);
    }

    public function testRecutsIfSwitchedBackOnWhileTooHot(): void
    {
        $this->heater->apply(28.0);
        $this->gpio->relays['chauffage'] = true; // rallumé à la main
        $this->heater->apply(28.0);
        self::assertFalse($this->heating());
    }

    public function testDisablingSafetyGivesHeaterBack(): void
    {
        $this->heater->apply(28.0);
        $this->disable(HeaterSafety::STATUS);
        $this->heater->apply(28.0);
        self::assertTrue($this->heating());
        self::assertSame('state_99', $this->state('chauffage')['value']);
    }

    public function testHeaterCutBySafetyIsRestartedAfterGpioFailure(): void
    {
        $this->heater->apply(28.0);
        $this->gpio->down = true;
        $this->heater->apply(27.8);
        self::assertSame(['state_4', 1], [$this->state('chauffage')['value'], $this->state('chauffage')['error']]);

        $this->gpio->down = false;
        $this->gpio->relays['chauffage'] = true; // service relancé : prise NC remise au repos
        $this->heater->apply(26.8);
        self::assertFalse($this->heating(), 'pas encore assez refroidie');
        self::assertSame('state_1', $this->state('chauffage')['value']);

        $this->gpio->down = true;
        $this->heater->apply(26.7);
        $this->gpio->down = false;
        $this->heater->apply(26.4);
        self::assertTrue($this->heating(), 'rallumé malgré l\'erreur passagère');
        self::assertSame(['state_2', 0], [$this->state('chauffage')['value'], $this->state('chauffage')['error']]);
    }

    public function testGpioFailureIsRecorded(): void
    {
        $this->gpio->down = true;
        $this->heater->apply(28.0);
        self::assertSame(['state_3', 1], [$this->state('chauffage')['value'], $this->state('chauffage')['error']]);
    }
}
