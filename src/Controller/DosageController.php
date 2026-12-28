<?php

namespace App\Controller;

use App\Domain\Equipment as E;
use App\Gpio\GpioException;
use App\Repository\DosingRepository;
use App\Repository\LogRepository;
use App\Repository\StateRepository;
use App\Repository\StatusRepository;
use App\Service\BallingAdvisor;
use App\Service\Dosing;
use App\Service\DosingException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Page Pompes doseuses : programmation (créneaux libres), calibrage, câblage, historique. */
#[Route('/pompes-doseuses')]
final class DosageController extends AbstractController
{
    private const MAX_SCHEDULES = 48;

    public function __construct(private readonly DosingRepository $repository, private readonly Dosing $dosing, private readonly LogRepository $logs)
    {
    }

    #[Route('', name: 'dosage', methods: ['GET'])]
    public function index(Request $request, StatusRepository $status, StateRepository $states, BallingAdvisor $advisor, \App\Service\Reserves $reserves): Response
    {
        $pumps = [];
        $bottles = $reserves->bottles(new \DateTimeImmutable());
        foreach ($this->repository->pumps() as $id => $pump) {
            $schedules = $this->repository->schedules($id);
            $pumps[$id] = $pump + [
                'schedules' => $schedules,
                'planned_day' => array_sum(array_map(fn(array $s) => $s['enabled'] ? $s['ml'] : 0, $schedules)),
                'dosed_today' => $this->repository->dosedOn($id, new \DateTimeImmutable()),
                'check_seconds' => Dosing::secondsFor($pump, Dosing::CHECK_ML),
                'bottle' => $bottles[$id],
            ];
        }

        return $this->render('dosage/index.html.twig', [
            'pumps' => $pumps,
            'auto' => $status->isEnabled(E::DOSAGE),
            'state' => $states->find(E::DOSAGE),
            'history' => $this->repository->history(40),
            'totals' => $this->repository->dailyTotals(7),
            'balling' => $ballingSettings = $this->repository->ballingSettings(),
            'recipes' => BallingAdvisor::recipes($ballingSettings),
            'solution_liters' => BallingAdvisor::SOLUTION_LITERS,
            'advice' => $advisor->advice(new \DateTimeImmutable()),
            'magnesium' => $advisor->magnesium(),
            'advice_limits' => ['min' => BallingAdvisor::MIN_DAYS, 'max' => BallingAdvisor::MAX_DAYS, 'correction' => BallingAdvisor::CORRECTION_DAYS, 'rise' => BallingAdvisor::MAX_RISE,
                'start' => BallingAdvisor::START_ML_PER_100L, 'doses' => BallingAdvisor::DOSES_PER_DAY, 'offset' => BallingAdvisor::OFFSET_MINUTES, 'mg_min' => BallingAdvisor::MG_MIN],
            'days' => [1 => 'L', 2 => 'M', 3 => 'M', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'],
            'day_names' => [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'],
            'bottle_limits' => ['low_days' => \App\Service\Reserves::BOTTLE_LOW_DAYS, 'low_percent' => \App\Service\Reserves::LOW_PERCENT],
            'calib' => ['pump' => $request->query->getInt('pompe'), 'seconds' => $request->query->get('duree')],
            'calib_ml' => Dosing::CALIBRATION_ML,
            'limits' => ['dose' => Dosing::MAX_DOSE_ML, 'run' => Dosing::MAX_RUN_SECONDS, 'test' => Dosing::MAX_TEST_SECONDS, 'check' => Dosing::CHECK_ML, 'catch_up' => Dosing::CATCH_UP_MINUTES],
        ]);
    }

    /** Réglages des conseils Balling : volume d'eau du bac, concentration des solutions. */
    #[Route('/conseils', name: 'dosage_balling', methods: ['POST'])]
    public function balling(Request $request): Response
    {
        $read = static fn(string $name): float => (float)str_replace(',', '.', (string)$request->request->get($name, '0'));
        $settings = ['tank_liters' => $read('tank_liters'), 'ca_g_per_l' => $read('ca_g_per_l'), 'kh_g_per_l' => $read('kh_g_per_l')];
        if ($settings['tank_liters'] < 10 || $settings['tank_liters'] > 5000) {
            $this->addFlash('error', "Volume d'eau du bac : entre 10 et 5000 litres.");
        } elseif ($settings['ca_g_per_l'] <= 0 || $settings['ca_g_per_l'] > 200 || $settings['kh_g_per_l'] <= 0 || $settings['kh_g_per_l'] > 200) {
            $this->addFlash('error', 'Concentration des solutions : entre 0,1 et 200 g par litre.');
        } else {
            $this->repository->saveBallingSettings($settings);
            $this->addFlash('success', 'Réglages des conseils Balling enregistrés.');
            $this->logs->log(sprintf('Conseils Balling : bac %s L, Balling 1 %s g/L, Balling 2 %s g/L', $settings['tank_liters'], $settings['ca_g_per_l'], $settings['kh_g_per_l']));
        }

        return $this->redirect($this->generateUrl('dosage') . '#dosage-conseils');
    }

    /** Actions rapides de l'accueil : les 3 pompes doseuses tournent ensemble (durée réglable, Configuration › Réglages). */
    #[Route('/amorcer', name: 'dosage_prime', methods: ['POST'])]
    public function prime(\App\Repository\ConfigRepository $config): Response
    {
        $seconds = $config->getBounded('duree_amorcage_pompes');
        try {
            $this->dosing->primeAll($seconds);
            $this->notify(sprintf('Amorçage : les 3 pompes doseuses ont tourné %d s.', $seconds));
        } catch (DosingException | GpioException $e) {
            $this->addFlash('error', 'Amorçage impossible : ' . $e->getMessage());
        }

        return $this->redirectToRoute('dashboard');
    }

    #[Route('/auto', name: 'dosage_auto', methods: ['POST'])]
    public function auto(Request $request, StatusRepository $status): Response
    {
        $enabled = $request->request->has('auto');
        $status->set(E::DOSAGE, $enabled);
        $this->notify($enabled ? 'Dosage automatique activé.' : 'Dosage automatique désactivé : aucune dose automatique.');

        return $this->redirectToRoute('dosage');
    }

    /** Nom, activation et créneaux d'une pompe (la liste remplace la précédente). */
    #[Route('/{id}/programmation', name: 'dosage_schedule', requirements: ['id' => '[1-3]'], methods: ['POST'])]
    public function schedule(int $id, Request $request): Response
    {
        $pump = $this->repository->find($id) ?? throw $this->createNotFoundException();
        $name = trim((string)$request->request->get('name')) ?: $pump['name'];
        $errors = [];
        $schedules = [];
        foreach (array_slice((array)$request->request->all('schedules'), 0, self::MAX_SCHEDULES) as $i => $row) {
            if (!is_array($row) || (($row['time'] ?? '') === '' && ($row['ml'] ?? '') === '')) {
                continue; // ligne vide
            }
            $time = (string)($row['time'] ?? '');
            $ml = (float)str_replace(',', '.', (string)($row['ml'] ?? ''));
            $days = implode('', array_intersect(['1', '2', '3', '4', '5', '6', '7'], array_map('strval', (array)($row['days'] ?? []))));
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) || $ml <= 0 || $ml > Dosing::MAX_DOSE_ML || $days === '') {
                $errors[] = sprintf('Créneau %d : heure (HH:MM), quantité (0,1 à %d ml) et au moins un jour.', (int)$i + 1, Dosing::MAX_DOSE_ML);
                continue;
            }
            $schedules[] = ['time' => $time, 'ml' => round($ml, 1), 'days' => $days, 'enabled' => !empty($row['enabled'])];
        }
        if ($errors) {
            array_map(fn(string $e) => $this->addFlash('error', $pump['name'] . ' : ' . $e), $errors);

            return $this->redirectToRoute('dosage', ['_fragment' => 'dosage-programmation']);
        }
        usort($schedules, fn(array $a, array $b) => strcmp($a['time'], $b['time']));
        $this->repository->savePump($id, mb_substr($name, 0, 64), $request->request->has('enabled'));
        $this->repository->replaceSchedules($id, $schedules);
        $perDay = array_sum(array_map(fn(array $s) => $s['enabled'] ? $s['ml'] : 0, $schedules));
        $this->notify(sprintf('%s : %d créneau(x) enregistré(s), jusqu\'à %s ml par jour.', $name, count($schedules), Dosing::ml($perDay)));

        return $this->redirectToRoute('dosage', ['_fragment' => 'dosage-programmation']);
    }

