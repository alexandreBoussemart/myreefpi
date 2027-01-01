<?php

namespace App\Tests\Unit\Cron;

use App\Domain\Equipment as E;
use App\Mail\AlertClock;
use App\Mail\AlertMailer;
use App\Mail\PushNotifier;
use App\Mail\StartupReport;
use App\Repository\MeasureRepository;
use App\Repository\PushConfigRepository;
use App\Service\Reminders;

/** Aucune alerte perdue : état changé pendant l'envoi, réseau coupé. */
final class AlertMailerTest extends CronTestCase
{
    private bool $offline = false;
    /** @var (\Closure(): void)|null appelé pendant l'envoi */
    private ?\Closure $during = null;
    /** @var list<string> */
    private array $sent = [];
    private int $tries = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->executeStatement("INSERT INTO core_config_push (id, enabled, topic, min_level) VALUES (1, 1, 'aqua-secret', 'info')");
        $this->db->executeStatement('UPDATE core_config_state SET mail_send = 1, exclude_check = 0');
    }

    /** nouveau lancement du cron (chaque minute) */
    private function cron(): AlertMailer
    {
        $push = new PushNotifier(new PushConfigRepository($this->db), $this->tools->logs, function (string $url, array $headers, string $body) {
            $this->tries++;
            if ($this->offline) {
                throw new \RuntimeException('réseau coupé');
            }
            $this->sent[] = (string)json_decode($body, true)['message'];
            [$during, $this->during] = [$this->during, null];
            if ($during !== null) {
                $during();
            }

            return [200, '{}'];
        });
        $measures = new MeasureRepository($this->db);
        $report = new StartupReport($this->tools->startup, $this->tools->states, $this->gpio, $this->tools->logs, $this->tools->notifier, $push, new AlertClock($this->varDir));
        $reminders = new Reminders($measures, $this->tools->config, $this->tools->logs, $this->tools->notifier, $this->tools->states, $push);

        return new AlertMailer($this->tools->states, $this->tools->status, $this->tools->logs, $measures, $this->tools->notifier, $reminders, $push, $report, new AlertClock($this->varDir), $this->tools->config);
    }

    public function testStateChangedWhileSendingIsNotLost(): void
    {
        $this->tools->states->set(E::OSMOLATEUR, 'state_3', false, 'remplissage');
        $this->during = function (): void {
            $this->tools->states->set(E::OSMOLATEUR, 'state_8', true, 'pompe allumée trop longtemps');
        };
        $cron = $this->cron();
        $cron->sendNewStates();
        $cron->sendNewStates();
        $cron->sendNewStates();
        self::assertSame(['remplissage', 'pompe allumée trop longtemps'], $this->sent);
    }

    public function testUndeliveredAlertIsRetriedEveryMinuteUntilSent(): void
    {
        $this->offline = true;
        $this->tools->states->set(E::FUITE, 'state_1', true, 'fuite');
        $cron = $this->cron();
        $cron->sendNewStates();
        $cron->sendNewStates();
        self::assertSame(1, $this->tries, 'un essai par lancement du cron');

        $this->offline = false;
        $cron = $this->cron();
        $cron->sendNewStates();
        $cron->sendNewStates();
        self::assertSame(['fuite'], $this->sent, 'envoyée une fois le réseau revenu');
    }

    public function testDisabledNotificationsAreNotRetried(): void
    {
        $this->db->executeStatement('UPDATE core_config_push SET enabled = 0');
        $this->tools->states->set(E::FUITE, 'state_1', true, 'fuite');
        $this->cron()->sendNewStates();
        self::assertSame([], $this->tools->states->pendingNotifications());
    }

    public function testAlertsOfAnUndeliveredStartupReportAreSentLater(): void
    {
        $this->offline = true;
        $this->tools->startup->restart();
        $this->tools->states->set(E::CUVE_OSMOSE, 'state_1', true, 'cuve à remplir');
        $this->uptime += 600;
        $this->cron()->sendNewStates();
        self::assertFalse($this->tools->startup->active());

        $this->offline = false;
        $this->cron()->sendNewStates();
        self::assertContains('cuve à remplir', $this->sent);
    }
}
