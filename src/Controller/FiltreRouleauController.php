<?php

namespace App\Controller;

use App\Domain\Equipment as E;
use App\Domain\Levels;
use App\Gpio\GpioClient;
use App\Gpio\GpioException;
use App\Repository\ConfigRepository;
use App\Repository\LogRepository;
use App\Repository\SensorConfigRepository;
use App\Repository\StateRepository;
use App\Repository\StatusRepository;
use App\Service\FilterRoller;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Page Filtre à rouleau : état, modèle 3D, réglages, schéma de branchement et historique des avances. */
#[Route('/filtre-rouleau')]
final class FiltreRouleauController extends AbstractController
{
    private const SENSOR = 'filtre_rouleau';

    #[Route('', name: 'filtre_rouleau', methods: ['GET'])]
    public function index(
        GpioClient $gpio,
        FilterRoller $roller,
        StateRepository $states,
        StatusRepository $status,
        SensorConfigRepository $sensorConfig,
        \App\Service\Reserves $reserves,
        #[Autowire('%kernel.project_dir%')] string $projectDir,
    ): Response {
        $config = json_decode((string)file_get_contents($projectDir . '/config/gpio.json'), true, flags: JSON_THROW_ON_ERROR);
        $inverted = !empty($sensorConfig->inversions()[self::SENSOR]);
        $sensor = Levels::SENSORS[self::SENSOR];
        try {
            $raw = (int)$gpio->read([self::SENSOR])[self::SENSOR];
            $motorOn = $gpio->relays()[FilterRoller::MOTOR] ?? null;
        } catch (GpioException) {
            $raw = $motorOn = null;
        }
        $alertRaw = $inverted ? 1 - $sensor['alert_raw'] : $sensor['alert_raw'];
        [$min, $max] = ConfigRepository::BOUNDS[FilterRoller::DURATION];
        $motorRelay = $config['relays'][FilterRoller::MOTOR];

        return $this->render('filtre_rouleau/index.html.twig', [
            'state' => $states->find(E::FILTRE_ROULEAU),
            'level_high' => $raw === null ? null : $raw === $alertRaw,
            'raw' => $raw,
            'motor_on' => $motorOn,
            'enabled' => $status->isEnabled(E::FILTRE_ROULEAU),
            'duration' => $roller->duration(),
            'duration_txt' => FilterRoller::seconds($roller->duration()),
            'delay' => $roller->delay(),
            'delay_bounds' => array_slice(ConfigRepository::BOUNDS[FilterRoller::DELAY], 0, 2),
            'bounds' => [$min, $max],
            'inverted' => $inverted,
            'sens' => [
                // sens par défaut (Levels::SENSORS) : contact fermé = niveau trop haut
                'normal' => 'Contact fermé = niveau trop haut (par défaut)',
                'inverse' => 'Contact ouvert = niveau trop haut (inversé)',
            ],
            'count_day' => $roller->countSince(new \DateTimeImmutable('-24 hours')),
            'count_week' => $roller->countSince(new \DateTimeImmutable('-7 days')),
            'history' => $roller->history(12),
            'roll' => $reserves->roll(new \DateTimeImmutable()),
            'calib_max' => FilterRoller::MAX_CALIBRATION_SECONDS,
            'manual_max' => FilterRoller::MAX_MANUAL_SECONDS,
            'roll_limits' => ['low_days' => \App\Service\Reserves::ROLL_LOW_DAYS, 'low_percent' => \App\Service\Reserves::LOW_PERCENT],
            'wiring' => [
                'watchdog' => $motorRelay['watchdog'] ?? null,
            ],
            'max_advances' => \App\Command\Cron\FiltreRouleauCommand::MAX_ADVANCES,
            'settle_seconds' => \App\Command\Cron\FiltreRouleauCommand::SETTLE_SECONDS,
        ]);
    }

    #[Route('/reglages', name: 'filtre_rouleau_save', methods: ['POST'])]
    public function save(Request $request, ConfigRepository $config, StatusRepository $status, SensorConfigRepository $sensorConfig, LogRepository $logs): Response
    {
        [$min, $max] = ConfigRepository::BOUNDS[FilterRoller::DURATION];
        $duration = str_replace(',', '.', trim((string)$request->request->get('duree')));
        if (!preg_match('/^\d+(\.\d)?$/', $duration) || (float)$duration < $min || (float)$duration > $max) {
            $this->addFlash('error', sprintf("Durée d'avance : de %d à %d secondes, au dixième (« %s »).", $min, $max, $duration));

            return $this->redirectToRoute('filtre_rouleau');
        }
        [$dMin, $dMax] = ConfigRepository::BOUNDS[FilterRoller::DELAY];
        $delay = trim((string)$request->request->get('delai'));
        if (!preg_match('/^\d+$/', $delay) || (int)$delay < $dMin || (int)$delay > $dMax) {
            $this->addFlash('error', sprintf('Délai niveau haut : nombre entier de %d à %d secondes (« %s »).', $dMin, $dMax, $delay));

            return $this->redirectToRoute('filtre_rouleau');
        }
        $config->set(FilterRoller::DURATION, $duration);
        $config->set(FilterRoller::DELAY, $delay);
        $status->set(E::FILTRE_ROULEAU, $request->request->has('auto'));
        $inverted = $request->request->get('sens') === 'inverse';
        if ($request->request->has('sens') && $inverted !== !empty($sensorConfig->inversions()[self::SENSOR])) {
            $sensorConfig->setInverted(self::SENSOR, $inverted);
            $logs->log(sprintf('Capteur %s : sens %s', self::SENSOR, $inverted ? 'inversé' : 'par défaut'));
        }
        $this->addFlash('success', 'Réglages du filtre à rouleau enregistrés.');

        return $this->redirectToRoute('filtre_rouleau');
    }