    /** Bidon de la pompe : rempli (reste = capacité saisie) ou suivi arrêté. */
    #[Route('/{id}/bidon', name: 'dosage_bottle', requirements: ['id' => '[1-3]'], methods: ['POST'])]
    public function bottle(int $id, Request $request): Response
    {
        $pump = $this->repository->find($id);
        if ($pump === null) {
            throw $this->createNotFoundException();
        }
        if ($request->request->get('action') === 'stop') {
            $this->repository->untrack($id);
            $this->notify(sprintf('%s : suivi du bidon arrêté.', $pump['name']));

            return $this->redirectToRoute('dosage', ['_fragment' => 'dosage-programmation']);
        }
        $container = trim((string)$request->request->get('container'));
        if (!preg_match('/^\d+$/', $container) || (int)$container < 100 || (int)$container > 50000) {
            $this->addFlash('error', sprintf('Capacité du bidon : nombre entier de 100 à 50 000 ml (« %s »).', $container));

            return $this->redirectToRoute('dosage', ['_fragment' => 'dosage-programmation']);
        }
        $this->repository->fill($id, (int)$container);
        $this->notify(sprintf('%s : bidon rempli (%s ml).', $pump['name'], number_format((int)$container, 0, ',', ' ')));

        return $this->redirectToRoute('dosage', ['_fragment' => 'dosage-programmation']);
    }

