<?php

namespace App\Tests\Unit\Cron;

use App\Command\Cron\FiltreRouleauCommand as F;

/** Filtre à rouleau : avance du papier quand le niveau monte, erreur si le niveau ne redescend pas. */
final class FiltreRouleauCommandTest extends CronTestCase
{
    private F $command;
    /** @var list<float> */
    private array $slept = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->enable('filtre_rouleau');
        $this->db->insert('core_config_value', ['name' => 'temps_moteur_filtre_rouleau', 'value' => '5', 'type' => 'numeric', 'groupe' => 6, 'label' => 'durée']);
        $this->db->insert('core_config_value', ['name' => 'delai_niveau_filtre_rouleau', 'value' => '0', 'type' => 'numeric', 'groupe' => 6, 'label' => 'délai']);
        $this->command = new F($this->tools, $this->sensors, $this->roller(function (float $s) {
            $this->slept[] = $s;
            self::assertTrue($this->gpio->relays[F::MOTOR], 'moteur en marche pendant l\'avance');
        }));
    }

    private function roller(\Closure $sleep): \App\Service\FilterRoller
    {
        return new \App\Service\FilterRoller($this->tools->relay, $this->tools->config, $this->tools->logs, new \App\Repository\FilterRollRepository($this->db), $sleep);
    }

    public function testAdvancesAreLoggedAndCounted(): void
    {
        $roller = $this->roller(fn() => null);
        $this->high();
        (new F($this->tools, $this->sensors, $roller))->tick();
        $roller->advanceManually();
        self::assertSame(2, $roller->countSince(new \DateTimeImmutable('-1 hour')));
        self::assertSame([[null, 5.0], [1, 5.0]], array_map(fn(array $h) => [$h['step'], $h['seconds']], $roller->history()));
        self::assertStringContainsString('avance manuelle du papier (5 s)', (string)$this->db->fetchOne('SELECT message FROM log ORDER BY id DESC LIMIT 1'));

        $this->tools->logs->clear(); // « Vider les logs » : l'historique du filtre reste
        self::assertSame(2, $roller->countSince(new \DateTimeImmutable('-1 hour')));
        self::assertCount(2, $roller->history());
    }

    public function testNoAdvanceDuringPauseAndHighLevelRestartsAfterIt(): void
    {
        $this->db->executeStatement("UPDATE core_config_value SET value = '20' WHERE name = 'delai_niveau_filtre_rouleau'");
        $now = 1000;
        $command = new F($this->tools, $this->sensors, $this->roller(fn() => null), $this->varDir . '/niveau-haut', function () use (&$now) {
            return $now;
        });
        $this->high();
        $command->tick();                       // niveau haut avant la pause
        $this->db->insert('timer', ['type' => 'filtre_rouleau', 'off_until' => date('Y-m-d H:i:s', time() + 600)]);
        $now += 60;
        $command->tick();                       // changement d'eau : niveau haut depuis 60 s, mais pause
        self::assertSame('state_97', $this->state('filtre_rouleau')['value']);
        self::assertSame([], $this->gpio->commands);

        $this->db->executeStatement("DELETE FROM timer WHERE type = 'filtre_rouleau'");
        $now += 1;
        $command->tick();                       // reprise : le niveau haut repart de zéro
        $now += 19;
        $command->tick();
        self::assertSame([], $this->gpio->commands);
        $now += 1;
        $command->tick();
        self::assertSame('state_3', $this->state('filtre_rouleau')['value']);
    }

    private function high(bool $high = true): void
    {
        $this->gpio->inputs['filtre_rouleau'] = $high ? 0 : 1;
    }

    /** Fait comme si la dernière avance datait de $seconds secondes. */
    private function ago(int $seconds): void
    {
        $this->db->executeStatement("UPDATE core_config_state SET created_at = ? WHERE path = 'filtre_rouleau'", [date('Y-m-d H:i:s', time() - $seconds)]);
    }

    public function testAdvanceOnlyAfterLevelHighForTheConfiguredDelay(): void
    {
        $this->db->executeStatement("UPDATE core_config_value SET value = '20' WHERE name = 'delai_niveau_filtre_rouleau'");
        $now = 1000;
        $command = new F($this->tools, $this->sensors, $this->roller(fn() => null), $this->varDir . '/niveau-haut', function () use (&$now) {
            return $now;
        });
        $this->high();
        $command->tick();                       // niveau haut depuis 0 s
        $now += 15;
        $command->tick();                       // 15 s : pas encore
        self::assertSame([], $this->gpio->commands);

        $this->high(false);                     // vague retombée : le compteur repart
        $now += 1;
        $command->tick();
        $this->high();
        $now += 1;
        $command->tick();
        $now += 19;
        $command->tick();                       // 19 s depuis la remontée : pas encore
        self::assertSame([], $this->gpio->commands);

        $now += 1;                              // 20 s continues : avance, même si le cron a été relancé entre-temps
        (new F($this->tools, $this->sensors, $this->roller(fn() => null), $this->varDir . '/niveau-haut', fn() => $now))->tick();
        self::assertSame('state_3', $this->state('filtre_rouleau')['value']);
        self::assertContains('moteur_filtre_rouleau:on', $this->gpio->commands);
    }

    public function testNormalLevelDoesNothing(): void
    {
        $this->command->tick();
        self::assertSame('state_2', $this->state('filtre_rouleau')['value']);
        self::assertSame([], $this->gpio->commands);
    }

    public function testHighLevelAdvancesPaperForConfiguredDuration(): void
    {
        $this->high();
        $this->command->tick();
        self::assertEqualsWithDelta(5.0, array_sum($this->slept), 0.01, 'moteur 5 s');
        self::assertFalse($this->gpio->relays[F::MOTOR], 'moteur coupé après l\'avance');
        self::assertSame('moteur_filtre_rouleau:off', end($this->gpio->commands));
        self::assertSame(['state_3', 0], [$this->state('filtre_rouleau')['value'], $this->state('filtre_rouleau')['error']]);
    }

    public function testDurationIsConfigurableAndBounded(): void
    {
        $this->db->executeStatement("UPDATE core_config_value SET value = '12' WHERE name = 'temps_moteur_filtre_rouleau'");
        $this->high();
        $this->command->tick();
        self::assertEqualsWithDelta(12.0, array_sum($this->slept), 0.01);

        $this->slept = [];
        $this->db->executeStatement("UPDATE core_config_value SET value = '500' WHERE name = 'temps_moteur_filtre_rouleau'");
        $this->ago(F::SETTLE_SECONDS);
        $this->command->tick();
        self::assertEqualsWithDelta(5.0, array_sum($this->slept), 0.01, 'hors bornes : valeur par défaut');
    }

    public function testDurationAcceptsTenthsOfSecond(): void
    {
        $this->db->executeStatement("UPDATE core_config_value SET value = '4.2' WHERE name = 'temps_moteur_filtre_rouleau'");
        $this->high();
        $this->command->tick();
        self::assertEqualsWithDelta(4.2, array_sum($this->slept), 0.01, 'durée issue du calibrage');
        self::assertStringContainsString('(4,2 s)', (string)$this->state('filtre_rouleau')['message']);
        $this->db->executeStatement("UPDATE core_config_value SET value = '4,2' WHERE name = 'temps_moteur_filtre_rouleau'");
        self::assertSame(4.2, $this->tools->config->getBoundedFloat('temps_moteur_filtre_rouleau'), 'virgule acceptée');
    }

    public function testWaitsForLevelToSettleBeforeNextAdvance(): void
    {
        $this->high();
        $this->command->tick();
        $this->slept = [];
        $this->command->tick(); // juste après : on laisse redescendre
        self::assertSame([], $this->slept);
        self::assertSame('state_3', $this->state('filtre_rouleau')['value']);
    }

    public function testErrorAfterMaxAdvancesThenNoMoreAdvance(): void
    {
        $this->high();
        for ($i = 1; $i <= F::MAX_ADVANCES; $i++) {
            $this->command->tick();
            $this->ago(F::SETTLE_SECONDS);
        }
        self::assertSame('state_5', $this->state('filtre_rouleau')['value']);
        $this->slept = [];
        $this->command->tick();
        self::assertSame(['state_1', 1], [$this->state('filtre_rouleau')['value'], $this->state('filtre_rouleau')['error']]);
        $this->command->tick();
        self::assertSame([], $this->slept, 'rouleau vide ou bloqué : plus d\'avance');
        self::assertFalse($this->gpio->relays[F::MOTOR]);

        $this->high(false); // papier changé : niveau normal
        $this->command->tick();
        self::assertSame(['state_2', 0], [$this->state('filtre_rouleau')['value'], $this->state('filtre_rouleau')['error']]);
        $this->high();
        $this->command->tick();
        self::assertSame('state_3', $this->state('filtre_rouleau')['value'], 'compteur remis à zéro');
    }

    public function testLevelBackToNormalResetsCounter(): void
    {
        $this->high();
        $this->command->tick();
        $this->high(false);
        $this->command->tick();
        $this->high();
        $this->command->tick();
        self::assertSame('state_3', $this->state('filtre_rouleau')['value']);
    }

    public function testMotorStoppedIfGpioFailsDuringAdvance(): void
    {
        $this->high();
        $command = new F($this->tools, $this->sensors, $this->roller(function () {
            throw new \App\Gpio\GpioException('coupure');
        }));
        try {
            $command->tick();
            self::fail('exception attendue');
        } catch (\App\Gpio\GpioException) {
        }
        self::assertFalse($this->gpio->relays[F::MOTOR]);
        self::assertSame('moteur_filtre_rouleau:off', end($this->gpio->commands));
    }
}
