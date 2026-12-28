<?php

namespace App\Tests\Unit\Cron;

use App\Command\Cron\ReservesCommand;
use App\Repository\DosingRepository;
use App\Repository\FilterRollRepository;
use App\Service\Dosing;
use App\Service\FilterRoller;
use App\Service\Reserves;

/** Réserves : bidons des pompes doseuses (ml tirés déduits) et rouleau du filtre (avances comptées), alertes « bientôt vide ». */
final class ReservesTest extends CronTestCase
{
    private DosingRepository $dosingRepo;
    private FilterRollRepository $rollRepo;
    private Dosing $dosing;
    private FilterRoller $roller;
    private Reserves $reserves;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([1, 2, 3] as $id) {
            $this->db->insert('dosing_pump', ['id' => $id, 'relay' => 'dose_' . $id, 'name' => 'Balling ' . $id, 'flow_ml_s' => 1.0]);
        }
        $this->db->insert('core_config_value', ['name' => 'temps_moteur_filtre_rouleau', 'value' => '5', 'type' => 'numeric', 'groupe' => 6, 'label' => 'durée']);
        $this->dosingRepo = new DosingRepository($this->db);
        $this->rollRepo = new FilterRollRepository($this->db);
        $this->dosing = new Dosing($this->dosingRepo, $this->tools->relay, $this->varDir . '/lock', fn() => null);
        $this->roller = new FilterRoller($this->tools->relay, $this->tools->config, $this->tools->logs, $this->rollRepo, fn() => null, $this->varDir . '/calibrage.json');
        $this->reserves = new Reserves($this->dosingRepo, $this->rollRepo, $this->roller);
    }

    private function tick(): void
    {
        (new ReservesCommand($this->tools, $this->reserves))->tick(new \DateTimeImmutable());
    }

    public function testBottleNotTrackedUntilFilled(): void
    {
        $this->dosing->dose(1, 10);
        $b = $this->reserves->bottles(new \DateTimeImmutable())[1];
        self::assertFalse($b['tracked']);
        self::assertFalse($b['low']);
        $this->tick();
        self::assertSame('state_2', $this->state('bidons')['value']);
    }

    public function testDosesPrimingAndRunsAreDeducted(): void
    {
        $this->dosingRepo->fill(1, 1000);
        $this->dosing->dose(1, 30);                 // 30 ml versés
        $this->dosing->run(1, 20, 'amorcage');      // 20 s à 1 ml/s
        $this->dosing->calibrate(1, 10, 10);        // calibrage : le débit est enregistré, rien n'est tiré
        $b = $this->reserves->bottles(new \DateTimeImmutable())[1];
        self::assertSame(950.0, $b['remaining']);
        self::assertSame(95, $b['percent']);
    }

    public function testDaysLeftFromScheduleAndAlertThenRefill(): void
    {
        $this->dosingRepo->replaceSchedules(2, [['time' => '08:00', 'ml' => 20.0, 'days' => '1234567', 'enabled' => true], ['time' => '20:00', 'ml' => 20.0, 'days' => '1234567', 'enabled' => true]]);
        $this->dosingRepo->fill(2, 1000);
        $b = $this->reserves->bottles(new \DateTimeImmutable())[2];
        self::assertSame(40.0, $b['per_day']);
        self::assertSame(25.0, $b['days']);
        $this->tick();
        self::assertSame('state_2', $this->state('bidons')['value']);

        $this->dosingRepo->draw(2, 820); // reste 180 ml = 4,5 jours
        $this->tick();
        $state = $this->state('bidons');
        self::assertSame(['state_1', 1], [$state['value'], (int)$state['error']]);
        self::assertStringContainsString('Balling 2 : 180 ml restants (environ 4,5 jours)', $state['message']);

        $this->dosingRepo->fill(2, 5000);
        $this->tick();
        self::assertSame('state_2', $this->state('bidons')['value'], 'bidon rempli : retour à la normale');
    }

    public function testInactivePumpNeverAlerts(): void
    {
        $this->dosingRepo->fill(3, 1000);
        $this->dosingRepo->draw(3, 990);
        $this->dosingRepo->savePump(3, 'Balling 3', false);
        self::assertFalse($this->reserves->bottles(new \DateTimeImmutable())[3]['low']);
    }

    public function testRollRemainingLengthFromSpeed(): void
    {
        self::assertFalse($this->reserves->roll(new \DateTimeImmutable())['tracked']);

        $this->rollRepo->change();                 // rouleau neuf de 28 m (défaut), vitesse inconnue
        for ($i = 0; $i < 40; $i++) {
            $this->roller->advance();              // 5 s chacune
        }
        $this->db->executeStatement('UPDATE filter_advance SET created_at = ?', [date('Y-m-d H:i:s', time() - 30 * 86400)]); // étalées : rythme récent nul
        $roll = $this->reserves->roll(new \DateTimeImmutable());
        self::assertSame([28.0, 40, 200.0], [$roll['length_m'], $roll['advances'], $roll['motor_seconds']]);
        self::assertNull($roll['remaining_m'], 'vitesse inconnue : pas de longueur restante');
        $this->tick();
        self::assertSame('state_2', $this->state('rouleau')['value']);

        $this->rollRepo->setSpeed(10);             // 10 cm/s : avance de 50 cm, 200 s = 20 m déroulés, 8 m restants
        $roll = $this->reserves->roll(new \DateTimeImmutable());
        self::assertSame([50.0, 20.0, 8.0, 16, 29], [$roll['advance_cm'], $roll['used_m'], $roll['remaining_m'], $roll['remaining_advances'], $roll['percent']]);
        self::assertFalse($roll['low']);

        for ($i = 0; $i < 13; $i++) {              // 53 avances : 1,5 m restants (5 %)
            $this->roller->advance();
        }
        $this->tick();
        self::assertSame('state_1', $this->state('rouleau')['value']);
        self::assertStringContainsString('environ 1,5 m de papier (3 avances)', $this->state('rouleau')['message']);

        $this->rollRepo->change();                 // rouleau neuf : compteurs à 0, vitesse gardée
        $this->tick();
        self::assertSame('state_2', $this->state('rouleau')['value']);
        self::assertSame(28.0, $this->reserves->roll(new \DateTimeImmutable())['remaining_m']);
    }

    public function testCalibrationStartKeepStop(): void
    {
        $this->rollRepo->change();
        $t = 1000.0;
        $this->roller->calibrationStart($t);
        self::assertTrue($this->motorOn(), 'moteur en marche');
        self::assertTrue($this->roller->calibrating($t + 1));
        for ($i = 1; $i <= 12; $i++) {
            self::assertTrue($this->roller->calibrationKeep($t + $i)['running']);
        }
        $stop = $this->roller->calibrationStop($t + 12.4);
        self::assertSame(['seconds' => 12.4, 'error' => null], $stop);
        self::assertFalse($this->motorOn(), 'moteur coupé');
        self::assertFalse($this->roller->calibrating($t + 13));
        self::assertSame(12.4, $this->rollRepo->get()['motor_seconds'], 'papier du calibrage compté');
    }

    public function testCalibrationStopsAtMaxAndWhenConfirmationIsLost(): void
    {
        $t = 1000.0;
        $this->roller->calibrationStart($t);
        for ($i = 1; $i < 60; $i++) {
            $this->roller->calibrationKeep($t + $i);
        }
        $keep = $this->roller->calibrationKeep($t + 60.5);
        self::assertSame([false, 60.0, null], [$keep['running'], $keep['seconds'], $keep['error']], 'arrêt à 60 s');
        self::assertFalse($this->motorOn());

        $this->roller->calibrationStart($t);
        $this->roller->calibrationKeep($t + 1);
        $stop = $this->roller->calibrationStop($t + 30);   // page fermée : plus de confirmation depuis 1 s
        self::assertSame(4.0, $stop['seconds'], 'coupé par le watchdog 3 s après la dernière confirmation');
        self::assertStringContainsString('interrompu', (string)$stop['error']);
        self::assertSame('Aucun calibrage en cours.', $this->roller->calibrationStop()['error']);
    }

    public function testManualRunIsNotACalibration(): void
    {
        $t = 1000.0;
        $this->roller->calibrationStart($t, true);
        for ($i = 1; $i <= 90; $i++) {
            self::assertTrue($this->roller->calibrationKeep($t + $i)['running'], 'marche manuelle au-delà de 60 s');
        }
        self::assertSame(['seconds' => 90.3, 'error' => null], $this->roller->calibrationStop($t + 90.3));
        self::assertFalse($this->motorOn());
        self::assertSame(0.0, (float)$this->rollRepo->get()['cm_per_s'], 'vitesse du papier inchangée');
    }

    private function motorOn(): bool
    {
        return $this->gpio->relays[FilterRoller::MOTOR];
    }

    public function testDaysFormat(): void
    {
        self::assertSame(['1 jour', '4,5 jours', '12 jours'], [Reserves::days(1), Reserves::days(4.5), Reserves::days(12.4)]);
    }
}
