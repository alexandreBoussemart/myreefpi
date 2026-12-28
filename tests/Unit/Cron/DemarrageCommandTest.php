<?php

namespace App\Tests\Unit\Cron;

use App\Command\Cron\DemarrageCommand;
use App\Repository\FeedingRepository;
use App\Service\Pauses;

/** Redémarrage du Pi / du service GPIO : alerte et pauses en cours recoupées. */
final class DemarrageCommandTest extends CronTestCase
{
    private float $boot = 5_000_000.0;
    private Pauses $pauses;
    private DemarrageCommand $command;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->insert('feeding_settings', ['id' => 1, 'portion_seconds' => 3]);
        $this->db->insert('core_config_value', ['name' => 'timer_brassage', 'value' => '25 minutes', 'type' => 'string']);
        $this->db->executeStatement("INSERT INTO core_config_push (id, enabled, topic) VALUES (1, 1, 'aqua-secret')");
        $this->pauses = new Pauses($this->tools->timers, $this->tools->config, $this->tools->relay, new FeedingRepository($this->db));
        $this->command = new DemarrageCommand($this->tools, $this->gpio, $this->pauses, $this->varDir, fn() => $this->boot);
    }

    public function testFirstRunOnlyRecordsReference(): void
    {
        self::assertNull($this->command->tick());
        self::assertNull($this->command->tick(), 'rien de nouveau');
        self::assertSame([], $this->pushes);
    }

    public function testPiRestartIsReportedAndPausesReapplied(): void
    {
        $this->command->tick();
        $this->pauses->pause('brassage', new \DateTimeImmutable());
        // coupure de courant : le Pi redémarre, le service GPIO remet les prises au repos (brassage alimenté)
        $this->boot += 3600;
        $this->gpio->started = 2_000_000.0;
        $this->gpio->relays['brassage_1'] = $this->gpio->relays['brassage_2'] = $this->gpio->relays['brassage_3'] = true;

        $message = (string)$this->command->tick();
        self::assertStringContainsString('Redémarrage du Raspberry', $message);
        self::assertStringContainsString('coupure de courant', $message);
        self::assertStringContainsString('Pompe de brassage 1', $message);
        self::assertFalse($this->on('brassage_1'), 'pause brassage réappliquée');
        self::assertSame([], $this->pushes, 'annoncé une fois tout en route (StartupReportTest)');
        self::assertSame($message, $this->tools->startup->get()['message'] ?? null);
        self::assertNull($this->command->tick(), 'signalé une seule fois');
    }

    public function testGpioServiceRestartAloneIsReported(): void
    {
        $this->command->tick();
        $this->boot += 0.4; // même démarrage du Pi (arrondi de /proc/uptime)
        $this->gpio->started = 2_000_000.0;
        self::assertStringContainsString('Redémarrage du service GPIO', (string)$this->command->tick());
    }

    public function testExpiredPauseIsNotReapplied(): void
    {
        $this->command->tick();
        $this->pauses->pause('brassage', new \DateTimeImmutable('-1 hour'));
        $this->gpio->relays['brassage_1'] = true;
        $this->gpio->started = 2_000_000.0;
        $this->command->tick();
        self::assertTrue($this->on('brassage_1'));
    }

    private function on(string $relay): bool
    {
        return $this->gpio->relays[$relay];
    }
}
