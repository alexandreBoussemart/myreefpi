<?php

namespace App\Tests\Unit\Cron;

use App\Command\Cron\DosageCommand;
use App\Repository\DosingRepository;
use App\Service\Dosing;
use App\Service\DosingException;
use App\Service\HeldRun;

/** Pompes doseuses : calibrage, durée de marche, bornes par dose, créneaux (une seule fois, rattrapage limité). */
final class DosingTest extends CronTestCase
{
    private DosingRepository $repo;
    private Dosing $dosing;
    /** @var list<float> */
    private array $slept = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([1, 2, 3] as $id) {
            $this->db->insert('dosing_pump', ['id' => $id, 'relay' => 'dose_' . $id, 'name' => 'Pompe doseuse ' . $id]);
        }
        $this->repo = new DosingRepository($this->db);
        $this->dosing = new Dosing($this->repo, $this->tools->relay, $this->varDir . '/lock', function (float $s) {
            $this->slept[] = $s;
        });
    }

    private function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('today ' . $time);
    }

    public function testUncalibratedPumpNeverDoses(): void
    {
        try {
            $this->dosing->dose(1, 5);
            self::fail('dose sans calibrage');
        } catch (DosingException $e) {
            self::assertStringContainsString('non calibrée', $e->getMessage());
        }
        self::assertSame([], $this->gpio->commands);
        self::assertSame(0, (int)$this->db->fetchOne('SELECT ok FROM dosing_log'), 'refus journalisé');
    }

    public function testHeldCalibrationStartStopAndOnePumpAtATime(): void
    {
        $held = new HeldRun($this->tools->relay, $this->varDir);
        $dosing = new Dosing($this->repo, $this->tools->relay, $this->varDir . '/lock', fn(float $s) => null, $held);
        $t = microtime(true); // le refus d'une 2e pompe lit l'heure réelle
        $held->start('dose_1', Dosing::CALIBRATION_MAX_SECONDS, $t);
        self::assertTrue($this->relayOn('dose_1'));
        self::assertTrue($held->running('dose_1', $t + 1));
        try {
            $dosing->calibrationStep(2, 'start');
            self::fail('deuxième pompe pendant un calibrage');
        } catch (DosingException $e) {
            self::assertStringContainsString('tourne déjà', $e->getMessage());
        }
        for ($i = 1; $i <= 20; $i++) {
            self::assertTrue($held->keep('dose_1', $t + $i)['running']);
        }
        self::assertSame(['seconds' => 20.4, 'error' => null], $held->stop('dose_1', $t + 20.4));
        self::assertFalse($this->relayOn('dose_1'), 'pompe coupée');

        $held->start('dose_1', 300, $t);
        $held->keep('dose_1', $t + 1);
        $lost = $held->stop('dose_1', $t + 30);
        self::assertSame(4.0, $lost['seconds'], 'coupée par le watchdog 3 s après la dernière confirmation');
        self::assertNotNull($lost['error']);

        self::assertEqualsWithDelta(100 / 40, $dosing->calibrate(1, 40, 100), 0.0001, '100 ml en 40 s');
    }

    private function relayOn(string $relay): bool
    {
        return $this->gpio->relays[$relay];
    }

    public function testCalibrationGivesRunningTime(): void
    {
        $flow = $this->dosing->calibrate(1, 30, 15); // 15 ml en 30 s
        self::assertEqualsWithDelta(0.5, $flow, 0.0001);
        $pump = $this->repo->find(1);
        self::assertNotNull($pump);
        self::assertSame(100.0, Dosing::secondsFor($pump, Dosing::CHECK_ML), '50 ml : 100 s');
        self::assertNotNull($pump['calibrated_at']);
    }

    public function testDoseRunsPumpForComputedTimeThenStops(): void
    {
        $this->dosing->calibrate(2, 30, 15);
        self::assertSame(10.0, $this->dosing->dose(2, 5));
        self::assertEqualsWithDelta(10.0, array_sum($this->slept), 0.01);
        self::assertFalse($this->gpio->relays['dose_2']);
        self::assertSame('dose_2:off', end($this->gpio->commands));
        self::assertEqualsWithDelta(5.0, $this->repo->dosedOn(2, new \DateTimeImmutable()), 0.01);
    }

    public function testNoDailyCapButPrimingIsNotCounted(): void
    {
        $this->dosing->calibrate(1, 10, 10); // 1 ml/s
        $this->dosing->dose(1, 60);
        $this->dosing->dose(1, 60); // pas de plafond journalier
        $this->dosing->run(1, 5, 'amorcage'); // l'amorçage ne va pas dans le bac
        self::assertEqualsWithDelta(120.0, $this->repo->dosedOn(1, new \DateTimeImmutable()), 0.01);
    }

    public function testBoundsOnQuantityAndDuration(): void
    {
        $this->dosing->calibrate(1, 100, 10); // 0,1 ml/s
        $this->repo->savePump(1, 'KH', true);
        foreach ([0.0, 101.0, 80.0] as $ml) { // 80 ml = 800 s > 600 s
            try {
                $this->dosing->dose(1, $ml);
                self::fail("$ml ml accepté");
            } catch (DosingException) {
            }
        }
        $this->expectException(DosingException::class);
        $this->dosing->run(1, 500, 'amorcage');
    }

    public function testScheduleIsDueOnlyOnceAndWithinCatchUp(): void
    {
        $this->dosing->calibrate(1, 10, 10);
        $this->repo->replaceSchedules(1, [['time' => '08:00', 'ml' => 2.0, 'days' => '1234567', 'enabled' => true]]);
        self::assertSame([], $this->dosing->due($this->at('07:59')), 'pas avant l\'heure');
        self::assertCount(1, $this->dosing->due($this->at('08:03')), 'rattrapage dans les 5 min');
        self::assertSame([], $this->dosing->due($this->at('08:05')), 'trop tard : jamais versé en retard');

        $command = new DosageCommand($this->tools, $this->dosing, $this->repo);
        $command->tick($this->at('08:00'));
        self::assertSame('state_2', $this->state('dosage')['value']);
        self::assertEqualsWithDelta(2.0, array_sum($this->slept), 0.01);
        self::assertSame([], $this->dosing->due($this->at('08:01')), 'déjà versé aujourd\'hui');
    }

    public function testCronErrorClearedButRefusedDoseKept(): void
    {
        $command = new DosageCommand($this->tools, $this->dosing, $this->repo);
        $this->tools->states->set('dosage', 'state_1', true, 'Pompes doseuses - ERREUR - dose refusée');
        $command->tick($this->at('12:00'));
        self::assertSame('state_1', $this->state('dosage')['value'], 'une dose refusée reste signalée');
        $this->tools->states->set('dosage', 'state_3', true, 'Pompes doseuses - ERREUR GPIO');
        $command->tick($this->at('12:00'));
        self::assertSame('state_2', $this->state('dosage')['value'], 'erreur GPIO levée au passage suivant');
    }

    public function testInterruptedDoseIsNeverStartedAgain(): void
    {
        $this->dosing->calibrate(1, 10, 10); // 1 ml/s
        $this->repo->fill(1, 1000);
        $this->repo->replaceSchedules(1, [['time' => '08:00', 'ml' => 10.0, 'days' => '1234567', 'enabled' => true]]);
        $command = new DosageCommand($this->tools, $this->dosing, $this->repo);
        $this->gpio->onSet = function (FakeGpioClient $gpio): void {
            $gpio->down = array_sum($this->slept) >= 9; // panne après 9 s sur 10
        };
        $command->tick($this->at('08:00'));
        self::assertSame(['state_1', 1], [$this->state('dosage')['value'], $this->state('dosage')['error']]);
        self::assertStringContainsString('environ 9 ml versés sur 10', $this->state('dosage')['message']);
        self::assertSame(991.0, $this->repo->find(1)['remaining_ml'] ?? null, 'bidon : 9 ml tirés');

        $this->gpio->onSet = null;
        $this->gpio->down = false;
        $command->tick($this->at('08:01'));
        self::assertEqualsWithDelta(9.0, array_sum($this->slept), 0.01, 'pas de deuxième dose');
        self::assertSame('state_1', $this->state('dosage')['value'], 'toujours signalée');
    }

    public function testDoseIsRecordedBeforeThePumpStarts(): void
    {
        $this->dosing->calibrate(1, 10, 10);
        $this->repo->replaceSchedules(1, [['time' => '08:00', 'ml' => 5.0, 'days' => '1234567', 'enabled' => true]]);
        $handled = null;
        $this->gpio->onSet = function () use (&$handled): void {
            $handled ??= $this->dosing->due($this->at('08:01')) === []; // planificateur arrêté net à cet instant : pas de reprise
        };
        $this->dosing->dose(1, 5, 'auto', $this->repo->schedules(1)[0]['id']);
        self::assertTrue($handled);
        self::assertEqualsWithDelta(5.0, $this->repo->dosedOn(1, new \DateTimeImmutable()), 0.01);
    }

    public function testDoseThatNeverStartedIsCaughtUp(): void
    {
        $this->dosing->calibrate(1, 10, 10);
        $this->repo->replaceSchedules(1, [['time' => '08:00', 'ml' => 2.0, 'days' => '1234567', 'enabled' => true]]);
        $command = new DosageCommand($this->tools, $this->dosing, $this->repo);
        $this->gpio->down = true;
        try {
            $command->tick($this->at('08:00'));
            self::fail('erreur GPIO attendue');
        } catch (\App\Gpio\GpioException) {
        }
        $this->gpio->down = false;
        $command->tick($this->at('08:01'));
        self::assertEqualsWithDelta(2.0, $this->repo->dosedOn(1, new \DateTimeImmutable()), 0.01);
    }

    public function testScheduleFilters(): void
    {
        $this->dosing->calibrate(1, 10, 10);
        $otherDay = (string)(((int)$this->at('08:00')->format('N')) % 7 + 1);
        $this->repo->replaceSchedules(1, [
            ['time' => '08:00', 'ml' => 1.0, 'days' => $otherDay, 'enabled' => true],
            ['time' => '08:00', 'ml' => 1.0, 'days' => '1234567', 'enabled' => false],
        ]);
        $this->repo->replaceSchedules(2, [['time' => '08:00', 'ml' => 1.0, 'days' => '1234567', 'enabled' => true]]); // pompe 2 non calibrée
        self::assertSame([], $this->dosing->due($this->at('08:00')));
        $this->repo->replaceSchedules(1, [['time' => '08:00', 'ml' => 1.0, 'days' => '1234567', 'enabled' => true]]);
        $this->repo->savePump(1, 'Pompe doseuse 1', false);
        self::assertSame([], $this->dosing->due($this->at('08:00')), 'pompe désactivée');
    }

    public function testRefusedScheduledDoseRaisesCriticalStateOnce(): void
    {
        $this->dosing->calibrate(1, 100, 0.1); // 0,001 ml/s : 5 ml demanderaient 5000 s
        $this->repo->savePump(1, 'Magnésium', true);
        $this->repo->replaceSchedules(1, [['time' => '08:00', 'ml' => 5.0, 'days' => '1234567', 'enabled' => true]]);
        $command = new DosageCommand($this->tools, $this->dosing, $this->repo);
        $command->tick($this->at('08:00'));
        self::assertSame(['state_1', 1], [$this->state('dosage')['value'], $this->state('dosage')['error']]);
        self::assertStringContainsString('Magnésium : 5 ml demanderaient', $this->state('dosage')['message']);
        self::assertSame([], $this->dosing->due($this->at('08:01')), 'refus = créneau traité, pas de nouvel essai');
        self::assertSame([], $this->slept);
    }
}
