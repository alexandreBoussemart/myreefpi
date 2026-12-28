<?php

namespace App\Tests\Unit\Cron;

use App\Domain\HomeAssistantMqtt as Ha;
use App\Mqtt\MqttBridge;
use App\Repository\DosingRepository;
use App\Repository\FeedingRepository;
use App\Repository\FilterRollRepository;
use App\Repository\MeasureRepository;
use App\Repository\MqttConfigRepository;
use App\Service\Dosing;
use App\Service\Feeding;
use App\Service\FilterRoller;
use App\Service\Relay;
use App\Service\Urgency;

/** Pont MQTT : commandes de Home Assistant (prises, boutons) exécutées par les mêmes services que l'interface, états publiés. */
final class MqttBridgeTest extends CronTestCase
{
    private MqttBridge $bridge;
    /** @var list<string> relais en marche pendant les marches chronométrées */
    private array $running = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->executeStatement("CREATE TABLE core_config_mqtt (id INTEGER PRIMARY KEY, enabled INT NOT NULL DEFAULT 0, host TEXT NOT NULL DEFAULT '', port INT NOT NULL DEFAULT 1883, username TEXT NOT NULL DEFAULT '', password TEXT NOT NULL DEFAULT '', feed_portions INT NOT NULL DEFAULT 1, feed_portions_coraux INT NOT NULL DEFAULT 1, updated_at TEXT NULL)");
        $this->db->executeStatement('CREATE TABLE data_temperature_eau (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, value TEXT)');
        $this->db->executeStatement('CREATE TABLE data_temperature_air (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, value TEXT)');
        $this->db->insert('core_config_mqtt', ['id' => 1, 'enabled' => 1, 'host' => 'ha', 'feed_portions' => 2, 'feed_portions_coraux' => 1]);
        $this->db->insert('feeding_settings', ['id' => 1, 'portion_seconds' => 3, 'portion_seconds_coraux' => 1, 'pause_minutes' => 0]);
        foreach ([1, 2, 3] as $id) {
            $this->db->insert('dosing_pump', ['id' => $id, 'relay' => 'dose_' . $id, 'name' => 'Balling ' . $id, 'flow_ml_s' => 1.0]);
        }
        $this->db->insert('core_config_value', ['name' => 'temps_moteur_filtre_rouleau', 'value' => '5', 'type' => 'numeric', 'groupe' => 6, 'label' => 'durée']);
        $this->db->insert('core_config_value', ['name' => 'duree_amorcage_pompes', 'value' => '10', 'type' => 'numeric', 'groupe' => 6, 'label' => 'amorçage']);
        $measures = new MeasureRepository($this->db);
        $measures->add(MeasureRepository::WATER_TEMPERATURE, 25.64);

