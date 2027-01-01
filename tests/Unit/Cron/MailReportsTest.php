<?php

namespace App\Tests\Unit\Cron;

use App\Command\Cron\RappelCommand;
use App\Domain\Equipment as E;
use App\Mail\AlertClock;
use App\Mail\AlertMailer;
use App\Mail\StartupReport;
use App\Repository\MeasureRepository;
use App\Service\Reminders;
use Symfony\Component\Console\Tester\CommandTester;

/** Mails complets (rapport de 8 h, rappels, entretien, mise en route, anti-spam), lus dans le journal des mails. */
final class MailReportsTest extends CronTestCase
{
    private AlertMailer $alerts;
    private Reminders $reminders;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['data_temperature_eau', 'data_changement_eau', 'data_parametres_eau'] as $table) {
            $this->db->executeStatement("CREATE TABLE $table (id INTEGER PRIMARY KEY, created_at TEXT, value REAL, type TEXT)");
        }
        foreach (MeasureRepository::CLEANABLE as $type) {
            $this->db->executeStatement("CREATE TABLE data_clean_$type (id INTEGER PRIMARY KEY, created_at TEXT)");
            $this->db->insert('data_clean_' . $type, ['created_at' => date('Y-m-d H:i:s')]);
        }
        foreach (['ca', 'mg', 'kh', 'potassium', 'densite', 'nitrate', 'phosphate'] as $type) {
            $this->db->insert('data_parametres_eau', ['created_at' => date('Y-m-d H:i:s'), 'value' => 1, 'type' => $type]);
        }
        $this->db->insert('data_changement_eau', ['created_at' => date('Y-m-d H:i:s', strtotime('-16 days')), 'value' => 15]);
        $this->db->insert('data_temperature_eau', ['created_at' => date('Y-m-d H:i:s'), 'value' => 24.8]);
        foreach (['check_changement_eau' => 14, 'check_analyse_eau' => 7, 'check_clean_refuge' => 30, 'check_clean_ecumeur' => 7, 'check_clean_pompes' => 90, 'temperature_min' => 23, 'temperature_max' => 27] as $name => $value) {
            $this->db->insert('core_config_value', ['name' => $name, 'value' => (string)$value]);
        }
        $this->db->insert('core_config_state', ['path' => E::TEMPERATURE, 'value' => 'state_7', 'label' => 'Température', 'created_at' => date('Y-m-d H:i:s')]);
        $this->db->executeStatement('UPDATE core_config_state SET mail_send = 1, exclude_check = 0');
        $measures = new MeasureRepository($this->db);
        $report = new StartupReport($this->tools->startup, $this->tools->states, $this->gpio, $this->tools->logs, $this->tools->notifier, $this->tools->push, new AlertClock($this->varDir));
        $this->reminders = new Reminders($measures, $this->tools->config, $this->tools->logs, $this->tools->notifier, $this->tools->states, $this->tools->push);
        $this->alerts = new AlertMailer($this->tools->states, $this->tools->status, $this->tools->logs, $measures, $this->tools->notifier, $this->reminders, $this->tools->push, $report, new AlertClock($this->varDir), $this->tools->config);
    }

    public function testDailyReport(): void
    {
        $this->alerts->sendDailyReport();
        $this->assertMail('Rapport du matin : 1 chose à faire', ['Aucune alerte en cours ce matin.', '24,8 °C', 'Pas de changement d&#039;eau depuis 16 jours']);

        $this->tools->states->set(E::ECUMEUR, 'state_1', true, 'Écumeur - ERREUR - niveau godet trop haut');
        $this->db->insert('data_changement_eau', ['created_at' => date('Y-m-d H:i:s'), 'value' => 15]);
        $this->alerts->sendDailyReport();
        $this->assertMail('Rapport du matin : 1 alerte', ['Godet de l’écumeur plein']);

        $this->tools->states->set(E::ECUMEUR, 'state_2', false, 'Écumeur - niveau godet OK');
        $this->alerts->sendDailyReport();
        $this->assertMail('Rapport du matin : tout va bien', []);
    }

    public function testAlertThenReminderThenRecovery(): void
    {
        $this->tools->states->set(E::TEMPERATURE, 'state_5', true, 'Température - ERREUR - eau trop froide - 19,25 °C');
        $this->db->executeStatement('UPDATE core_config_state SET created_at = ? WHERE path = ?', [date('Y-m-d H:i:s', time() - 2700), E::TEMPERATURE]);
        $this->alerts->sendNewStates();
        $this->assertMail('Eau trop froide : 19,25 °C', ['Alerte critique', 'Vérifie que le chauffage']);

        $this->db->executeStatement('UPDATE core_config_state SET created_at = ? WHERE path = ?', [date('Y-m-d H:i:s', time() - 2700), E::TEMPERATURE]);
        $this->db->insert('data_temperature_eau', ['created_at' => date('Y-m-d H:i:s'), 'value' => 19.4]);
        $this->alerts->sendReminders('-44 minutes');
        $this->assertMail('Rappel : eau trop froide (19,4 °C)', ['Alerte toujours en cours']);

        $this->tools->states->set(E::TEMPERATURE, 'state_7', false, 'Température - OK - 23,5 °C');
        $this->alerts->sendNewStates();
        $this->assertMail('C’est réglé : température de l’eau normale', ['Retour à la normale', '23,5 °C']);
        self::assertNull((new AlertClock($this->varDir))->since(E::TEMPERATURE));
    }

    public function testEveningAndMaintenanceReminders(): void
    {
        $this->enable('cron_rappel');
        (new CommandTester(new RappelCommand($this->tools, $this->reminders)))->execute([]);
        $mails = $this->db->fetchAllKeyValue('SELECT sujet, message FROM log_mail');
        self::assertCount(2, $mails);
        self::assertStringStartsWith('À ajouter ce soir : nourriture poisson', (string)array_key_first($mails));
        $this->assertMail('Changement d’eau à faire', ['La dernière fois, c’était il y a 16 jours.']);
    }

    public function testStartup(): void
    {
        $this->tools->startup->restart();
        $this->tools->startup->restarted('Redémarrage du Raspberry à 18:29.');
        $this->db->executeStatement("UPDATE last_activity SET created_at = '2000-01-02 00:00:00'");
        $this->alerts->sendNewStates();
        $this->assertMail('MyReefPi est en route', ['Redémarrage du Raspberry à 18:29.']);

        $this->gpio->down = true;
        $this->tools->startup->restart();
        $this->tools->startup->restarted('Redémarrage du Raspberry à 19:29.');
        $this->tools->states->set(E::ECUMEUR, 'state_3', true, 'Écumeur - ERREUR GPIO - Service GPIO injoignable');
        $this->tools->states->set(E::CUVE_OSMOSE, 'state_1', true, 'Cuve eau osmosée - ERREUR - niveau bas');
        $this->tools->reportError('dump', new \RuntimeException('disque plein'));
        $this->uptime += 600;
        $this->alerts->sendNewStates();
        $message = $this->assertMail('MyReefPi a redémarré, mais tout ne fonctionne pas', ['Le service GPIO ne répond pas', 'Cuve d’eau osmosée à remplir', 'Script dump : disque plein']);
        self::assertStringNotContainsString('plus de réponse', $message, 'pas une ligne par équipement quand tout le service est en panne');
    }

    public function testScriptErrorAndSpamProtection(): void
    {
        $this->tools->reportError('dosage', new \RuntimeException('base <b>absente</b>'));
        $this->assertMail('La tâche « dosage » a échoué', ['base &lt;b&gt;absente']);

        $this->db->executeStatement('DROP TABLE log_mail');
        $this->db->executeStatement('CREATE TABLE log_mail (id INTEGER PRIMARY KEY, sujet TEXT, message TEXT, created_at TEXT)');
        for ($i = 0; $i < 11; $i++) {
            $this->db->insert('log_mail', ['sujet' => 'x', 'message' => 'x', 'created_at' => date('Y-m-d H:i:s')]);
        }
        $this->enable('mail');
        try {
            $this->alerts->preventSpam();
        } catch (\Throwable) {
            // dernier mail forcé : aucun serveur pendant les tests
        }
        self::assertFalse($this->tools->status->isEnabled('mail'));
    }

    /** @param list<string> $extracts */
    private function assertMail(string $subject, array $extracts): string
    {
        $mail = $this->db->fetchAssociative('SELECT sujet, message FROM log_mail ORDER BY id DESC LIMIT 1');
        \assert(is_array($mail));
        self::assertSame($subject, $mail['sujet']);
        foreach ($extracts as $extract) {
            self::assertStringContainsString($extract, (string)$mail['message']);
        }

        return (string)$mail['message'];
    }
}