    /** Rouleau de papier : longueur du rouleau (m) et d'une avance (cm, convertie en vitesse), rouleau neuf posé. */
    #[Route('/rouleau', name: 'filtre_rouleau_roll', methods: ['POST'])]
    public function roll(Request $request, \App\Repository\FilterRollRepository $roll, FilterRoller $roller, LogRepository $logs): Response
    {
        $length = (float)str_replace(',', '.', trim((string)$request->request->get('length_m')));
        $advance = (float)str_replace(',', '.', trim((string)$request->request->get('advance_cm')));
        if ($length < 1 || $length > 500 || $advance < 0 || $advance > 500) {
            $this->addFlash('error', 'Rouleau : longueur de 1 à 500 m, avance de 0 à 500 cm (0 = inconnue).');

            return $this->redirectToRoute('filtre_rouleau');
        }
        $roll->saveLength(round($length, 1));
        $current = $roll->get()['cm_per_s'] * $roller->duration();
        if (abs($advance - $current) >= 0.05) { // avance modifiée à la main : vitesse recalculée
            $roll->setSpeed($advance / $roller->duration());
        }
        if ($request->request->get('action') === 'change') {
            $roll->change();
            $message = sprintf('Filtre à rouleau : rouleau de papier neuf posé (%s m), compteur remis à 0.', self::num($length));
        } else {
            $message = sprintf('Filtre à rouleau : rouleau de %s m, %s cm par avance.', self::num($length), self::num($advance));
        }
        $logs->log($message);
        $this->addFlash('success', $message);

        return $this->redirectToRoute('filtre_rouleau');
    }

    /** Calibrage d'une avance ou marche manuelle (mode=manuel) : Start / confirmation (chaque seconde) / Stop, en AJAX. */
    #[Route('/calibrage/{step}', name: 'filtre_rouleau_calib_step', requirements: ['step' => 'start|keep|stop'], methods: ['POST'])]
    public function calibrationStep(string $step, FilterRoller $roller, Request $request): JsonResponse
    {
        try {
            return match ($step) {
                'start' => (function () use ($roller, $request) {
                    $roller->calibrationStart(null, $request->request->get('mode') === 'manuel');

                    return new JsonResponse(['running' => true, 'seconds' => 0]);
                })(),
                'keep' => new JsonResponse($roller->calibrationKeep()),
                default => new JsonResponse(['running' => false] + $roller->calibrationStop()),
            };
        } catch (GpioException $e) {
            $roller->calibrationStop();

            return new JsonResponse(['running' => false, 'error' => 'Moteur injoignable : ' . $e->getMessage()], 503);
        }
    }

    /** Calibrage : papier mesuré (cm) pour la durée de marche ⇒ vitesse (cm/s). */
    #[Route('/calibrage', name: 'filtre_rouleau_calibrate', methods: ['POST'])]
    public function calibrate(Request $request, \App\Repository\FilterRollRepository $roll, ConfigRepository $config, LogRepository $logs): Response
    {
        $seconds = (float)str_replace(',', '.', (string)$request->request->get('seconds'));
        $cm = (float)str_replace(',', '.', (string)$request->request->get('cm'));
        if ($seconds < 1 || $seconds > FilterRoller::MAX_CALIBRATION_SECONDS || $cm < 0.5 || $cm > 2000) {
            $this->addFlash('error', sprintf('Calibrage : marche de 1 à %d s et papier mesuré de 0,5 à 2000 cm.', FilterRoller::MAX_CALIBRATION_SECONDS));

            return $this->redirectToRoute('filtre_rouleau');
        }
        // la marche chronométrée devient la durée d'avance : une avance = le papier mesuré
        $seconds = round($seconds, 1);
        $speed = $cm / $seconds;
        $roll->setSpeed($speed);
        $config->set(FilterRoller::DURATION, (string)$seconds);
        $message = sprintf("Filtre à rouleau : calibré, durée d'avance réglée à %s s = %s cm de papier (%s cm/s).",
            FilterRoller::seconds($seconds), self::num($cm), self::num($speed, 2));
        $logs->log($message);
        $this->addFlash('success', $message);

        return $this->redirectToRoute('filtre_rouleau');
    }

    private static function num(float $value, int $decimals = 1): string
    {
        return rtrim(rtrim(number_format($value, $decimals, ',', ''), '0'), ',');
    }

    #[Route('/avance', name: 'filtre_rouleau_advance', methods: ['POST'])]
    public function advance(FilterRoller $roller): Response
    {
        try {
            $this->addFlash('success', sprintf('Papier avancé (%s s).', FilterRoller::seconds($roller->advanceManually())));
        } catch (GpioException $e) {
            $this->addFlash('error', 'Avance impossible : ' . $e->getMessage());
        }

        return $this->redirectToRoute('filtre_rouleau');
    }
}
