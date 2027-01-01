<?php

namespace App\Tests\Unit\Cron;

use App\Command\Cron\CheckControleCommand;
use App\Domain\Equipment as E;
use App\Mail\AlertClock;
use App\Mail\AlertMailer;
use App\Mail\StartupReport;
use App\Repository\MeasureRepository;
use App\Service\Reminders;
use Symfony\Component\Console\Tester\CommandTester;

/** Démarrage du Pi, déploiement, service GPIO relancé : une seule notification, sauf vrais dangers. */
final class StartupReportTest extends CronTestCase
{
    private AlertMailer $alerts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->executeStatement("INSERT INTO core_config_push (id, enabled, topic, min_level) VALUES (1, 1, 'aqua-secret', 'info')");
        $this->db->insert('core_config_state', ['path' => E::TEMPERATURE, 'value' => 'state_4', 'label' => 'Température']);
        $this->db->executeStatement('UPDATE core_config_state SET mail_send = 1, exclude_check = 0');
        foreach (array_keys(E::CONTROLES) as $controle) {
            $this->db->insert('core_config_state', ['path' => $controle, 'value' => 'state_1', 'label' => $controle, 'mail_send' => 1, 'exclude_check' => 0]);
            if (!$this->db->fetchOne('SELECT 1 FROM last_activity WHERE value = ?', [$controle])) {
                $this->db->insert('last_activity', ['value' => $controle, 'created_at' => '2000-01-01 00:00:00']);
            }
        }
        $measures = new MeasureRepository($this->db);
        $report = new StartupReport($this->tools->startup, $this->tools->states, $this->gpio, $this->tools->logs, $this->tools->notifier, $this->tools->push, new AlertClock($this->varDir));
        $reminders = new Reminders($measures, $this->tools->config, $this->tools->logs, $this->tools->notifier, $this->tools->states, $this->tools->push);
        $this->alerts = new AlertMailer($this->tools->states, $this->tools->status, $this->tools->logs, $measures, $this->tools->notifier, $reminders, $this->tools->push, $report, new AlertClock($this->varDir), $this->tools->config);
    }

    public function testPiStartSendsOnlyOneNotification(): void
    {
        $this->tools->startup->restart();
        $this->error(E::ECUMEUR, 'state_3', 'Écumeur - ERREUR GPIO - Service GPIO injoignable');
        $this->error(E::BAILLING, 'state_9', 'Bailling - ERREUR GPIO - Service GPIO injoignable');
        $this->enable('cron_controle');
        (new CommandTester(new CheckControleCommand($this->tools)))->execute([]);
        self::assertSame('state_1', $this->state(E::CONTROLE_ECUMEUR)['value'], 'pas de fausse erreur « script » au démarrage');
        $this->alerts->sendNewStates();
        self::assertSame(0, $this->sent(), 'alertes retenues');

        $this->tools->startup->restarted('Redémarrage du Raspberry à 14:56.');
        $this->allTasksRun();
        $this->alerts->sendNewStates();
        self::assertSame(0, $this->sent(), 'deux équipements encore en erreur GPIO');

        $this->tools->states->set(E::ECUMEUR, 'state_1', false, 'Écumeur - niveau godet OK');
        $this->tools->states->set(E::BAILLING, 'state_1', false, 'Bailling - OK');
        $this->alerts->sendNewStates();
        $this->alerts->sendNewStates();
        self::assertSame(['Redémarrage du Raspberry à 14:56. Tout est en route.'], $this->messages());
        self::assertFalse($this->tools->startup->active());

        $this->error(E::ECUMEUR, 'state_2', 'Écumeur - ERREUR - godet plein');
        $this->alerts->sendNewStates();
        self::assertSame(2, $this->sent(), 'alertes normales ensuite');
    }

    public function testWaitsForEveryTaskAndForTheRestartCheck(): void
    {
        $this->tools->startup->restart();
        $this->allTasksRun(except: E::CONTROLE_DOSAGE);
        $this->tools->startup->restarted('Redémarré.');
        $this->alerts->sendNewStates();
        self::assertSame(0, $this->sent());
        $this->allTasksRun('2000-01-03 00:00:00');
        $this->alerts->sendNewStates();
        self::assertSame(1, $this->sent());
    }

    public function testSchedulerRestartAloneIsSilentWhenEverythingWorks(): void
    {
        $this->tools->startup->restart();
        $this->allTasksRun();
        $this->alerts->sendNewStates();
        self::assertTrue($this->tools->startup->active(), 'cron de redémarrage pas encore passé');
        touch($this->varDir . '/state/demarrage.json');
        $this->alerts->sendNewStates();
        self::assertFalse($this->tools->startup->active());
        self::assertSame(0, $this->sent());
    }

    public function testRealDangersAreSentImmediately(): void
    {
        $this->tools->startup->restart();
        $this->error(E::FUITE, 'state_1', 'Détecteur de fuite - ERREUR - fuite');
        $this->error(E::TEMPERATURE, 'state_6', 'Température - ERREUR - eau trop chaude - 29 °C');
        $this->error(E::CUVE_OSMOSE, 'state_1', 'Cuve eau osmosée - ERREUR - à remplir');
        $this->alerts->sendNewStates();
        $this->alerts->sendNewStates();
        self::assertSame(2, $this->sent(), 'fuite et eau trop chaude, une fois chacune');
        self::assertSame(5, $this->pushes[0]['payload']['priority']);

        $this->tools->startup->restarted('Redémarré.');
        $this->allTasksRun();
        $this->alerts->sendNewStates();
        self::assertSame(3, $this->sent());
        self::assertStringContainsString('Tout est en route. Alertes en cours : ', $this->messages()[2]);
        self::assertStringContainsString('à remplir', $this->messages()[2]);
        $this->alerts->sendReminders('-45 minutes');
        self::assertSame(3, $this->sent(), 'pas de rappel juste après');
    }

    public function testIncompleteStartIsReportedOnceAfterTheDelay(): void
    {
        $this->tools->startup->restart();
        $this->gpio->down = true;
        $this->error(E::OSMOLATEUR, 'state_6', 'Osmolateur - ERREUR GPIO - Service GPIO injoignable');
        $this->allTasksRun(except: E::CONTROLE_DOSAGE);
        $this->tools->reportError('dump', new \RuntimeException('disque plein'));
        $this->uptime += 299;
        $this->alerts->sendNewStates();
        self::assertSame(0, $this->sent());
        $this->uptime += 1;
        $this->alerts->sendNewStates();
        $this->alerts->sendNewStates();
        self::assertSame(1, $this->sent());
        foreach (['Tout ne fonctionne pas', 'service GPIO injoignable', 'script pompes doseuses', 'script dump : disque plein'] as $text) {
            self::assertStringContainsString($text, $this->messages()[0]);
        }
        self::assertSame(5, $this->pushes[0]['payload']['priority'], 'niveau de l\'alerte la plus critique');
        self::assertSame('state_2', $this->state(E::CONTROLE_DOSAGE)['value']);
    }

    public function testGpioOutageIsHeldThenReportedWithinThreeMinutes(): void
    {
        $this->gpio->down = true;
        $this->error(E::ECUMEUR, 'state_3', 'Écumeur - ERREUR GPIO - Service GPIO injoignable');
        $this->alerts->sendNewStates();
        self::assertSame(0, $this->sent());
        $this->allTasksRun();
        $this->uptime += 180;
        $this->alerts->sendNewStates();
        self::assertSame(1, $this->sent());
        self::assertFalse($this->tools->startup->active());
        $this->alerts->sendNewStates();
        self::assertSame(1, $this->sent(), 'pas de nouvelle attente pour la même panne');
    }

    public function testCrashLoopAndPowerCutDoNotHoldAlertsForever(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->tools->startup->restart(); // planificateur relancé toutes les 2 min
            $this->uptime += 120;
        }
        $this->alerts->sendNewStates();
        self::assertSame(1, $this->sent(), '10 minutes au plus');

        $this->tools->startup->restart();
        $this->uptime = 20.0; // coupure pendant la mise en route : l'horloge repart de zéro
        $this->tools->startup->restart();
        self::assertSame(20.0, $this->tools->startup->get()['first'] ?? null);
    }

    public function testStateInterruptedWhileSavingIsRewrittenNextTime(): void
    {
        $states = $this->tools->states;
        $states->set(E::REFUGE_TROP_PLEIN, 'state_2', false, 'normal');
        $this->db->executeStatement("CREATE TRIGGER coupe AFTER UPDATE ON core_config_state WHEN NEW.value = 'state_3' BEGIN SELECT RAISE(FAIL, 'arrêt'); END");
        try {
            $states->set(E::REFUGE_TROP_PLEIN, 'state_3', true, 'GPIO');
            self::fail('écriture non interrompue');
        } catch (\Doctrine\DBAL\Exception) {
        }
        $this->db->executeStatement('DROP TRIGGER coupe');
        self::assertTrue($states->set(E::REFUGE_TROP_PLEIN, 'state_2', false, 'normal'), 'réécrit malgré l\'ancien cache');
        self::assertSame('state_2', $this->state(E::REFUGE_TROP_PLEIN)['value']);
    }

    private function error(string $path, string $value, string $message): void
    {
        $this->tools->states->set($path, $value, true, $message);
    }

    private function allTasksRun(string $at = '2000-01-02 00:00:00', ?string $except = null): void
    {
        $this->db->executeStatement('UPDATE last_activity SET created_at = ? WHERE value <> ?', [$at, (string)$except]);
    }

    /** @phpstan-impure */
    private function sent(): int
    {
        return count($this->pushes);
    }

    /**
     * @return list<string>
     * @phpstan-impure
     */
    private function messages(): array
    {
        return array_map(fn(array $p) => (string)$p['payload']['message'], $this->pushes);
    }
}
