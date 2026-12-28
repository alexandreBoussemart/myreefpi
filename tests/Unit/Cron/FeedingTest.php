<?php

namespace App\Tests\Unit\Cron;

use App\Command\Cron\NourrissageCommand;
use App\Repository\FeedingRepository;
use App\Service\Feeding;

/** Nourrissage : portions, créneaux (une fois par jour, rattrapage limité), désactivation du jour depuis l'accueil. */
final class FeedingTest extends CronTestCase
{
    private FeedingRepository $repo;
    private Feeding $feeding;
    private NourrissageCommand $command;
    /** @var list<float> */
    private array $slept = [];
    /** @var list<string> moteur en marche à chaque pas de la marche chronométrée */
    private array $motors = [];
    /** @var list<array{seconds: float, circulation: bool, feeder: bool}> attentes « eau calme » avant distribution */
    private array $waits = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->insert('feeding_settings', ['id' => 1, 'portion_seconds' => 3]);
        $this->repo = new FeedingRepository($this->db);
        $this->feeding = new Feeding($this->repo, $this->tools->relay, $this->tools->timers, function (float $s) {
            $this->slept[] = $s;
            self::assertTrue($this->gpio->relays['nourrisseur'] || $this->gpio->relays['nourrisseur_coraux'], 'moteur en marche pendant la distribution');
            $this->motors[] = $this->gpio->relays['nourrisseur_coraux'] ? 'coraux' : 'poissons';
        }, function (float $s) {
            $this->waits[] = ['seconds' => $s, 'circulation' => $this->gpio->relays['brassage_1'], 'feeder' => $this->gpio->relays['nourrisseur']];
        });
        $this->command = new NourrissageCommand($this->tools, $this->feeding, $this->repo);
        $this->repo->replaceSchedules([
            ['time' => '08:00', 'portions' => 2, 'days' => '1234567', 'enabled' => true],
            ['time' => '19:00', 'portions' => 1, 'days' => '1234567', 'enabled' => true],
        ]);
    }

    private function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('today ' . $time);
    }

    public function testPortionsSetRunningTime(): void
    {
        self::assertSame(6.0, $this->feeding->feed(2));
        self::assertEqualsWithDelta(6.0, array_sum($this->slept), 0.01);
        self::assertFalse($this->gpio->relays['nourrisseur']);
        $this->expectException(\InvalidArgumentException::class);
        $this->feeding->feed(11);
    }

    public function testScheduledFeedingOnceWithinCatchUp(): void
    {
        self::assertSame([], $this->feeding->due($this->at('07:59')));
        $this->command->tick($this->at('08:02'));
        self::assertEqualsWithDelta(6.0, array_sum($this->slept), 0.01);
        self::assertSame('state_2', $this->state('nourrissage')['value']);
        self::assertSame([], $this->feeding->due($this->at('08:03')), 'déjà distribué');
        self::assertSame([], $this->feeding->due($this->at('19:05')), 'trop tard : jamais en retard');
        self::assertSame(['fait', 'manque'], array_column($this->feeding->today($this->at('19:10')), 'status'));
    }

    public function testSkipTodayFromDashboard(): void
    {
        $this->repo->setSkipDate($this->at('00:00')->format('Y-m-d'));
        self::assertSame(['desactive', 'desactive'], array_column($this->feeding->today($this->at('07:00')), 'status'));
        $this->command->tick($this->at('08:00'));
        self::assertSame([], $this->slept, 'rien distribué');
        self::assertSame(['saute', 'desactive'], array_column($this->feeding->today($this->at('08:01')), 'status'));
        self::assertSame([], $this->feeding->due($this->at('08:01')), 'créneau sauté = traité');

        $this->repo->setSkipDate($this->at('00:00')->modify('-1 day')->format('Y-m-d')); // désactivation d'hier : sans effet
        $this->command->tick($this->at('19:00'));
        self::assertEqualsWithDelta(3.0, array_sum($this->slept), 0.01);
    }

    public function testFeedingPausesCirculationThenResumes(): void
    {
        $this->gpio->relays['brassage_2'] = false; // déjà éteinte à la main : ne sera pas rallumée
        $this->feeding->feed(1);
        self::assertSame([false, false, true], [$this->gpio->relays['brassage_1'], $this->gpio->relays['brassage_2'], $this->gpio->relays['brassage_3']]);
        self::assertNotContains('ecumeur:off', $this->gpio->commands, 'écumeur non concerné');
        $pause = $this->repo->pause();
        self::assertSame(['brassage_1'], $pause['relays']);
        $until = new \DateTimeImmutable((string)$pause['until']);
        self::assertEqualsWithDelta(180, $until->getTimestamp() - time(), 5, '3 minutes par défaut');

        self::assertFalse($this->feeding->resumeCirculation($until->modify('-1 second')), 'pas encore');
        self::assertTrue($this->feeding->resumeCirculation($until));
        self::assertSame([true, false, true], [$this->gpio->relays['brassage_1'], $this->gpio->relays['brassage_2'], $this->gpio->relays['brassage_3']]);
        self::assertNull($this->repo->pause()['until']);
    }

    public function testNoPauseForTestOrWhenDisabled(): void
    {
        $this->feeding->feed(1, 'test');
        self::assertTrue($this->gpio->relays['brassage_1'], 'tester une portion : brassage non coupé');
        $this->repo->setPauseMinutes(0);
        $this->feeding->feed(1);
        self::assertTrue($this->gpio->relays['brassage_1'], 'mode nourrissage désactivé (0 min)');
    }

    public function testGpioFailureIsRecorded(): void
    {
        $this->gpio->down = true;
        try {
            $this->command->tick($this->at('08:00'));
            self::fail('erreur GPIO attendue');
        } catch (\App\Gpio\GpioException) {
        }
        self::assertSame(['erreur', 'a_venir'], array_column($this->feeding->today($this->at('08:01')), 'status'));
    }

    public function testCronErrorClearedByNextSuccessfulPass(): void
    {
        $this->tools->states->set('nourrissage', 'state_4', true, 'Cron nourrissage - ERREUR - colonne manquante');
        $this->command->tick($this->at('12:00')); // aucun repas dû
        self::assertSame('state_2', $this->state('nourrissage')['value'], 'erreur passagère levée sans attendre le prochain repas');
    }

    public function testCoralFeederHasItsOwnMotorPortionAndSchedules(): void
    {
        $this->repo->setPortionSeconds(1.5, 2);
        $this->repo->replaceSchedules([['time' => '08:00', 'portions' => 2, 'days' => '1234567', 'enabled' => true]], 2);
        self::assertCount(2, $this->repo->schedules(1), 'créneaux des poissons inchangés');
        self::assertSame(3.0, $this->repo->portionSeconds(1));

        self::assertSame(3.0, $this->feeding->feed(2, 'manuel', null, 2), '2 portions de 1,5 s');
        self::assertSame(['coraux'], array_values(array_unique($this->motors)), 'seul le moteur des coraux tourne');
        self::assertFalse($this->gpio->relays['nourrisseur_coraux']);
        self::assertSame(2, (int)$this->db->fetchOne('SELECT feeder FROM feeding_log ORDER BY id DESC LIMIT 1'));

        // 8 h : poissons (2 × 3 s) et coraux (2 × 1,5 s) au même créneau, une seule attente « eau calme »
        $this->motors = [];
        $this->slept = [];
        $this->waits = [];
        $this->feeding->resumeCirculation($this->at('08:00'), true); // brassage rallumé
        $this->command->tick($this->at('08:01'));
        self::assertEqualsWithDelta(9.0, array_sum($this->slept), 0.01);
        self::assertSame(['poissons', 'coraux'], array_values(array_unique($this->motors)));
        self::assertCount(1, $this->waitsSoFar(), 'brassage coupé une fois pour les deux');
        self::assertSame([[1, 'fait'], [2, 'fait'], [1, 'a_venir']], array_map(fn(array $t) => [$t['feeder'], $t['status']], $this->feeding->today($this->at('08:02'))));
        $this->expectException(\InvalidArgumentException::class);
        $this->feeding->feed(1, 'manuel', null, 3);
    }

    public function testWaterCalmsDownBeforeFeeding(): void
    {
        $this->feeding->feed(1);
        self::assertSame([['seconds' => 15.0, 'circulation' => false, 'feeder' => false]], $this->waits, 'brassage coupé, 15 s d\'attente, puis moteur');

        $this->feeding->feed(1); // brassage déjà coupé (pause en cours) : pas de nouvelle attente
        self::assertCount(1, $this->waitsSoFar());
    }

    public function testNoWaitForTestPortionOrWhenSetToZero(): void
    {
        $this->feeding->feed(1, 'test');
        self::assertSame([], $this->waits, 'test : brassage non coupé, pas d\'attente');
        $this->repo->setCalmSeconds(0);
        $this->feeding->feed(1);
        self::assertSame([], $this->waits, '0 s : distribution immédiate');
        self::assertFalse($this->gpio->relays['brassage_1'], 'le brassage est quand même coupé');
    }

    /** @return list<array{seconds: float, circulation: bool, feeder: bool}> (méthode : PHPStan ne fige pas le tableau entre deux assertions) */
    private function waitsSoFar(): array
    {
        return $this->waits;
    }
}
