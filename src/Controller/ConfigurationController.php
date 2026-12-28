<?php

namespace App\Controller;

use App\Domain\AlertLevels;
use App\Mail\MailSettings;
use App\Mail\PushNotifier;
use App\Repository\PushConfigRepository;
use App\Mail\Notifier;
use App\Repository\ApiTokenRepository;
use App\Repository\ConfigRepository;
use App\Repository\LogRepository;
use App\Repository\MailConfigRepository;
use App\Repository\MeasureRepository;
use App\Repository\StatusRepository;
use App\Repository\TemperatureProbeRepository;
use App\Service\Dates;
use App\Service\Reminders;
use App\Gpio\GpioException;
use App\Service\Relay;
use App\Service\SensorReader;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/configuration')]
final class ConfigurationController extends AbstractController
{
    /** Sous-onglets de la page : id => [libellé, icône]. */
    public const TABS = [
        'interrupteurs' => ['Interrupteurs', 'fa-toggle-on'],
        'reglages' => ['Réglages', 'fa-sliders'],
        'entretien' => ['Entretien', 'fa-wrench'],
        'notifications' => ['Notifications', 'fa-envelope'],
    ];

    /**
     * Réglages (core_config_value) par onglet et par section, avec les interrupteurs liés affichés dans la même section ;
     * un réglage absent d'ici va dans « Réglages › Autres ».
     */
    private const VALUE_SECTIONS = [
        'reglages' => [
            ["Température de l'eau", 'fa-sun-o', ['temperature_min', 'temperature_max']],
            ["Éclairage de l'aquarium", 'fa-sun-o', ['eclairage_aquarium_debut', 'eclairage_aquarium_fin']],
            ['Éclairage du refuge', 'fa-leaf', ['eclairage_refuge_debut', 'eclairage_refuge_fin'], ['refuge_eclairage', 'force_turn_on_eclairage']],
            ['Osmolateur', 'fa-tint', ['temps_coupure_pompe_osmolateur', 'temps_mini_pompe_osmolateur', 'debit_pompe_osmolateur']],
            ['Pompes doseuses', 'fa-eyedropper', ['duree_amorcage_pompes']],
            ['Durées de pause', 'fa-clock-o', ['timer_ecumeur', 'timer_osmolateur', 'timer_brassage', 'timer_remontee', 'timer_filtre_rouleau']],
        ],
        'entretien' => [
            ["Rappels d'entretien", 'fa-bell-o', ['check_changement_eau', 'check_analyse_eau', 'check_clean_refuge', 'check_clean_ecumeur', 'check_clean_pompes']],
        ],
        'notifications' => [
            ['Relance des alertes', 'fa-repeat', ['temps_rappel_mail']],
        ],
    ];

    /** Interrupteurs réglés sur une autre page (accueil : Actions rapides ; page Filtre à rouleau), absents d'ici. */
    private const ELSEWHERE_STATUSES = ['on_off_osmolateur', 'on_off_ecumeur', 'filtre_rouleau', 'dosage', 'nourrissage'];

    /** Réglages réglés sur une autre page (page Filtre à rouleau), absents d'ici. */
    private const ELSEWHERE_VALUES = ['temps_moteur_filtre_rouleau', 'delai_niveau_filtre_rouleau'];

    /** Interrupteurs (core_config_status) : groupe => [onglet, section, icône]. */
    private const STATUS_SECTIONS = [
        1 => ['interrupteurs', 'Surveillance des équipements', 'fa-eye'],
        2 => ['interrupteurs', 'Éclairage', 'fa-lightbulb-o'],
        6 => ['interrupteurs', 'Actions immédiates', 'fa-bolt'],
        3 => ['notifications', 'Alertes et contrôle des crons', 'fa-bell'],
    ];

    public function __construct(private readonly Notifier $notifier, private readonly LogRepository $logs)
    {
    }

