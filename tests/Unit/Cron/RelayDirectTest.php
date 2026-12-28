<?php

namespace App\Tests\Unit\Cron;

use App\Command\Cron\EcumeurCommand;
use App\Command\Cron\HeaterSafety;
use App\Repository\FeedingRepository;
use App\Service\Pauses;
use App\Service\Relay;
use App\Service\RelayTest;

/** Test direct du chauffage et de l'écumeur (page Relais) : automatisme suspendu, puis état d'avant remis. */
final class RelayDirectTest extends CronTestCase
{
    private RelayTest $tests;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gpio->relays['chauffage'] = true;
        $this->tests = new RelayTest($this->tools->timers, $this->tools->relay);
        $this->db->insert('core_config_value', ['name' => 'temperature_max', 'value' => '27', 'type' => 'float']);
        $this->enable(HeaterSafety::STATUS);
    }

    /** @phpstan-impure */
    private function on(string $relay): bool
    {
        return $this->gpio->relays[$relay];
    }

    public function testHeaterSafetyDoesNotInterfereThenTakesOver(): void
    {
        $heater = new HeaterSafety($this->tools);
        $now = new \DateTimeImmutable();
        $this->tests->switch('chauffage', false, $now);
        self::assertFalse($this->on('chauffage'));
        $this->tests->switch('chauffage', true, $now);
        $heater->apply(30.0);
        self::assertTrue($this->on('chauffage'), 'sécurité suspendue pendant le test');

        self::assertSame(['chauffage'], $this->tests->finish());
        $heater->apply(30.0);
        self::assertFalse($this->on('chauffage'), 'sécurité active après le test');
    }

    public function testStateBeforeTestIsRestoredAtExpiryOnly(): void
    {
        $now = new \DateTimeImmutable('2026-12-28 10:00:00');
        $this->tests->switch('chauffage', false, $now);
        $this->tests->switch('chauffage', false, $now->modify('+2 minutes')); // prolonge, garde l'état d'origine
        $this->tests->switch('ecumeur', true, $now);
        self::assertSame(['ecumeur'], $this->tests->finish($now->modify('+5 minutes')));
        self::assertFalse($this->on('ecumeur'), 'éteint avant le test');
        self::assertFalse($this->on('chauffage'));
        self::assertSame(['chauffage'], $this->tests->finish($now->modify('+7 minutes')));
        self::assertTrue($this->on('chauffage'), 'allumé avant le test');
    }

    public function testSkimmerCronLeavesRelayAlone(): void
    {
        $this->tools->status->set('on_off_ecumeur', false); // le cron couperait la prise
        $this->tests->switch('ecumeur', true, new \DateTimeImmutable());
        $this->gpio->commands = [];
        (new EcumeurCommand($this->tools, $this->sensors))->tick();
        self::assertSame([], $this->gpio->commands);
        self::assertTrue($this->on('ecumeur'));

        $this->tests->finish();
        (new EcumeurCommand($this->tools, $this->sensors))->tick();
        self::assertFalse($this->on('ecumeur'), 'le cron reprend la main');
    }

    public function testPausesIgnoreTestsAndGpioFailureStartsNothing(): void
    {
        $now = new \DateTimeImmutable('2026-12-28 10:00:00');
        $this->tests->switch('chauffage', false, $now);
        $pauses = new Pauses($this->tools->timers, $this->tools->config, $this->tools->relay, new FeedingRepository($this->db));
        self::assertSame([], $pauses->resumeExpired($now->modify('+1 hour')));
        self::assertArrayHasKey('chauffage', $this->tests->running());
        $this->tests->finish();

        $this->gpio->down = true;
        try {
            $this->tests->switch('ecumeur', true, $now);
            self::fail('exception attendue');
        } catch (\App\Gpio\GpioException) {
        }
        self::assertSame([], $this->tests->running());
    }

    public function testPageShowsRealRelayState(): void
    {
        $relay = new Relay($this->gpio, $this->tools->status);
        $this->tests->switch('ecumeur', false, new \DateTimeImmutable());
        $socket = array_values(array_filter($this->tests->sockets($relay->sockets()), fn(array $s) => $s['name'] === 'ecumeur'))[0];
        self::assertFalse($socket['on'], 'interrupteur en marche mais relais coupé');
        self::assertStringContainsString('Éteinte · auto suspendu', $socket['text']);
    }
}
