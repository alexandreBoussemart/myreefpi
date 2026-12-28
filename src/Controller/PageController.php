<?php

namespace App\Controller;

use App\Domain\Connectors;
use App\Domain\GpioWiring;
use App\Repository\ActivityRepository;
use App\Repository\LogRepository;
use App\Repository\MeasureRepository;
use App\Repository\StateRepository;
use App\Service\Charts;
use App\Service\Urgency;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Pages de consultation : logs, monitoring, câblage (GPIO et prises). */
final class PageController extends AbstractController
{
    #[Route('/logs', name: 'logs', methods: ['GET'])]
    public function logs(LogRepository $logs, MeasureRepository $measures): Response
    {
        return $this->render('logs/index.html.twig', [
            'logs' => $logs->latest(),
            'mails' => $logs->latestMails(),
            'changes' => $measures->waterChanges(),
            'total_litres' => $measures->totalWaterChanged(),
        ]);
    }

    #[Route('/monitoring', name: 'monitoring', methods: ['GET'])]
    public function monitoring(Charts $charts, StateRepository $states, ActivityRepository $activity, \App\Service\PiHealth $health): Response
    {
        $total = (float)@disk_total_space($this->getParameter('kernel.project_dir'));
        $free = (float)@disk_free_space($this->getParameter('kernel.project_dir'));
        $used = $total - $free;

        return $this->render('monitoring/index.html.twig', [
            'chart' => $charts->cpuTemperature(),
            'controles' => $states->controles(),
            'activity' => $activity->all(),
            'health' => $health->read(),
            'health_state' => $states->find(\App\Domain\Equipment::SANTE_PI),
            'hot' => \App\Service\PiHealth::HOT_CELSIUS,
            'disk' => [
                'used' => round($used / 1e9, 2),
                'total' => round($total / 1e9, 2),
                'percent' => $total > 0 ? (int)ceil($used * 100 / $total) : 0,
            ],
        ]);
    }

    /** Alimentation du Pi en direct (encart de la page Monitoring, relu chaque seconde) : alarme de sous-tension du moment + baisses comptées par le cron. */
    #[Route('/monitoring/alimentation', name: 'monitoring_power', methods: ['GET'])]
    public function monitoringPower(\App\Service\PiHealth $health, Request $request): \Symfony\Component\HttpFoundation\JsonResponse
    {
        $h = $health->read();
        $now = time();
        $data = \App\Service\PowerEvents::load($this->getParameter('kernel.project_dir') . '/var/state/sante-pi.json');
        $stats = \App\Service\PowerEvents::stats($data, $now);

        return $this->json([
            // ?history=1 (ouverture de la page, puis chaque minute) : frises des 5 dernières minutes et de la dernière heure
            'history' => $request->query->getBoolean('history') ? \App\Service\PowerEvents::history($data, $now) : null,
            'available' => $h['available'],
            'now' => $h['undervoltage_now'],
            'cpu' => $h['cpu'],
            'hour' => $stats['hour'],
            'boot' => $stats['boot'],
            'last' => $stats['last'] === null ? null : ($now - $stats['last'] < 86400 ? date('H:i:s', $stats['last']) : date('d/m/Y H:i', $stats['last'])),
            'ago' => $stats['last'] === null ? null : $now - $stats['last'],
        ]);
    }

    #[Route('/cablage-gpio', name: 'gpio_legacy', methods: ['GET'])]
    public function gpioLegacy(): Response
    {
        return $this->redirectToRoute('cablage', [], Response::HTTP_MOVED_PERMANENTLY);
    }

    /** Câblage : onglets « Câblage GPIO » (connecteur du Pi), « Câblage prises » (2 rallonges de 5 prises) et « Câblage relais » (modules 1 relais), « Connecteurs » (GX-12 du boîtier). */
    #[Route('/cablage', name: 'cablage', methods: ['GET'])]
    public function cablage(#[Autowire('%kernel.project_dir%')] string $projectDir): Response
    {
        $config = json_decode((string)file_get_contents($projectDir . '/config/gpio.json'), true, flags: JSON_THROW_ON_ERROR);
        $connectors = Connectors::all($config);

        return $this->render('cablage/index.html.twig', [
            'sockets' => GpioWiring::sockets($config['relays']),
            'dc12v' => GpioWiring::sockets($config['relays'], true),
            'strips' => GpioWiring::strips($config['relays']),
            'rows' => GpioWiring::rows(),
            'type_labels' => GpioWiring::TYPE_LABELS,
            'connectors' => $connectors,
            'kinds' => Connectors::KINDS,
        ]);
    }

    /** LED d'urgence virtuelle et fonctions désactivées : état relu par la barre du haut toutes les 10 s. */
    #[Route('/urgence', name: 'urgency', methods: ['GET'])]
    public function urgency(Urgency $urgency, \App\Service\DisabledFeatures $disabled): Response
    {
        return $this->json($urgency->status() + ['disabled' => $disabled->all()]);
    }

    /** Web app installable (iPhone : Safari › Partager › Sur l'écran d'accueil). Public : Safari le lit sans la session. */
    #[Route('/manifest.webmanifest', name: 'web_manifest', methods: ['GET'])]
    public function manifest(Request $request, Packages $assets): Response
    {
        $base = $request->getBasePath() . '/';
        $icon = fn(string $file, string $size, string $purpose = 'any') => ['src' => $assets->getUrl('build/img/app/' . $file), 'sizes' => $size, 'type' => 'image/png', 'purpose' => $purpose];

        return new JsonResponse([
            'name' => 'MyReefPi · Aquarium',
            'short_name' => 'MyReefPi',
            'description' => "Supervision et pilotage de l'aquarium récifal",
            'lang' => 'fr',
            'start_url' => $this->generateUrl('dashboard'),
            'scope' => $base,
            'display' => 'standalone',
            'orientation' => 'portrait-primary',
            'background_color' => '#031D33',
            'theme_color' => '#0B5C80',
            'icons' => [$icon('icon-192.png', '192x192'), $icon('icon-512.png', '512x512'), $icon('icon-maskable-512.png', '512x512', 'maskable')],
        ], Response::HTTP_OK, ['Content-Type' => 'application/manifest+json']);
    }
}
