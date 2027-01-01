<?php

namespace App\Tests\Unit\Cron;

use App\Command\Cron\CronTools;
use App\Config\AppConfig;
use App\Mail\MailRenderer;
use App\Mail\Notifier;
use App\Service\AppAddress;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use App\Mail\PushNotifier;
use App\Repository\PushConfigRepository;
use App\Repository\ActivityRepository;
use App\Repository\ConfigRepository;
use App\Repository\LogRepository;
use App\Repository\MailConfigRepository;
use App\Repository\SensorConfigRepository;
use App\Repository\StateRepository;
use App\Repository\StatusRepository;
use App\Repository\TimerRepository;
use App\Service\LevelSensors;
use App\Service\Relay;
use App\Service\StartupHold;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

/**
 * Base des tests de crons : vrais dépôts sur une base SQLite en mémoire (tables utiles seulement),
 * interrupteurs dans un dossier temporaire, faux service GPIO.
 */
abstract class CronTestCase extends TestCase
{
    protected Connection $db;
    protected FakeGpioClient $gpio;
    protected CronTools $tools;
    protected LevelSensors $sensors;
    /** @var list<array{url: string, headers: array<string, string>, payload: array<string, mixed>}> notifications iPhone envoyées */
    protected array $pushes = [];
    protected string $varDir;
    protected float $uptime = 1000.0;