        $record = function (): void {
            $this->running = array_merge($this->running, array_keys(array_filter($this->gpio->relays)));
        };
        $relay = new Relay($this->gpio, $this->tools->status);
        $urgency = $this->createStub(Urgency::class);
        $urgency->method('status')->willReturn(['level' => 'error', 'errors' => ['Fuite - ERREUR'], 'tasks' => []]);
        $this->bridge = new MqttBridge(
            $relay,
            $this->tools->status,
            $this->tools->logs,
            new Feeding(new FeedingRepository($this->db), $relay, $this->tools->timers, $record, fn() => null),
            new FilterRoller($relay, $this->tools->config, $this->tools->logs, new FilterRollRepository($this->db), $record, $this->varDir . '/calibrage.json'),
            new Dosing(new DosingRepository($this->db), $relay, $this->varDir . '/lock', $record),
            $this->tools->config,
            new MqttConfigRepository($this->db),
            $urgency,
            $measures,
        );
    }

    /** @phpstan-impure */
    private function lastLog(): string
    {
        return (string)$this->db->fetchOne('SELECT message FROM log ORDER BY id DESC LIMIT 1');
    }

    public function testSwitchCommandDrivesTheSocketAndIsLogged(): void
    {
        self::assertSame('Home Assistant : Pompe de remontée éteinte.', $this->bridge->handle(Ha::switchCommandTopic('pompe_remontee'), 'OFF'));
        self::assertFalse($this->gpio->relays['pompe_remontee']);
        self::assertSame('Home Assistant : Pompe de remontée éteinte.', $this->lastLog());
        $this->bridge->handle(Ha::switchCommandTopic('pompe_remontee'), 'on');
        self::assertTrue($this->gpio->relays['pompe_remontee']);
        self::assertSame('ON', $this->bridge->states()[Ha::switchStateTopic('pompe_remontee')]);
    }

    public function testSkimmerSwitchTogglesItsStatusLikeTheDashboard(): void
    {
        $this->bridge->handle(Ha::switchCommandTopic('ecumeur'), 'OFF');
        self::assertFalse($this->tools->status->isEnabled('on_off_ecumeur'));
        self::assertSame('OFF', $this->bridge->states()[Ha::switchStateTopic('ecumeur')]);
        $this->bridge->handle(Ha::switchCommandTopic('ecumeur'), 'ON');
        self::assertTrue($this->tools->status->isEnabled('on_off_ecumeur'));
        self::assertFalse($this->gpio->relays['ecumeur'], 'la prise est allumée par le cron (godet), pas par la commande');
    }

    public function testUnexposedRelaysAndBadPayloadsAreIgnored(): void
    {
        $before = $this->gpio->relays;
        self::assertNull($this->bridge->handle(Ha::BASE . '/switch/pompe_osmolateur/set', 'ON'));
        self::assertNull($this->bridge->handle(Ha::BASE . '/switch/dose_1/set', 'ON'));
        self::assertNull($this->bridge->handle(Ha::switchCommandTopic('pompe_remontee'), 'TOGGLE'));
        self::assertNull($this->bridge->handle(Ha::BASE . '/button/inconnu/press', 'PRESS'));
        self::assertNull($this->bridge->handle('ailleurs/switch/pompe_remontee/set', 'OFF'));
        self::assertSame($before, $this->gpio->relays);
        self::assertSame('', $this->lastLog());
    }

    public function testFeedButtonsUseTheirPortions(): void
    {
        self::assertSame('Home Assistant : Nourrir les poissons : 2 portions (6 s).', $this->bridge->handle(Ha::buttonTopic('nourrir_poissons'), 'PRESS'));
        self::assertContains('nourrisseur', $this->running);
        self::assertSame('Home Assistant : Nourrir les coraux : 1 portion (1 s).', $this->bridge->handle(Ha::buttonTopic('nourrir_coraux'), 'PRESS'));
        self::assertContains('nourrisseur_coraux', $this->running);
        self::assertFalse($this->gpio->relays['nourrisseur'] || $this->gpio->relays['nourrisseur_coraux'], 'moteurs coupés après le repas');
        self::assertSame(2, (int)$this->db->fetchOne("SELECT COUNT(*) FROM feeding_log WHERE kind = 'manuel' AND ok = 1"));
    }

    public function testFilterAndPrimeButtons(): void
    {
        self::assertStringContainsString('papier avancé (5 s)', (string)$this->bridge->handle(Ha::buttonTopic('changer_filtre'), 'PRESS'));
        self::assertContains('moteur_filtre_rouleau', $this->running);
        self::assertStringContainsString('les 3 pompes doseuses ont tourné 10 s', (string)$this->bridge->handle(Ha::buttonTopic('amorcer_pompes'), 'PRESS'));
        self::assertContains('dose_3', $this->running);
        self::assertFalse($this->gpio->relays['moteur_filtre_rouleau'] || $this->gpio->relays['dose_1']);
    }

    public function testStatesCarryTemperaturesAndAlerts(): void
    {
        $states = $this->bridge->states();
        self::assertSame('25.6', $states[Ha::sensorTopic('temperature_eau')]);
        self::assertArrayNotHasKey(Ha::sensorTopic('temperature_air'), $states, 'pas de mesure : rien de publié');
        self::assertSame('Erreur', $states[Ha::sensorTopic('etat')]);
        self::assertSame('1', $states[Ha::sensorTopic('erreurs')]);
        self::assertSame('ON', $states[Ha::PROBLEM_TOPIC]);
        $attributes = json_decode($states[Ha::ATTRIBUTES_TOPIC], true);
        self::assertIsArray($attributes);
        self::assertStringContainsString('fuite', (string)$attributes['phrase']);
        self::assertSame('OFF', $states[Ha::switchStateTopic('refuge_eclairage')]);
    }
}