    #[Route('', name: 'configuration', methods: ['GET'])]
    public function index(ConfigRepository $config, StatusRepository $status, Reminders $reminders, MeasureRepository $measures, SensorReader $sensors, PushConfigRepository $pushConfig, ApiTokenRepository $apiTokens, \App\Repository\MqttConfigRepository $mqttConfig, #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%kernel.project_dir%')] string $projectDir): Response
    {
        $values = $config->all();
        foreach ($values as &$value) {
            $value['alert'] = $value['show_time_left'] ? $reminders->nextAlert($value['name']) : null;
            $value['default'] = ConfigRepository::defaultLabel($value['name'], $value['label']);
            [$value['min'], $value['max']] = ConfigRepository::BOUNDS[$value['name']] ?? [null, null];
        }

        $oldest = array_filter(array_map(fn(string $t) => $measures->oldestDate($t), MeasureRepository::PURGEABLE));

        return $this->render('configuration/index.html.twig', [
            'tabs' => self::TABS,
            'value_sections' => self::valueSections($values, $statuses = $status->all()),
            'status_sections' => self::statusSections($statuses),
            'oldest_data' => $oldest ? min($oldest) : null,
            'cleanings' => $this->cleanings($measures, $config),
            'water_temperature' => $sensors->display($sensors->waterFile()),
            'air_temperature' => $sensors->display($sensors->airFile()),
            'probes' => self::probes($sensors),
            'probe_roles' => TemperatureProbeRepository::ROLES,
            'mail' => $this->currentMailSettings(),
            'mail_from_interface' => $this->notifier->isConfiguredInInterface(),
            'mail_enabled' => $status->isEnabled('mail'),
            'encryptions' => MailSettings::ENCRYPTIONS,
            'push' => ['token' => ''] + $pushConfig->settings(),
            'push_has_token' => $pushConfig->settings()['token'] !== '',
            'push_topic_suggestion' => 'myreefpi-' . bin2hex(random_bytes(8)),
            'alert_levels' => $pushConfig->levels(),
            'alert_sources' => AlertLevels::SOURCES,
            'level_labels' => array_map(fn(array $l) => $l['label'], AlertLevels::LEVELS),
            'ha_url' => $haUrl = $this->generateUrl('api_state', [], \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL),
            'ha_token' => $haToken = $apiTokens->token(),
            'ha_yaml' => self::homeAssistantYaml($haUrl, $haToken),
            'mqtt' => ['password' => ''] + $mqttConfig->settings(),
            'mqtt_has_password' => $mqttConfig->settings()['password'] !== '',
            'mqtt_state' => self::mqttState($projectDir),
            'mqtt_portions_max' => \App\Service\Feeding::MAX_PORTIONS,
            'voice_phrases' => \App\Domain\HomeAssistantMqtt::phrases(),
        ]);
    }

    /**
     * État du pont MQTT (fichier écrit par app:mqtt:bridge) ; « arrêté » si le processus ne bat plus depuis 2 min.
     * @return array{running: bool, connected: bool, error: ?string, last_command: ?string, last_command_at: ?string}
     */
    public static function mqttState(string $projectDir): array
    {
        $heartbeat = @filemtime($projectDir . '/' . \App\Command\MqttBridgeCommand::HEARTBEAT_FILE);
        $state = json_decode((string)@file_get_contents($projectDir . '/' . \App\Command\MqttBridgeCommand::STATE_FILE), true);
        $state = is_array($state) ? $state : [];
        $running = $heartbeat !== false && time() - $heartbeat < 120;

        return [
            'running' => $running,
            'connected' => $running && !empty($state['connected']),
            'error' => isset($state['error']) ? (string)$state['error'] : null,
            'last_command' => isset($state['last_command']) ? (string)$state['last_command'] : null,
            'last_command_at' => isset($state['last_command_at']) ? (string)$state['last_command_at'] : null,
        ];
    }

    /** Pont MQTT vers Home Assistant : broker (Mosquitto), identifiants, portions des boutons « Nourrir ». */
    #[Route('/mqtt', name: 'configuration_mqtt', methods: ['POST'])]
    public function saveMqtt(Request $request, \App\Repository\MqttConfigRepository $mqttConfig): Response
    {
        $current = $mqttConfig->settings();
        $password = (string)$request->request->get('mqtt_password', '');
        $settings = [
            'enabled' => $request->request->has('mqtt_enabled'),
            'host' => trim((string)$request->request->get('mqtt_host', '')),
            'port' => $request->request->getInt('mqtt_port', 1883),
            'username' => trim((string)$request->request->get('mqtt_username', '')),
            'password' => $request->request->has('mqtt_password_clear') ? '' : ($password !== '' ? $password : $current['password']),
            'feed_portions' => \App\Repository\MqttConfigRepository::portions($request->request->getInt('mqtt_feed_portions', 1)),
            'feed_portions_coraux' => \App\Repository\MqttConfigRepository::portions($request->request->getInt('mqtt_feed_portions_coraux', 1)),
        ];
        $errors = [];
        if ($settings['host'] !== '' && !preg_match('/^[A-Za-z0-9.\-]{1,253}$/', $settings['host'])) {
            $errors[] = 'adresse du broker invalide (nom ou adresse IP, sans http://).';
        }
        if ($settings['port'] < 1 || $settings['port'] > 65535) {
            $errors[] = 'port de 1 à 65535.';
        }
        if ($settings['enabled'] && $settings['host'] === '') {
            $errors[] = 'renseigner l\'adresse du broker pour activer le pont.';
        }
        if ($errors) {
            array_map(fn(string $e) => $this->addFlash('error', 'MQTT : ' . $e), $errors);
        } else {
            $mqttConfig->save($settings);
            $this->notify('Réglages MQTT (Home Assistant) enregistrés.');
        }

        return $this->redirectToRoute('configuration', ['_fragment' => 'notifications']);
    }

    #[Route('/mail', name: 'configuration_mail', methods: ['POST'])]
    public function saveMail(Request $request, MailConfigRepository $mailConfig): Response
    {
        $settings = $this->mailSettingsFromRequest($request);
        $errors = $settings->errors();
        if ($errors) {
            array_map(fn(string $e) => $this->addFlash('error', 'Notifications mail : ' . $e), $errors);
        } else {
            $mailConfig->save($settings);
            $this->addFlash('success', 'Réglages des notifications mail enregistrés.');
        }

        return $this->redirectToRoute('configuration', ['_fragment' => 'notifications']);
    }

    /** AJAX : envoie un mail de test avec les valeurs du formulaire (enregistrées ou non). */
    #[Route('/mail/test', name: 'configuration_mail_test', methods: ['POST'])]
    public function testMail(Request $request): Response
    {
        $settings = $this->mailSettingsFromRequest($request);
        if ($errors = $settings->errors()) {
            return $this->json(['ok' => false, 'message' => implode(' ', $errors)], Response::HTTP_BAD_REQUEST);
        }
        try {
            $this->notifier->sendTest($settings);
        } catch (\Throwable $e) {
            return $this->json(['ok' => false, 'message' => 'Échec de l\'envoi : ' . $e->getMessage()], Response::HTTP_BAD_GATEWAY);
        }

        return $this->json(['ok' => true, 'message' => sprintf('Mail de test envoyé à %s.', implode(', ', $settings->recipients()))]);
    }

    #[Route('/iphone', name: 'configuration_push', methods: ['POST'])]
    public function savePush(Request $request, PushConfigRepository $pushConfig): Response
    {
        [$settings, $errors] = $this->pushSettingsFromRequest($request, $pushConfig);
        if ($errors) {
            array_map(fn(string $e) => $this->addFlash('error', 'Notifications iPhone : ' . $e), $errors);
        } else {
            $pushConfig->save($settings);
            $this->notify('Réglages des notifications iPhone enregistrés.');
        }

        return $this->redirectToRoute('configuration', ['_fragment' => 'notifications']);
    }

    /** AJAX : notification de test avec les valeurs du formulaire (enregistrées ou non) et la criticité choisie. */
    #[Route('/iphone/test', name: 'configuration_push_test', methods: ['POST'])]
    public function testPush(Request $request, PushConfigRepository $pushConfig, PushNotifier $push): Response
    {
        [$settings, $errors] = $this->pushSettingsFromRequest($request, $pushConfig);
        $level = (string)$request->request->get('test_level', 'critique');
        if (!isset(AlertLevels::LEVELS[$level]) || $level === 'aucune') {
            $errors[] = 'Criticité de test invalide.';
        }
        if ($errors) {
            return $this->json(['ok' => false, 'message' => implode(' ', $errors)], Response::HTTP_BAD_REQUEST);
        }
        try {
            $push->test($settings, $level);
        } catch (\Throwable $e) {
            return $this->json(['ok' => false, 'message' => 'Échec de l\'envoi : ' . $e->getMessage()], Response::HTTP_BAD_GATEWAY);
        }

        return $this->json(['ok' => true, 'message' => sprintf('Notification « %s » envoyée sur le sujet %s.', AlertLevels::LEVELS[$level]['label'], $settings['topic'])]);
    }

    /** Nouveau jeton Home Assistant (l'ancien cesse de fonctionner). */
    #[Route('/home-assistant/jeton', name: 'configuration_ha_token', methods: ['POST'])]
    public function regenerateHaToken(ApiTokenRepository $apiTokens): Response
    {
        $apiTokens->regenerate();
        $this->notify('Nouveau jeton Home Assistant créé : mettre à jour la configuration de Home Assistant.');

        return $this->redirectToRoute('configuration', ['_fragment' => 'notifications']);
    }

    /** Configuration Home Assistant prête à copier : capteur REST + script de lecture à voix haute. */
    public static function homeAssistantYaml(string $url, string $token): string
    {
        $ssl = str_starts_with($url, 'https://') ? "\n    verify_ssl: false  # certificat local (mkcert) : à retirer avec un certificat reconnu" : '';

        return <<<YAML
            # configuration.yaml de Home Assistant (puis Outils de développement › Vérifier et redémarrer)
            rest:
              - resource: {$url}
                headers:
                  Authorization: "Bearer {$token}"
                scan_interval: 60{$ssl}
                sensor:
                  - name: "Aquarium état"
                    unique_id: aquarium_etat
                    value_template: "{{ value_json.level }}"
                    json_attributes: [speech, errors, tasks, temperature]

            # clés nommées (« script aquarium: », « automation aquarium: ») : compatibles avec un
            # « script: !include scripts.yaml » / « automation: !include automations.yaml » existant
            script aquarium:
              etat_aquarium:
                alias: "État aquarium"
                icon: mdi:fishbowl
                sequence:
                  - action: homeassistant.update_entity
                    target:
                      entity_id: sensor.aquarium_etat
                  - delay: 2
                  - action: tts.speak
                    target:
                      entity_id: tts.home_assistant_cloud
                    data:
                      media_player_entity_id: media_player.REMPLACER_PAR_TON_ENCEINTE
                      message: "{{ state_attr('sensor.aquarium_etat', 'speech') }}"
                      language: fr-FR

            # surveillance extérieure : si le Pi de l'aquarium ne répond plus (coupure, carte SD…), Home Assistant prévient
            automation aquarium:
              - id: aquarium_injoignable
                alias: "Aquarium injoignable"
                triggers:
                  - trigger: state
                    entity_id: sensor.aquarium_etat
                    to: "unavailable"
                    for: "00:05:00"
                actions:
                  - action: notify.notify
                    data:
                      title: "Aquarium injoignable"
                      message: "Le Raspberry de l'aquarium ne répond plus depuis 5 minutes : plus aucune surveillance ni alerte. Vérifier l'alimentation et le réseau."
              - id: aquarium_de_retour
                alias: "Aquarium de nouveau joignable"
                triggers:
                  - trigger: state
                    entity_id: sensor.aquarium_etat
                    from: "unavailable"
                    for: "00:01:00"
                actions:
                  - action: notify.notify
                    data:
                      title: "Aquarium de nouveau joignable"
                      message: "Le Raspberry de l'aquarium répond de nouveau."
            YAML;
    }

    #[Route('/criticite', name: 'configuration_alert_levels', methods: ['POST'])]
    public function saveAlertLevels(Request $request, PushConfigRepository $pushConfig): Response
    {
        $current = $pushConfig->levels();
        $changed = [];
        foreach ($request->request->all('level') as $source => $level) {
            if (isset(AlertLevels::SOURCES[$source], AlertLevels::LEVELS[$level]) && $current[$source] !== $level) {
                $pushConfig->setLevel($source, $level);
                $changed[] = AlertLevels::SOURCES[$source]['label'] . ' : ' . AlertLevels::LEVELS[$level]['label'];
            }
        }
        $this->notify($changed ? 'Criticité enregistrée (' . implode(', ', $changed) . ').' : 'Criticité : aucun changement.');

        return $this->redirectToRoute('configuration', ['_fragment' => 'notifications']);
    }

    /**
     * Formulaire → réglages ntfy ; jeton laissé vide = jeton actuel conservé.
     * @return array{0: array{enabled: bool, server: string, topic: string, token: string, min_level: string, quiet_enabled: bool, quiet_start: string, quiet_end: string}, 1: list<string>}
     */
    private function pushSettingsFromRequest(Request $request, PushConfigRepository $pushConfig): array
    {
        $token = trim((string)$request->request->get('push_token', ''));
        if ($token === '' && !$request->request->has('push_token_clear')) {
            $token = $pushConfig->settings()['token'];
        }
        $settings = [
            'enabled' => $request->request->has('push_enabled'),
            'server' => rtrim(trim((string)$request->request->get('push_server', '')), '/'),
            'topic' => trim((string)$request->request->get('push_topic', '')),
            'token' => $token,
            'min_level' => (string)$request->request->get('push_min_level', 'info'),
            'quiet_enabled' => $request->request->has('push_quiet_enabled'),
            'quiet_start' => (string)$request->request->get('push_quiet_start', '22:00'),
            'quiet_end' => (string)$request->request->get('push_quiet_end', '08:00'),
        ];
        $errors = [];
        if (!preg_match('#^https?://[a-z0-9.-]+(:\d+)?(/[\w./-]*)?$#i', $settings['server'])) {
            $errors[] = 'Adresse du serveur ntfy invalide (ex. https://ntfy.sh).';
        }
        if (!preg_match('/^[A-Za-z0-9_-]{8,64}$/', $settings['topic'])) {
            $errors[] = 'Sujet invalide : 8 à 64 caractères (lettres, chiffres, - et _), difficile à deviner.';
        }
        if (!isset(AlertLevels::LEVELS[$settings['min_level']]) || $settings['min_level'] === 'aucune') {
            $errors[] = 'Seuil de criticité invalide.';
        }
        foreach (['quiet_start' => 'Début', 'quiet_end' => 'Fin'] as $key => $label) {
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $settings[$key])) {
                $errors[] = $label . ' des heures calmes invalide (HH:MM).';
            }
        }

