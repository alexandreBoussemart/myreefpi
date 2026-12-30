<?php

namespace App\Controller;

use App\Repository\StatusRepository;
use App\Domain\Equipment;
use App\Domain\GpioWiring;
use App\Domain\Levels;
use App\Gpio\GpioClient;
use App\Repository\LogRepository;
use App\Repository\SensorConfigRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use App\Gpio\GpioException;
use App\Service\Relay;
use App\Service\RelayTest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use App\Repository\CronTaskRepository;
use App\Scheduler\Scheduler;
use Lorisleiva\CronTranslator\CronTranslator;
use Symfony\Component\Routing\Attribute\Route;

/** Relais, capteurs de niveau et planification des crons. */
final class HardwareController extends AbstractController
{
    #[Route('/relais', name: 'relais', methods: ['GET'])]
    public function relays(Relay $relay, RelayTest $tests, #[Autowire('%kernel.project_dir%')] string $projectDir): Response
    {
        return $this->render('relais/index.html.twig', ['sockets' => $tests->sockets($relay->sockets()), 'board' => $relay->board(self::gpioConfig($projectDir))]);
    }

    /**
     * Test d'un relais du module 8 relais (câblage) : collé TEST_SECONDS puis coupé (TimedRelay : coupé quoi qu'il arrive).
     * Refusé si l'appareil est déjà en marche : le test le couperait (pompe de l'osmolateur en plein remplissage…).
     */
    #[Route('/relais/{name}/test', name: 'relais_test', methods: ['POST'])]
    public function test(string $name, Relay $relay, \App\Service\TimedRelay $timed, LogRepository $logs, #[Autowire('%kernel.project_dir%')] string $projectDir): Response
    {
        $item = array_values(array_filter($relay->board(self::gpioConfig($projectDir)), fn(array $r) => $r['name'] === $name))[0] ?? null;
        if ($item === null) {
            throw $this->createNotFoundException();
        }
        if ($item['on'] === null) {
            return $this->json(['ok' => false, 'message' => 'Service GPIO injoignable : relais non testé.', 'on' => null], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        if ($item['on']) {
            return $this->json(['ok' => false, 'message' => sprintf('%s déjà en marche : pas de test (il le couperait).', $item['label']), 'on' => true], Response::HTTP_CONFLICT);
        }
        try {
            $timed->run($name, self::TEST_SECONDS);
        } catch (GpioException $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage(), 'on' => null], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $message = sprintf('Test du relais %d (K%d, %s) : collé %d s puis coupé.', $item['n'], $item['k'], $item['label'], self::TEST_SECONDS);
        $logs->log($message);
        $after = $relay->states()[$name] ?? null;

        return $this->json(['ok' => $after === false, 'message' => $after === false ? $message : $message . ' État relu : ' . ($after === null ? 'inconnu' : 'encore collé !'), 'on' => $after]);
    }

    public const TEST_SECONDS = 1;

    /** @return array{inputs: array<string, int>, relays: array<string, array{n: int, pin: int, circuit?: string, watchdog?: int}>} */
    private static function gpioConfig(string $projectDir): array
    {
        return json_decode((string)file_get_contents($projectDir . '/config/gpio.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Test direct d'une prise automatique (chauffage, écumeur) : agit sur le relais, automatisme suspendu 5 min. */
    #[Route('/relais/{name}/essai/{action}', name: 'relais_essai', requirements: ['name' => 'chauffage|ecumeur', 'action' => 'on|off'], methods: ['POST'])]
    public function directTest(string $name, string $action, Request $request, Relay $relay, RelayTest $tests, LogRepository $logs): Response
    {
        $ok = true;
        try {
            $until = $tests->switch($name, $action === 'on', new \DateTimeImmutable());
            $message = sprintf('Test de la prise %s : %s, automatisme suspendu jusqu\'à %s.', Equipment::relayLabel($name), $action === 'on' ? 'allumée' : 'éteinte', $until->format('H:i'));
            $logs->log($message);
        } catch (GpioException $e) {
            $ok = false;
            $message = $e->getMessage();
        }
        if ($request->isXmlHttpRequest()) {
            $socket = array_values(array_filter($tests->sockets($relay->sockets()), fn(array $s) => $s['name'] === $name))[0];

            return $this->json(['ok' => $ok, 'message' => $message, 'on' => $socket['on'], 'text' => $socket['text']], $ok ? Response::HTTP_OK : Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $this->addFlash($ok ? 'success' : 'error', $message);

        return $this->redirectToRoute('relais');
    }

    /** Fin des tests directs : prises remises comme avant, automatismes repris. */
    #[Route('/relais/essai/fin', name: 'relais_essai_fin', methods: ['POST'])]
    public function endDirectTest(RelayTest $tests, LogRepository $logs): Response
    {
        try {
            $done = $tests->finish();
            $message = $done === [] ? 'Aucun test en cours.' : 'Automatisme repris : ' . implode(', ', array_map(Equipment::relayLabel(...), $done)) . '.';
            $logs->log($message);
            $this->addFlash('success', $message);
        } catch (GpioException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('relais');
    }

    /** Allume / éteint une prise. En AJAX (boutons des prises) : réponse JSON avec l'état réel relu auprès du service GPIO. */
    #[Route('/relais/{name}/{action}', name: 'relais_switch', requirements: ['action' => 'on|off'], methods: ['POST'])]
    public function switch(string $name, string $action, Request $request, Relay $relay, StatusRepository $statuses, LogRepository $logs): Response
    {
        if (!isset(Equipment::RELAYS[$name])) {
            throw $this->createNotFoundException();
        }
        $label = Equipment::relayLabel($name);
        $switch = Equipment::RELAYS[$name]['switch'] ?? null;
        $error = null;
        if ($switch !== null) {
            // prise commandée par un interrupteur (écumeur) : on bascule l'interrupteur, le cron allume / coupe la prise
            $statuses->set($switch, $action === 'on');
            $message = sprintf('%s : %s.', $label, $action === 'on' ? 'en marche (prise allumée par le cron si le godet est OK)' : 'arrêté');
            $logs->log($message);
            if ($action === 'off') {
                $relay->tryOff($name); // coupée tout de suite, sans attendre le cron
            }
        } else {
            try {
                $relay->switch($name, $action);
                $message = sprintf('%s : %s.', $label, $action === 'on' ? 'allumée' : 'éteinte');
            } catch (GpioException $e) {
                $message = $error = $e->getMessage();
                $status = Response::HTTP_SERVICE_UNAVAILABLE;
            }
        }

        if ($request->isXmlHttpRequest()) {
            $socket = array_values(array_filter($relay->sockets(), fn(array $s) => $s['name'] === $name))[0] ?? null;
            if ($switch !== null && $action === 'on' && $socket !== null) {
                $socket['text'] = 'En marche'; // le cron allume la prise dans les secondes qui suivent (si le godet est OK)
            }

            return $this->json(
                ['ok' => $error === null, 'message' => $message, 'on' => $socket['on'] ?? null, 'text' => $socket['text'] ?? 'Inconnu'],
                $status ?? Response::HTTP_OK,
            );
        }
        $this->addFlash($error === null ? 'success' : 'error', $message);

        return $this->redirectToRoute('relais');
    }

    /** Capteurs de niveau : valeur lue en direct, état interprété et réglage du sens de chaque contact. */
    #[Route('/capteurs', name: 'capteurs', methods: ['GET'])]
    public function sensors(GpioClient $gpio, SensorConfigRepository $sensorConfig, #[Autowire('%kernel.project_dir%')] string $projectDir): Response
    {
        $sensors = $this->readSensors($gpio, $sensorConfig, $projectDir);

        return $this->render('capteurs/index.html.twig', ['sensors' => $sensors, 'gpio_available' => $sensors[0]['raw'] !== null]);
    }

    /** AJAX (page Capteurs, chaque seconde) : contact lu et état de chaque capteur, null si le service GPIO est injoignable. */
    #[Route('/capteurs/etat', name: 'capteurs_etat', methods: ['GET'])]
    public function sensorStates(GpioClient $gpio, SensorConfigRepository $sensorConfig, #[Autowire('%kernel.project_dir%')] string $projectDir): Response
    {
        return $this->json(array_map(
            fn(array $s) => ['raw' => $s['raw'], 'alert' => $s['is_alert']],
            array_column($this->readSensors($gpio, $sensorConfig, $projectDir), null, 'name'),
        ), headers: ['Cache-Control' => 'no-store']);
    }

    /** @return non-empty-list<array{name: string, label: string, ok: string, alert: string, alert_raw: int, bcm: int, pin: int, inverted: bool, raw: ?int, is_alert: ?bool, normal_text: string, inverse_text: string}> */
    private function readSensors(GpioClient $gpio, SensorConfigRepository $sensorConfig, string $projectDir): array
    {
        $pins = json_decode((string)file_get_contents($projectDir . '/config/gpio.json'), true, flags: JSON_THROW_ON_ERROR)['inputs'];
        try {
            $raw = $gpio->read(array_keys(Levels::SENSORS));
        } catch (GpioException) {
            $raw = null;
        }
        $inversions = $sensorConfig->inversions();
        $sensors = [];
        foreach (Levels::SENSORS as $name => $sensor) {
            $inverted = !empty($inversions[$name]);
            // valeur brute (0 = contact fermé) qui signale l'alerte avec le réglage actuel
            $alertRaw = $inverted ? 1 - $sensor['alert_raw'] : $sensor['alert_raw'];
            $value = $raw[$name] ?? null;
            // « niveau trop haut (papier encrassé) » : la précision ne tient pas dans le menu sur un téléphone
            $alert = mb_strtolower((string)preg_replace('/ \(.*\)$/', '', $sensor['alert']));
            $sensors[] = $sensor + [
                'name' => $name,
                'bcm' => $pins[$name],
                'pin' => GpioWiring::physicalPin($pins[$name]),
                'inverted' => $inverted,
                'raw' => $value,
                'is_alert' => $value === null ? null : $value === $alertRaw,
                'normal_text' => sprintf('%s = %s', $sensor['alert_raw'] === 0 ? 'Fermé' : 'Ouvert', $alert),
                'inverse_text' => sprintf('%s = %s', $sensor['alert_raw'] === 0 ? 'Ouvert' : 'Fermé', $alert),
            ];
        }

        return $sensors;
    }

    #[Route('/capteurs', name: 'capteurs_save', methods: ['POST'])]
    public function saveSensors(Request $request, SensorConfigRepository $sensorConfig, LogRepository $logs): Response
    {
        $current = $sensorConfig->inversions();
        $changed = [];
        foreach ($request->request->all('sens') as $name => $sens) {
            if (!isset(Levels::SENSORS[$name]) || !in_array($sens, ['normal', 'inverse'], true)) {
                continue;
            }
            $inverted = $sens === 'inverse';
            if ($inverted !== !empty($current[$name])) {
                $sensorConfig->setInverted($name, $inverted);
                $changed[] = Levels::SENSORS[$name]['label'];
                $logs->log(sprintf('Capteur %s : sens %s', $name, $inverted ? 'inversé' : 'par défaut'));
            }
        }
        $this->addFlash('success', $changed
            ? sprintf('Sens enregistré pour : %s (pris en compte par les crons sous 30 s).', implode(', ', $changed))
            : 'Aucun changement.');

        return $this->redirectToRoute('capteurs');
    }

    #[Route('/crons', name: 'crons', methods: ['GET'])]
    public function crons(KernelInterface $kernel, CronTaskRepository $tasks): Response
    {
        $commands = $this->cronCommands($kernel);
        foreach (array_keys($commands) as $name) {
            $tasks->ensure($name);
        }
        $rows = [];
        foreach ($tasks->all() as $name => $task) {
            if (!isset($commands[$name])) {
                continue;
            }
            $valid = Scheduler::isValid($task['expression']);
            $rows[] = $task + [
                'description' => $commands[$name],
                'valid' => $valid,
                'human' => $valid ? CronTranslator::translate($task['expression'], 'fr', true) : 'Expression invalide',
                'next' => $task['enabled'] ? Scheduler::nextRun($task['expression']) : null,
            ];
        }

        return $this->render('cron/index.html.twig', ['tasks' => $rows]);
    }

    #[Route('/crons', name: 'crons_save', methods: ['POST'])]
    public function saveCrons(Request $request, KernelInterface $kernel, CronTaskRepository $tasks): Response
    {
        $expressions = $request->request->all('expression');
        $enabled = $request->request->all('enabled');
        $errors = [];
        foreach (array_keys($this->cronCommands($kernel)) as $name) {
            $expression = (string)preg_replace('/\s+/', ' ', trim((string)($expressions[$name] ?? '')));
            if (!Scheduler::isValid($expression)) {
                $errors[] = sprintf('%s : expression « %s » invalide', $name, $expression);
                continue;
            }
            $tasks->update($name, $expression, isset($enabled[$name]));
        }
        $errors ? array_map(fn($e) => $this->addFlash('error', $e), $errors) : $this->addFlash('success', 'Planification enregistrée.');

        return $this->redirectToRoute('crons');
    }

    /** AJAX : lance une commande app:cron:* (liste blanche) et renvoie sa sortie. */
    #[Route('/crons/run', name: 'crons_run', methods: ['POST'])]
    public function run(Request $request, KernelInterface $kernel, Scheduler $scheduler): Response
    {
        $name = (string)$request->request->get('file');
        if (!array_key_exists($name, $this->cronCommands($kernel))) {
            return new Response('Commande inconnue', Response::HTTP_BAD_REQUEST);
        }
        $process = $scheduler->runNow($name);
        $output = trim($process->getOutput() . $process->getErrorOutput());

        return new Response($process->isSuccessful() ? ($output ?: 'Run ok') : "Erreur ({$process->getExitCode()}) : {$output}");
    }

    /** @return array<string, string> nom => description */
    private function cronCommands(KernelInterface $kernel): array
    {
        $application = new Application($kernel);
        $commands = [];
        foreach ($application->all('app:cron') as $command) {
            $commands[(string)$command->getName()] = $command->getDescription();
        }
        ksort($commands);

        return $commands;
    }
}