    #[Route('/{id}/dose', name: 'dosage_dose', requirements: ['id' => '[1-3]'], methods: ['POST'])]
    public function dose(int $id, Request $request): Response
    {
        $ml = (float)str_replace(',', '.', (string)$request->request->get('ml'));

        return $this->act(fn() => sprintf('Dose manuelle : %s ml versés en %s s.', Dosing::ml($ml), Dosing::ml($this->dosing->dose($id, $ml, 'manuel'))), 'dosage-programmation');
    }

    /** Amorçage, marche de calibrage ou vérification (dans l'éprouvette, hors volumes versés). */
    #[Route('/{id}/marche', name: 'dosage_run', requirements: ['id' => '[1-3]'], methods: ['POST'])]
    public function run(int $id, Request $request): Response
    {
        $kind = (string)$request->request->get('kind');
        if (!in_array($kind, ['amorcage', 'calibrage', 'verification'], true)) {
            throw $this->createNotFoundException();
        }
        $pump = $this->repository->find($id) ?? throw $this->createNotFoundException();
        $seconds = $kind === 'verification'
            ? (Dosing::secondsFor($pump, Dosing::CHECK_ML) ?? 0.0)
            : (float)str_replace(',', '.', (string)$request->request->get('seconds'));
        $messages = [
            'amorcage' => 'Amorçage : la pompe a tourné %s s.',
            'calibrage' => 'Marche de calibrage terminée (%s s) : mesure le volume dans l\'éprouvette et saisis-le.',
            'verification' => 'Vérification : la pompe a tourné %s s, l\'éprouvette doit contenir 50 ml.',
        ];
        $response = $this->act(function () use ($id, $seconds, $kind, $messages) {
            $this->dosing->run($id, $seconds, $kind);

            return sprintf($messages[$kind], Dosing::ml($seconds));
        }, 'dosage-calibrage');

        return $kind === 'calibrage'
            ? $this->redirectToRoute('dosage', ['pompe' => $id, 'duree' => $seconds, '_fragment' => 'dosage-calibrage'])
            : $response;
    }

    /**
     * Calibrage Start / Stop (AJAX) : Start fait tourner la pompe, la page confirme chaque seconde, Stop quand
     * l'éprouvette atteint le volume choisi (50 ou 100 ml) ⇒ débit enregistré.
     */
    #[Route('/{id}/calibrage/{step}', name: 'dosage_calib_step', requirements: ['id' => '[1-3]', 'step' => 'start|keep|stop'], methods: ['POST'])]
    public function calibrationStep(int $id, string $step, Request $request): \Symfony\Component\HttpFoundation\JsonResponse
    {
        try {
            $result = $this->dosing->calibrationStep($id, $step, $request->request->getInt('ml', 50));
            if (isset($result['flow'])) {
                $this->notify(sprintf('Calibrage enregistré : %d ml en %s s, soit %s ml/min. Lance la vérification sur 50 ml.',
                    $request->request->getInt('ml', 50), Dosing::ml($result['seconds']), Dosing::ml($result['flow'] * 60)));
            }

            return $this->json($result);
        } catch (DosingException | GpioException $e) {
            if ($step === 'keep') { // relais injoignable pendant la marche : arrêt (le watchdog coupe de toute façon)
                try {
                    $this->dosing->calibrationStep($id, 'stop', 0);
                } catch (\Throwable) {
                }
            }

            return $this->json(['running' => false, 'error' => $e->getMessage()], 409);
        }
    }

    #[Route('/{id}/calibrage', name: 'dosage_calibrate', requirements: ['id' => '[1-3]'], methods: ['POST'])]
    public function calibrate(int $id, Request $request): Response
    {
        $seconds = (float)str_replace(',', '.', (string)$request->request->get('seconds'));
        $ml = (float)str_replace(',', '.', (string)$request->request->get('ml'));

        return $this->act(function () use ($id, $seconds, $ml) {
            $flow = $this->dosing->calibrate($id, $seconds, $ml);

            return sprintf('Calibrage enregistré : %s ml/min ; 50 ml = %s s. Lance la vérification sur 50 ml.', Dosing::ml($flow * 60), Dosing::ml(Dosing::CHECK_ML / $flow));
        }, 'dosage-calibrage');
    }

    /** @param callable(): string $action */
    private function act(callable $action, string $tab): Response
    {
        try {
            $this->notify($action());
        } catch (DosingException | GpioException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('dosage', ['_fragment' => $tab]);
    }

    private function notify(string $message): void
    {
        $this->addFlash('success', $message);
        $this->logs->log('Pompes doseuses - ' . $message);
    }
}
