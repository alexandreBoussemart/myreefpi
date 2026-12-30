<?php

namespace App\Tests\Unit\Cron;

use App\Repository\FeedingRepository;
use App\Service\Feeding;
use App\Service\Pauses;

/** Pause brassage / pompe de remontée (changement d'eau) : prises coupées puis seules celles-ci rallumées à la fin. */
final class PausesTest extends CronTestCase
{
    private Pauses $pauses;
    private FeedingRepository $feedingRepo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->insert('feeding_settings', ['id' => 1, 'portion_seconds' => 3]);
        $this->feedingRepo = new FeedingRepository($this->db);
        foreach (['timer_brassage' => '25 minutes', 'timer_remontee' => '25 minutes', 'timer_ecumeur' => '25 minutes'] as $name => $value) {
            $this->db->insert('core_config_value', ['name' => $name, 'value' => $value, 'type' => 'string']);
        }
        $this->pauses = new Pauses($this->tools->timers, $this->tools->config, $this->tools->relay, $this->feedingRepo);
    }

    public function testBrassagePauseStopsRunningPumpsAndResumesOnlyThose(): void
    {
        $this->gpio->relays['brassage_2'] = false; // éteinte à la main avant la pause
        $now = new \DateTimeImmutable('2026-11-28 10:00:00');
        $until = $this->pauses->pause('brassage', $now);

        self::assertSame('2026-11-28 10:25:00', $until->format('Y-m-d H:i:s'));
        self::assertFalse($this->on('brassage_1'));
        self::assertTrue($this->on('brassage_3'), 'prise 3 non attribuée : jamais coupée par une pause');
        self::assertTrue($this->on('pompe_remontee'), 'la pause brassage ne touche pas la remontée');
        self::assertSame([], $this->pauses->resumeExpired(new \DateTimeImmutable('2026-11-28 10:24:59')), 'pas avant l\'heure');

        self::assertSame(['brassage'], $this->pauses->resumeExpired(new \DateTimeImmutable('2026-11-28 10:25:00')));
        self::assertTrue($this->on('brassage_1'));
        self::assertTrue($this->on('brassage_3'));
        self::assertFalse($this->on('brassage_2'), 'une pompe éteinte avant la pause reste éteinte');
        self::assertFalse($this->tools->timers->has('brassage'));
    }

    public function testRemonteePauseAndManualResume(): void
    {
        $this->pauses->pause('remontee', new \DateTimeImmutable());
        self::assertFalse($this->on('pompe_remontee'));
        self::assertTrue($this->on('brassage_1'), 'la remontée seule');
        $this->pauses->resume('remontee');
        self::assertTrue($this->on('pompe_remontee'));
    }

    public function testInvalidOrZeroDurationFallsBackTo25Minutes(): void
    {
        $now = new \DateTimeImmutable('2026-11-28 10:00:00');
        foreach (['n\'importe quoi', '0 minutes', ''] as $value) {
            $this->db->update('core_config_value', ['value' => $value], ['name' => 'timer_brassage']);
            self::assertSame('10:25', $this->pauses->pause('brassage', $now)->format('H:i'), "durée « $value »");
        }
    }

    public function testMinutesFollowsSettingAndFallsBackTo25(): void
    {
        $now = new \DateTimeImmutable('2026-11-28 10:00:00');
        $this->db->update('core_config_value', ['value' => '40 minutes'], ['name' => 'timer_brassage']);
        self::assertSame(40, $this->pauses->minutes('brassage', $now));
        $this->db->update('core_config_value', ['value' => '0 minutes'], ['name' => 'timer_brassage']);
        self::assertSame(25, $this->pauses->minutes('brassage', $now));
    }

    public function testEcumeurPauseTouchesNoRelay(): void
    {
        $before = $this->gpio->relays;
        $this->pauses->pause('ecumeur', new \DateTimeImmutable());
        self::assertSame($before, $this->gpio->relays);
        self::assertTrue($this->tools->timers->has('ecumeur'));
    }

    public function testFeedingDoesNotRestartPumpsHeldByBrassagePause(): void
    {
        $feeding = new Feeding($this->feedingRepo, $this->tools->relay, $this->tools->timers, static function (): void {
        }, static function (): void {
        });
        $now = new \DateTimeImmutable('2026-11-28 10:00:00');
        $feeding->feed(1);                                   // mode nourrissage : brassage coupé 3 min
        $this->pauses->pause('brassage', $now);              // puis pause brassage de 25 min
        self::assertTrue($feeding->resumeCirculation($now, true));
        self::assertFalse($this->on('brassage_1'), 'fin du nourrissage : la pause brassage tient les pompes');

        $this->pauses->resumeExpired(new \DateTimeImmutable('2026-11-28 10:25:00'));
        self::assertTrue($this->on('brassage_1'), 'rallumées à la fin de la pause brassage');
        self::assertTrue($this->on('brassage_2'));
    }

    public function testPauseIsRefusedWhenGpioIsDown(): void
    {
        $this->gpio->down = true;
        foreach (['brassage', 'remontee'] as $type) {
            try {
                $this->pauses->pause($type, new \DateTimeImmutable());
                self::fail('pause acceptée alors que les pompes tournent');
            } catch (\App\Gpio\GpioException) {
            }
            self::assertFalse($this->tools->timers->has($type));
        }
    }

    public function testPumpsAlreadyCutAreRestartedWhenThePauseFails(): void
    {
        $this->gpio->onSet = static function (FakeGpioClient $gpio, string $relay, bool $on): void {
            if ($relay === 'brassage_2' && !$on) {
                throw new \App\Gpio\GpioException('délai dépassé');
            }
        };
        try {
            $this->pauses->pause('brassage', new \DateTimeImmutable());
            self::fail('erreur GPIO attendue');
        } catch (\App\Gpio\GpioException) {
        }
        self::assertTrue($this->on('brassage_1'), 'aucune pause : la pompe ne doit pas rester coupée');
        self::assertFalse($this->tools->timers->has('brassage'));
    }

    public function testGpioDownKeepsPauseForRetry(): void
    {
        $this->pauses->pause('brassage', new \DateTimeImmutable('-30 minutes'));
        $this->gpio->down = true;
        try {
            $this->pauses->resumeExpired(new \DateTimeImmutable());
            self::fail('erreur GPIO attendue');
        } catch (\App\Gpio\GpioException) {
        }
        self::assertTrue($this->tools->timers->has('brassage'), 'pause conservée : nouvel essai au passage suivant');
        $this->gpio->down = false;
        $this->pauses->resumeExpired(new \DateTimeImmutable());
        self::assertTrue($this->on('brassage_1'));
    }

    /** état d'une prise (méthode : PHPStan ne fige pas la valeur entre deux assertions) */
    private function on(string $relay): bool
    {
        return $this->gpio->relays[$relay];
    }
}