    protected function setUp(): void
    {
        $this->gpio = new FakeGpioClient();
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $pdo = $this->db->getNativeConnection();
        \assert($pdo instanceof \PDO);
        $pdo->sqliteCreateFunction('now', static fn() => date('Y-m-d H:i:s'), 0);
        foreach ([
            'CREATE TABLE core_config_state (id INTEGER PRIMARY KEY, created_at TEXT, path TEXT, value TEXT, error INT DEFAULT 0, message TEXT, mail_send INT DEFAULT 0, exclude_check INT DEFAULT 1, label TEXT)',
            'CREATE TABLE core_config_value (id INTEGER PRIMARY KEY, name TEXT, value TEXT, type TEXT, groupe INT, label TEXT, show_time_left INT DEFAULT 0, description TEXT)',
            'CREATE TABLE core_config_status (id INTEGER PRIMARY KEY, name TEXT, value INT, label TEXT, description TEXT)',
            'CREATE TABLE last_activity (id INTEGER PRIMARY KEY, created_at TEXT, value TEXT, label TEXT)',
            'CREATE TABLE timer (type TEXT PRIMARY KEY, off_until TEXT, relays TEXT)',
            'CREATE TABLE osmo_fill (id INTEGER PRIMARY KEY, created_at TEXT, seconds REAL)',
            'CREATE TABLE log (id INTEGER PRIMARY KEY, message TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)',
            'CREATE TABLE log_mail (id INTEGER PRIMARY KEY, sujet TEXT, message TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)',
            'CREATE TABLE core_config_sensor (name TEXT PRIMARY KEY, inverted INT NOT NULL DEFAULT 0, updated_at TEXT)',
            "CREATE TABLE core_config_push (id INTEGER PRIMARY KEY, enabled INT NOT NULL DEFAULT 0, server TEXT NOT NULL DEFAULT 'https://ntfy.sh', topic TEXT NOT NULL DEFAULT '', token TEXT NOT NULL DEFAULT '', min_level TEXT NOT NULL DEFAULT 'info', quiet_enabled INT NOT NULL DEFAULT 0, quiet_start TEXT NOT NULL DEFAULT '22:00', quiet_end TEXT NOT NULL DEFAULT '08:00', updated_at TEXT)",
            'CREATE TABLE core_config_alert_level (source TEXT PRIMARY KEY, level TEXT NOT NULL, updated_at TEXT)',
            'CREATE TABLE dosing_pump (id INTEGER PRIMARY KEY, relay TEXT NOT NULL, name TEXT NOT NULL, enabled INT NOT NULL DEFAULT 1, flow_ml_s REAL NULL, calibrated_at TEXT NULL, container_ml INT NOT NULL DEFAULT 5000, remaining_ml REAL NULL, filled_at TEXT NULL)',
            'CREATE TABLE dosing_schedule (id INTEGER PRIMARY KEY AUTOINCREMENT, pump_id INT NOT NULL, time TEXT NOT NULL, ml REAL NOT NULL, days TEXT NOT NULL DEFAULT \'1234567\', enabled INT NOT NULL DEFAULT 1)',
            'CREATE TABLE feeding_settings (id INTEGER PRIMARY KEY, portion_seconds REAL NOT NULL DEFAULT 3, portion_seconds_coraux REAL NOT NULL DEFAULT 1, skip_date TEXT NULL, pause_minutes INT NOT NULL DEFAULT 3, calm_seconds INT NOT NULL DEFAULT 15, pause_until TEXT NULL, paused_relays TEXT NULL)',
            "CREATE TABLE feeding_schedule (id INTEGER PRIMARY KEY AUTOINCREMENT, feeder INT NOT NULL DEFAULT 1, time TEXT NOT NULL, portions INT NOT NULL DEFAULT 1, days TEXT NOT NULL DEFAULT '1234567', enabled INT NOT NULL DEFAULT 1)",
            "CREATE TABLE feeding_log (id INTEGER PRIMARY KEY AUTOINCREMENT, schedule_id INT NULL, feeder INT NOT NULL DEFAULT 1, created_at TEXT NOT NULL, kind TEXT NOT NULL, portions INT NOT NULL DEFAULT 0, seconds REAL NOT NULL DEFAULT 0, ok INT NOT NULL DEFAULT 1, message TEXT NOT NULL DEFAULT '')",
            'CREATE TABLE filter_advance (id INTEGER PRIMARY KEY, created_at TEXT NOT NULL, step INT NULL, seconds REAL NOT NULL)',
            'CREATE TABLE filter_roll (id INTEGER PRIMARY KEY, changed_at TEXT NULL, advances INT NOT NULL DEFAULT 0, motor_seconds REAL NOT NULL DEFAULT 0, length_m REAL NOT NULL DEFAULT 28, cm_per_s REAL NOT NULL DEFAULT 0)',
            "CREATE TABLE dosing_log (id INTEGER PRIMARY KEY AUTOINCREMENT, pump_id INT NOT NULL, schedule_id INT NULL, created_at TEXT NOT NULL, kind TEXT NOT NULL, ml REAL NOT NULL DEFAULT 0, seconds REAL NOT NULL DEFAULT 0, ok INT NOT NULL DEFAULT 1, message TEXT NOT NULL DEFAULT '')",
        ] as $sql) {
            $this->db->executeStatement($sql);
        }
        // journal des écritures d'état avec l'état de la pompe à cet instant (vérifie l'ordre « couper puis signaler »)
        $pdo->sqliteCreateFunction('pump_on', fn() => (int)$this->gpio->relays['pompe_osmolateur'], 0);
        $this->db->executeStatement('CREATE TABLE state_writes (path TEXT, value TEXT, pump_on INT)');
        $this->db->executeStatement('CREATE TRIGGER state_written AFTER UPDATE ON core_config_state BEGIN INSERT INTO state_writes VALUES (NEW.path, NEW.value, pump_on()); END');
        foreach (['osmolateur', 'ecumeur', 'bailling', 'cuve_osmose', 'chauffage', 'filtre_rouleau', 'fuite', 'refuge_trop_plein', 'dosage', 'nourrissage', 'disque', 'bidons', 'rouleau', 'sante_pi'] as $path) {
            $this->db->insert('core_config_state', ['path' => $path, 'value' => 'state_0', 'created_at' => date('Y-m-d H:i:s'), 'label' => $path]);
            $this->db->insert('last_activity', ['value' => 'controle_' . $path, 'created_at' => '2000-01-01 00:00:00']);
        }

        $this->varDir = sys_get_temp_dir() . '/aqua-test-' . bin2hex(random_bytes(4));
        mkdir($this->varDir . '/status', 0777, true);
        $this->enable('osmolateur', 'on_off_osmolateur', 'ecumeur', 'on_off_ecumeur', 'bailling', 'cuve_osmose');

        $logs = new LogRepository($this->db);
        $status = new StatusRepository($this->db, $this->varDir);
        $this->tools = new CronTools(
            $status,
            new StateRepository($this->db, $logs, $this->varDir),
            new ActivityRepository($this->db),
            new ConfigRepository($this->db),
            new TimerRepository($this->db),
            $logs,
            new Notifier(new AppConfig($this->varDir . '/absent.json'), $status, $logs, new MailConfigRepository($this->db), $this->renderer()),
            new Relay($this->gpio),
            new PushNotifier(new PushConfigRepository($this->db), $logs, function (string $url, array $headers, string $body) {
                $this->pushes[] = ['url' => $url, 'headers' => $headers, 'payload' => json_decode($body, true)];

                return [200, '{}'];
            }),
            new StartupHold(new ActivityRepository($this->db), $this->varDir, fn() => $this->uptime),
        );
        $this->sensors = new LevelSensors($this->gpio, new SensorConfigRepository($this->db));
    }

    protected function renderer(): MailRenderer
    {
        return new MailRenderer(new Environment(new FilesystemLoader(dirname(__DIR__, 3) . '/templates'), ['strict_variables' => true]), new AppAddress($this->varDir));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->varDir));
    }

    protected function enable(string ...$names): void
    {
        foreach ($names as $name) {
            touch($this->varDir . '/status/' . $name);
        }
    }

    protected function disable(string $name): void
    {
        @unlink($this->varDir . '/status/' . $name);
    }

    /**
     * @return array{value: string, error: int, message: string}
     * @phpstan-impure
     */
    protected function state(string $path): array
    {
        $row = $this->db->fetchAssociative('SELECT value, error, message FROM core_config_state WHERE path = ?', [$path]);
        \assert(is_array($row));

        return ['value' => (string)$row['value'], 'error' => (int)$row['error'], 'message' => (string)$row['message']];
    }

    /** Force un état (et son cache fichier) comme s'il datait de $secondsAgo secondes. */
    protected function setState(string $path, string $value, int $secondsAgo = 0): void
    {
        $this->tools->states->set($path, $value, false, 'test');
        $this->db->executeStatement('UPDATE core_config_state SET created_at = ? WHERE path = ?', [date('Y-m-d H:i:s', time() - $secondsAgo), $path]);
    }
}
