<?php

namespace App\Controller;

use App\Domain\Equipment as E;
use App\Domain\WeekCalendar;
use App\Mail\AlertMailer;
use App\Repository\MeasureRepository;
use App\Repository\StateRepository;
use App\Repository\StatusRepository;
use App\Repository\TimerRepository;
use App\Service\Charts;
use App\Service\Dates;
use App\Service\Feeding;
use App\Service\Relay;
use App\Service\Reminders;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    /** états bailling en erreur pour chacun des 3 capteurs */
    private const BAILLING_ERRORS = [
        1 => ['state_1', 'state_2', 'state_3', 'state_5', 'state_9', 'state_10'],
        2 => ['state_2', 'state_4', 'state_5', 'state_6', 'state_9', 'state_10'],
        3 => ['state_3', 'state_4', 'state_5', 'state_7', 'state_9', 'state_10'],
    ];

    /** équipements arrêtables depuis les Actions rapides => rappel affiché sur la tuile quand ils sont arrêtés */
    private const STOP_SWITCHES = [
        E::OSMOLATEUR => '« Activer l\'osmolateur » désactivé',
        E::ECUMEUR => 'arrêté depuis sa prise (n° 6)',
    ];

    private const ICONS = [
        E::OSMOLATEUR => 'fa-tint',
        E::ECUMEUR => 'fa-filter',
        E::TEMPERATURE => 'fa-thermometer-half',
        E::CUVE_OSMOSE => 'fa-database',
        E::FILTRE_ROULEAU => 'fa-film',
        E::FUITE => 'fa-umbrella',
        E::REFUGE_TROP_PLEIN => 'fa-leaf',
        E::DOSAGE => 'fa-eyedropper',
        E::NOURRISSAGE => 'fa-cutlery',
    ];

    /**
     * Tuiles d'état de l'accueil : 3 lignes de 4, regroupées par type (fond teinté par groupe).
     * Ligne 1 : eau et niveaux ; ligne 2 : filtration, puis vie du bac ; ligne 3 : dosage Balling.
     */
    public const TILE_ROWS = [
        [E::OSMOLATEUR, E::CUVE_OSMOSE, E::REFUGE_TROP_PLEIN, E::FUITE],
        [E::ECUMEUR, E::FILTRE_ROULEAU, E::TEMPERATURE, E::NOURRISSAGE],
        [E::DOSAGE, 'bailling_1', 'bailling_2', 'bailling_3'],
    ];

    /** groupe de chaque tuile (classe tile-g-… : fond teinté) */
    public const TILE_GROUPS = [
        E::OSMOLATEUR => 'eau', E::CUVE_OSMOSE => 'eau', E::REFUGE_TROP_PLEIN => 'eau', E::FUITE => 'eau',
        E::ECUMEUR => 'filtration', E::FILTRE_ROULEAU => 'filtration',
        E::TEMPERATURE => 'vie', E::NOURRISSAGE => 'vie',
        E::DOSAGE => 'dosage', 'bailling_1' => 'dosage', 'bailling_2' => 'dosage', 'bailling_3' => 'dosage',
    ];

    #[Route('/', name: 'dashboard', methods: ['GET'])]
    public function index(
        Reminders $reminders,
        StatusRepository $status,
        TimerRepository $timers,
        StateRepository $states,
        MeasureRepository $measures,
        AlertMailer $alerts,
        Charts $charts,
        Relay $relay,
        Feeding $feeding,
        \App\Repository\FeedingRepository $feedingRepository,
        \App\Service\Pauses $pauses,
        \App\Repository\ConfigRepository $config,
    ): Response {
        $equipments = [];
        foreach ($states->findByPaths([E::OSMOLATEUR, E::ECUMEUR, E::TEMPERATURE, E::CUVE_OSMOSE, E::FILTRE_ROULEAU, E::FUITE, E::REFUGE_TROP_PLEIN, E::DOSAGE, E::NOURRISSAGE]) as $state) {
            // arrêt volontaire (interrupteur d'activation coupé) : état exclu des alertes, affiché « arrêté » et non en erreur
            $stopped = $state['error'] && $state['exclude_check'] && isset(self::STOP_SWITCHES[$state['path']]);
            // pause minutée (bouton Pause écumeur / osmolateur ou changement d'eau) : affichée en orange tant qu'elle court ;
            // pause levée ou échue mais état pas encore relu par le cron (≤ 1 min) : « REPRISE », plus en orange
            $until = $state['value'] === 'state_97' && isset(E::PAUSABLE[$state['path']]) ? $timers->get($state['path']) : null;
            $paused = $state['value'] === 'state_97' && ($until !== null || !isset(E::PAUSABLE[$state['path']]));
            $resuming = $state['value'] === 'state_97' && !$paused;
            $equipments[] = $state + [
                'icon' => self::ICONS[$state['path']] ?? 'fa-power-off',
                'stopped' => $stopped,
                'paused' => $paused,
                'resuming' => $resuming,
                'detail' => match (true) {
                    $stopped => self::STOP_SWITCHES[$state['path']],
                    $paused => $until ? "jusqu'à " . $until->format('H:i') : '',
                    $resuming => 'pause terminée, relecture du capteur',
                    $state['path'] === E::TEMPERATURE && $state['value'] === 'state_5' => sprintf('trop basse : %s (minimum %s °C)', $alerts->lastValue(MeasureRepository::WATER_TEMPERATURE, ' °C'), str_replace('.', ',', (string)$config->getFloat('temperature_min'))),
                    $state['path'] === E::TEMPERATURE && $state['value'] === 'state_6' => sprintf('trop haute : %s (maximum %s °C)', $alerts->lastValue(MeasureRepository::WATER_TEMPERATURE, ' °C'), str_replace('.', ',', (string)$config->getFloat('temperature_max'))),
                    $state['path'] === E::TEMPERATURE && !$state['error'] => $alerts->lastValue(MeasureRepository::WATER_TEMPERATURE, ' °C'),
                    default => self::lastPart($state['message']),
                },
            ];
        }

        $bailling = $states->find(E::BAILLING);
        foreach (self::BAILLING_ERRORS as $n => $errorStates) {
            $equipments[] = [
                'path' => 'bailling_' . $n,
                'label' => 'Niveau bailling ' . $n,
                'icon' => 'fa-flask',
                'error' => $bailling && in_array($bailling['value'], $errorStates, true),
                'stopped' => false, 'paused' => false, 'resuming' => false,
                'detail' => $bailling && $bailling['value'] === 'state_99' ? self::lastPart($bailling['message']) : '',
                'created_at' => $bailling['created_at'] ?? null,
            ];
        }
        $equipments = self::tileRows($equipments);

        $timersByType = [];
        $waterChange = [];   // bulle du bouton « Changement d'eau » : ce qu'il met en pause et combien de temps
        $now = new \DateTimeImmutable();
        foreach (E::PAUSABLE as $type => $label) {
            $timersByType[$type] = $timers->get($type);
            $waterChange[] = ['label' => $label, 'effect' => E::PAUSE_EFFECTS[$type], 'minutes' => $pauses->minutes($type, $now)];
        }

        $lastChange = $measures->last(MeasureRepository::WATER_CHANGES);
        $feedingToday = $feeding->today($now);

        return $this->render('dashboard/index.html.twig', [
            'overdue' => $reminders->todo(),
            'sockets' => $relay->sockets(),
            'feeding_today' => $feedingToday,
            'feeding_skipped' => $feeding->isSkippedOn(new \DateTimeImmutable()),
            'feeding_auto' => $status->isEnabled(E::NOURRISSAGE),
            'feeding_pause' => $feedingRepository->pause(),
            'quick_statuses' => $status->findByNames(['on_off_osmolateur']),
            'timers' => $timersByType,
            'water_change_pauses' => $waterChange,
            'progress' => $reminders->progress(),
            'calendar' => WeekCalendar::build(
                E::WEEKLY_FEEDING,
                $feedingRepository->schedules(),
                $feedingToday,
                (string)$config->getRaw('eclairage_aquarium_debut'),
                (string)$config->getRaw('eclairage_aquarium_fin'),
                $now,
                $reminders->schedule(),
            ),
            'feeding_colors' => E::FEEDING_COLORS,
            'controles' => $states->controles(),
            'tile_rows' => $equipments,
            'tile_groups' => self::TILE_GROUPS,
            'prime_seconds' => $config->getBounded('duree_amorcage_pompes'),
            'charts' => [
                'water' => $charts->waterTemperature(),
                'air' => $charts->airTemperature(),
                'evaporation' => $charts->evaporation(),
            ],
            'last_change' => $lastChange ? $lastChange['value'] . ' litres ' . Dates::ago($lastChange['created_at']) : '',
        ]);
    }

    /**
     * Range les tuiles selon TILE_ROWS (une tuile inconnue va sur une ligne de plus).
     * @param list<array<string, mixed>> $tiles
     * @return list<list<array<string, mixed>>>
     */
    public static function tileRows(array $tiles): array
    {
        $byPath = array_column($tiles, null, 'path');
        $rows = [];
        foreach (self::TILE_ROWS as $paths) {
            $row = array_values(array_filter(array_map(fn(string $p) => $byPath[$p] ?? null, $paths)));
            foreach ($paths as $p) {
                unset($byPath[$p]);
            }
            if ($row) {
                $rows[] = $row;
            }
        }
        if ($byPath) {
            $rows[] = array_values($byPath);
        }

        return $rows;
    }

    private static function lastPart(?string $message): string
    {
        $parts = explode('-', (string)$message);

        return trim((string)end($parts));
    }
}