        return [$settings, $errors];
    }

    /** Réglages en vigueur, null si aucun n'est lisible (config.json sans SMTP). */
    private function currentMailSettings(): ?MailSettings
    {
        try {
            return $this->notifier->settings();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Formulaire → réglages ; mot de passe laissé vide = mot de passe actuel conservé. */
    private function mailSettingsFromRequest(Request $request): MailSettings
    {
        $field = fn(string $name) => trim((string)$request->request->get($name, ''));
        $password = (string)$request->request->get('mail_password', '');
        if ($password === '' && !$request->request->has('mail_password_clear')) {
            $password = $this->currentMailSettings()->password ?? '';
        }

        return new MailSettings(
            $field('mail_host'),
            (int)$field('mail_port'),
            $field('mail_encryption'),
            $field('mail_username'),
            $password,
            $field('mail_from_email'),
            $field('mail_from_name'),
            $field('mail_to_email'),
        );
    }

    /**
     * @param list<array<string, mixed>> $values
     * @param list<array<string, mixed>> $statuses
     * @return array<string, list<array{title: string, icon: string, items: list<array<string, mixed>>, statuses: list<array<string, mixed>>}>> onglet => sections
     */
    public static function valueSections(array $values, array $statuses = []): array
    {
        $byName = array_diff_key(array_column($values, null, 'name'), array_flip(self::ELSEWHERE_VALUES));
        $statusByName = array_column($statuses, null, 'name');
        $sections = [];
        foreach (self::VALUE_SECTIONS as $tab => $tabSections) {
            foreach ($tabSections as $section) {
                [$title, $icon, $names] = $section;
                $items = array_values(array_filter(array_map(fn(string $n) => $byName[$n] ?? null, $names)));
                $linked = array_values(array_filter(array_map(fn(string $n) => $statusByName[$n] ?? null, $section[3] ?? [])));
                foreach ($names as $name) {
                    unset($byName[$name]);
                }
                if ($items || $linked) {
                    $sections[$tab][] = ['title' => $title, 'icon' => $icon, 'items' => $items, 'statuses' => $linked];
                }
            }
        }
        if ($byName) {
            $sections['reglages'][] = ['title' => 'Autres', 'icon' => 'fa-cog', 'items' => array_values($byName), 'statuses' => []];
        }

        return $sections;
    }

    /**
     * @param list<array<string, mixed>> $statuses
     * @return array<string, list<array{title: string, icon: string, items: list<array<string, mixed>>}>> onglet => sections
     */
    public static function statusSections(array $statuses): array
    {
        // interrupteurs affichés avec leurs réglages (ex. éclairage du refuge) ou seulement sur l'accueil (marche / arrêt)
        $linked = array_merge(self::ELSEWHERE_STATUSES, ...array_map(fn(array $s) => $s[3] ?? [], array_merge(...array_values(self::VALUE_SECTIONS))));
        $statuses = array_values(array_filter($statuses, fn(array $s) => !in_array($s['name'], $linked, true)));
        $sections = [];
        foreach (self::STATUS_SECTIONS as $groupe => [$tab, $title, $icon]) {
            $items = array_values(array_filter($statuses, fn(array $s) => (int)$s['groupe'] === $groupe));
            if ($items) {
                $sections[$tab][] = ['title' => $title, 'icon' => $icon, 'items' => $items];
            }
        }
        $others = array_values(array_filter($statuses, fn(array $s) => !isset(self::STATUS_SECTIONS[(int)$s['groupe']])));
        if ($others) {
            $sections['interrupteurs'][] = ['title' => 'Autres', 'icon' => 'fa-cog', 'items' => $others];
        }

        return $sections;
    }

    /**
     * Cartes « nettoyage » : dernière date, jours écoulés et échéance du rappel. @return list<array<string, mixed>>
     * @return list<array<string, mixed>>
     */
    private function cleanings(MeasureRepository $measures, ConfigRepository $config): array
    {
        $cards = [];
        foreach (['refuge' => ['Refuge', 'fa-anchor'], 'ecumeur' => ['Écumeur', 'fa-filter'], 'pompes' => ['Pompes', 'fa-cog']] as $type => [$label, $icon]) {
            $last = $measures->lastCleaned($type);
            $days = $last ? Dates::daysBetween($last) : null;
            $max = max(1, $config->getInt('check_clean_' . $type));
            $cards[] = [
                'type' => $type,
                'label' => $label,
                'icon' => $icon,
                'last' => $last,
                'ago' => $last ? Dates::ago($last) : null,
                'days' => $days,
                'max' => $max,
                'percent' => $days === null ? 100 : min(100, (int)round($days * 100 / $max)),
                'overdue' => $days === null || $days >= $max,
            ];
        }

        return $cards;
    }

    #[Route('', name: 'configuration_save', methods: ['POST'])]
    public function save(Request $request, ConfigRepository $config): Response
    {
        $types = array_column($config->all(), 'type', 'name');
        $errors = [];
        foreach ($request->request->all() as $name => $value) {
            if (!isset($types[$name]) || !is_scalar($value)) {
                continue;
            }
            $value = trim((string)$value);
            if ($types[$name] === 'time' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value)) {
                $errors[] = "Heure invalide pour « {$name} » : {$value}";
                continue;
            }
            if ($types[$name] === 'numeric' && !is_numeric(str_replace(',', '.', $value))) {
                $errors[] = "Nombre invalide pour « {$name} » : {$value}";
                continue;
            }
            if (isset(ConfigRepository::BOUNDS[$name])) {
                [$min, $max] = ConfigRepository::BOUNDS[$name];
                $number = (float)str_replace(',', '.', $value);
                if ($number < $min || $number > $max || floor($number) != $number) {
                    $errors[] = "« {$name} » doit être un nombre entier entre {$min} et {$max} : {$value}";
                    continue;
                }
            }
            $config->set($name, $types[$name] === 'numeric' ? str_replace(',', '.', $value) : $value);
        }
        foreach ($errors as $error) {
            $this->addFlash('error', $error);
        }
        $this->notify($errors ? 'Les autres configurations ont été sauvegardées.' : 'Les configurations ont été sauvegardées.');

        return $this->redirectToTab($request);
    }

    /** AJAX : interrupteurs de statut (cases cochées = actives). */
    #[Route('/statuts', name: 'configuration_status', methods: ['POST'])]
    public function saveStatus(Request $request, StatusRepository $status, Relay $relay): Response
    {
        // seuls les interrupteurs du formulaire envoyé (un formulaire par onglet) ; sans liste : tous (compatibilité)
        $names = $request->request->all('names') ?: $status->names();
        foreach (array_intersect($status->names(), $names) as $name) {
            $status->set($name, $request->request->has($name));
        }
        if ($request->request->has('force_turn_on_eclairage')) {
            try {
                $relay->on('refuge_eclairage');
            } catch (GpioException $e) {
                return new Response($e->getMessage(), Response::HTTP_SERVICE_UNAVAILABLE);
            }
        }
        $this->logs->log('Interrupteurs enregistrés : ' . implode(', ', array_map(
            fn(string $name) => $name . ($request->request->has($name) ? ' oui' : ' non'),
            array_values(array_intersect($status->names(), $names))
        )));

        return new Response('ok');
    }

    private function redirectToTab(Request $request, string $default = 'reglages'): Response
    {
        $tab = (string)$request->request->get('_tab', $default);

        return $this->redirectToRoute('configuration', ['_fragment' => isset(self::TABS[$tab]) ? $tab : $default]);
    }

    #[Route('/purge', name: 'configuration_purge', methods: ['POST'])]
    public function purge(MeasureRepository $measures): Response
    {
        $measures->purgeOlderThan(new \DateTimeImmutable('-30 days'));
        $this->notify('Les données de plus de 30 jours ont été supprimées.');

        return $this->redirectToRoute('configuration', ['_fragment' => 'entretien']);
    }

    #[Route('/nettoyage/{type}', name: 'configuration_clean', requirements: ['type' => 'refuge|ecumeur|pompes'], methods: ['POST'])]
    public function clean(string $type, MeasureRepository $measures): Response
    {
        $measures->markCleaned($type);
        $this->notify([
            'refuge' => 'Le refuge a été marqué comme nettoyé.',
            'ecumeur' => "L'écumeur a été marqué comme nettoyé.",
            'pompes' => 'Les pompes ont été marquées comme nettoyées.',
        ][$type]);

        return $this->redirectToRoute('configuration', ['_fragment' => 'entretien']);
    }

    /** AJAX : lecture instantanée d'une sonde. */
    #[Route('/temperature/{sensor}', name: 'configuration_temperature', requirements: ['sensor' => 'eau|air'], methods: ['POST'])]
    public function temperature(string $sensor, SensorReader $sensors): Response
    {
        return new Response($sensors->display($sensor === 'eau' ? $sensors->waterFile() : $sensors->airFile()));
    }

    /** AJAX : lecture instantanée d'une sonde désignée par son numéro (carte « Sondes de température »). */
    #[Route('/sonde/{serial}', name: 'configuration_probe_read', requirements: ['serial' => '28-[0-9a-f]{12}'], methods: ['POST'])]
    public function probeRead(string $serial, SensorReader $sensors): Response
    {
        return new Response($sensors->display($sensors->serialFile($serial)));
    }

    /** Affectation des sondes DS18B20 à l'eau et à l'air (champ role[numéro] = eau | air | vide). */
    #[Route('/sondes', name: 'configuration_probes', methods: ['POST'])]
    public function saveProbes(Request $request, SensorReader $sensors, TemperatureProbeRepository $probes): Response
    {
        $roles = $request->request->all('role');
        $assignments = [];
        foreach ($roles as $serial => $role) {
            $serial = (string)$serial;
            $role = (string)$role;
            if ($role === '' || !SensorReader::isSerial($serial)) {
                continue;
            }
            if (!isset(TemperatureProbeRepository::ROLES[$role])) {
                $this->addFlash('error', 'Affectation de sonde inconnue.');

                return $this->redirectToRoute('configuration', ['_fragment' => 'entretien']);
            }
            if (isset($assignments[$role])) {
                $this->addFlash('error', sprintf('Deux sondes sont affectées à « %s » : une seule par mesure.', TemperatureProbeRepository::ROLES[$role]));

                return $this->redirectToRoute('configuration', ['_fragment' => 'entretien']);
            }
            $assignments[$role] = $serial;
        }
        $probes->replace($assignments);
        $this->notify(sprintf(
            'Sondes de température : eau = %s, air = %s.',
            $assignments['eau'] ?? 'aucune',
            $assignments['air'] ?? 'aucune'
        ));

        return $this->redirectToRoute('configuration', ['_fragment' => 'entretien']);
    }

    /**
     * Sondes de la carte « Sondes de température » : détectées sur le bus et affectées (même absentes du bus),
     * avec leur affectation et leur lecture.
     * @return list<array{serial: string, role: ?string, present: bool, value: string}>
     */
    private static function probes(SensorReader $sensors): array
    {
        $assigned = array_flip($sensors->assignments());
        $detected = $sensors->detected();
        $serials = array_unique(array_merge($detected, array_map('strval', array_keys($assigned))));
        sort($serials);

        return array_map(static fn(string $serial) => [
            'serial' => $serial,
            'role' => $assigned[$serial] ?? null,
            'present' => in_array($serial, $detected, true),
            'value' => in_array($serial, $detected, true) ? $sensors->display($sensors->serialFile($serial)) : 'Absente du bus',
        ], $serials);
    }

    /** Confirmation à l'écran et dans le journal (pas de mail : réservé aux alertes, rappels et rapport). */
    private function notify(string $message): void
    {
        $this->addFlash('success', $message);
        $this->logs->log($message);
    }
}
