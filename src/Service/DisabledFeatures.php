<?php

namespace App\Service;

use App\Repository\StatusRepository;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Fonctions désactivées (interrupteurs coupés), listées au survol dans la barre du haut avec un lien vers leur réglage. */
class DisabledFeatures
{
    /** interrupteur => [nom affiché, route, ancre] ; un interrupteur absent d'ici est affiché avec son libellé de Configuration */
    private const FEATURES = [
        'on_off_osmolateur' => ['Osmolateur', 'dashboard', 'actions-rapides'],
        'on_off_ecumeur' => ['Écumeur', 'dashboard', 'actions-rapides'],
        'dosage' => ['Pompes doseuses (dosage automatique)', 'dosage', ''],
        'nourrissage' => ['Nourrisseurs automatiques', 'nourrissage', ''],
        'filtre_rouleau' => ['Filtre à rouleau (avance automatique)', 'filtre_rouleau', ''],
        'refuge_eclairage' => ['Éclairage automatique du refuge', 'configuration', 'reglages'],
        'mail' => ["Mails d'alerte", 'configuration', 'interrupteurs'],
    ];

    /** interrupteurs dont l'arrêt est l'état normal */
    private const NORMALLY_OFF = ['force_turn_on_eclairage', 'disable_all_cron'];

    public function __construct(private readonly StatusRepository $status, private readonly UrlGeneratorInterface $urls)
    {
    }

    /** @return list<array{label: string, url: string}> */
    public function all(): array
    {
        $items = [];
        foreach (self::labels($this->status->all()) as [$label, $route, $anchor]) {
            $items[] = ['label' => $label, 'url' => $this->urls->generate($route) . ($anchor !== '' ? '#' . $anchor : '')];
        }

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $statuses lignes de core_config_status
     * @return list<array{string, string, string}> nom, route, ancre : pause générale, puis équipements, puis surveillances
     */
    public static function labels(array $statuses): array
    {
        $rows = array_column($statuses, null, 'name');
        $labels = !empty($rows['disable_all_cron']['value']) ? [['Toutes les tâches automatiques (en pause)', 'configuration', 'interrupteurs']] : [];
        foreach (self::FEATURES as $name => $feature) {
            if (isset($rows[$name]) && !$rows[$name]['value']) {
                $labels[] = $feature;
            }
        }
        foreach (array_diff_key($rows, self::FEATURES, array_flip(self::NORMALLY_OFF)) as $row) {
            if (!$row['value']) {
                $labels[] = [(string)$row['label'], 'configuration', 'interrupteurs'];
            }
        }

        return $labels;
    }
}
