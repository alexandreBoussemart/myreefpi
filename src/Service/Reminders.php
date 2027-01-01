<?php

namespace App\Service;

use App\Domain\Equipment;
use App\Mail\MailMessage;
use App\Mail\Notifier;
use App\Mail\PushNotifier;
use App\Repository\ConfigRepository;
use App\Repository\LogRepository;
use App\Repository\MeasureRepository as M;
use App\Repository\StateRepository;

/**
 * Rappels d'entretien : changement d'eau, nettoyages, analyses.
 * Délai (en jours) configurable dans core_config_value (check_*).
 */
final class Reminders
{
    /** clé => [table, type de paramètre, clé de config, libellé, message, sujet du mail, classe de la barre] */
    public const CHECKS = [
        'ca' => [M::WATER_PARAMS, 'ca', 'check_analyse_eau', 'Test Ca', 'Pas de mesure du Ca depuis %d jours !', 'Rappel - faire une mesure du Ca', 'progress-bar-warning'],
        'mg' => [M::WATER_PARAMS, 'mg', 'check_analyse_eau', 'Test Mg', 'Pas de mesure du Mg depuis %d jours !', 'Rappel - faire une mesure du Mg', 'progress-bar-warning'],
        'kh' => [M::WATER_PARAMS, 'kh', 'check_analyse_eau', 'Test Kh', 'Pas de mesure du Kh depuis %d jours !', 'Rappel - faire une mesure du Kh', 'progress-bar-warning'],
        'potassium' => [M::WATER_PARAMS, 'potassium', 'check_analyse_eau', 'Test Potassium', 'Pas de mesure du Potassium depuis %d jours !', 'Rappel - faire une mesure du Potassium', 'progress-bar-warning'],
        'densite' => [M::WATER_PARAMS, 'densite', 'check_analyse_eau', 'Test densité', 'Pas de mesure de la densité depuis %d jours !', 'Rappel - faire une mesure de la densité', 'progress-bar-warning'],
        'nitrate' => [M::WATER_PARAMS, 'nitrate', 'check_analyse_eau', 'Test nitrate', 'Pas de mesure de nitrate depuis %d jours !', 'Rappel - faire une mesure de Nitrate', 'progress-bar-warning'],
        'phosphate' => [M::WATER_PARAMS, 'phosphate', 'check_analyse_eau', 'Test phosphate', 'Pas de mesure de phosphate depuis %d jours !', 'Rappel - faire une mesure de Phosphate', 'progress-bar-warning'],
        'changement_eau' => [M::WATER_CHANGES, null, 'check_changement_eau', "Changement d'eau", "Pas de changement d'eau depuis %d jours !", "Rappel - faire un changement d'eau", ''],
        'refuge' => ['data_clean_refuge', null, 'check_clean_refuge', 'Nettoyage refuge', "Le refuge n'a pas été nettoyé depuis %d jours !", 'Rappel - nettoyer le refuge', 'progress-bar-success'],
        'ecumeur' => ['data_clean_ecumeur', null, 'check_clean_ecumeur', 'Nettoyage écumeur', "L'écumeur n'a pas été nettoyé depuis %d jours !", "Rappel - nettoyer l'écumeur", 'progress-bar-success'],
        'pompes' => ['data_clean_pompes', null, 'check_clean_pompes', 'Nettoyage pompes', "Les pompes n'ont pas été nettoyées depuis %d jours !", 'Rappel - nettoyer les pompes', 'progress-bar-success'],
    ];

    /** titre du mail de chaque rappel en retard */
    private const MAIL_TITLES = [
        'ca' => 'Mesure du calcium à faire',
        'mg' => 'Mesure du magnésium à faire',
        'kh' => 'Mesure du KH à faire',
        'potassium' => 'Mesure du potassium à faire',
        'densite' => 'Mesure de la densité à faire',
        'nitrate' => 'Mesure des nitrates à faire',
        'phosphate' => 'Mesure des phosphates à faire',
        'changement_eau' => 'Changement d’eau à faire',
        'refuge' => 'Nettoyage du refuge à faire',
        'ecumeur' => 'Nettoyage de l’écumeur à faire',
        'pompes' => 'Nettoyage des pompes à faire',
    ];

    /** clé de config affichée sur la page Configuration => clé de CHECKS de référence */
    private const CONFIG_TO_CHECK = [
        'check_changement_eau' => 'changement_eau',
        'check_clean_refuge' => 'refuge',
        'check_clean_ecumeur' => 'ecumeur',
        'check_clean_pompes' => 'pompes',
        'check_analyse_eau' => 'ca',
    ];

    public function __construct(
        private readonly M $measures,
        private readonly ConfigRepository $config,
        private readonly LogRepository $logs,
        private readonly Notifier $notifier,
        private readonly StateRepository $states,
        private readonly PushNotifier $push,
    ) {
    }

    /** Tâches à faire signalées par les capteurs : état => message (tant que l'état est actif). */
    public const STATE_TASKS = [
        Equipment::CUVE_OSMOSE => ['state_1' => "Remplir la cuve d'eau osmosée (niveau bas) !"],
        Equipment::FUITE => ['state_1' => 'Fuite détectée : vérifier autour de l\'aquarium et de la décante !'],
        Equipment::REFUGE_TROP_PLEIN => [
            'state_1' => "Refuge sur le point de déborder (pompe coupée) : vérifier l'écoulement du refuge !",
            'state_5' => "Déboucher l'écoulement du refuge puis rallumer sa pompe (prise n° 4) !",
        ],
        Equipment::DISQUE => ['state_1' => 'Libérer de la place sur la carte SD du Pi (espace disque presque plein) !'],
        Equipment::BIDONS => ['state_1' => 'Remplir le bidon Balling bientôt vide (voir Pompes doseuses) !'],
        Equipment::ROULEAU => ['state_1' => 'Prévoir un rouleau de papier neuf pour le filtre à rouleau (bientôt fini) !'],
        Equipment::SANTE_PI => [
            'state_1' => "Remplacer l'alimentation du Raspberry Pi : sous-tension détectée (alimentation officielle 5,1 V 3 A conseillée) !",
            'state_3' => 'Raspberry Pi en surchauffe : aérer le boîtier ou ajouter un radiateur / ventilateur !',
        ],
        Equipment::FILTRE_ROULEAU => ['state_1' => 'Vérifier le filtre à rouleau : niveau toujours haut après plusieurs avances (rouleau vide ou bloqué) !'],
    ];

    /**
     * To Do list : tâches signalées par les capteurs puis entretiens en retard.
     * @return array<string, string>
     */
    public function todo(): array
    {
        $tasks = [];
        foreach (self::STATE_TASKS as $path => $messages) {
            $state = $this->states->find($path);
            if ($state !== null && isset($messages[$state['value']])) {
                $tasks[$path] = $messages[$state['value']];
            }
        }

        return $tasks + $this->allOverdue();
    }

    /** Message si l'entretien est en retard, null sinon. */
    public function overdue(string $key): ?string
    {
        [$table, $type, $configKey, , $message] = self::CHECKS[$key];
        $since = new \DateTimeImmutable('-' . $this->config->getInt($configKey) . ' days');
        if ($this->measures->countSince($table, $since, $type) > 0) {
            return null;
        }

        return sprintf($message, Dates::daysBetween($this->measures->lastDate($table, $type)));
    }

    /** @return array<string, string> clé => message, uniquement les rappels en retard */
    public function allOverdue(): array
    {
        $result = [];
        foreach (array_keys(self::CHECKS) as $key) {
            if ($message = $this->overdue($key)) {
                $result[$key] = $message;
            }
        }

        return $result;
    }

    /**
     * Envoie un mail (et un log) par rappel en retard.
     * @return array<string, string>
     */
    public function notifyOverdue(): array
    {
        $overdue = $this->allOverdue();
        foreach ($overdue as $key => $message) {
            $this->notifier->send($this->mail($key));
            $this->push->notify('rappels', self::CHECKS[$key][5], $message);
            $this->logs->log($message);
        }

        return $overdue;
    }

    /** Mail d'un entretien en retard. */
    private function mail(string $key): MailMessage
    {
        [$table, $type, $configKey] = self::CHECKS[$key];
        $last = $this->measures->lastDate($table, $type);
        $days = Dates::daysBetween($last);
        $title = self::MAIL_TITLES[$key];
        $measure = $table === M::WATER_PARAMS;

        return new MailMessage(
            MailMessage::A_FAIRE, 'taches', $measure ? 'Analyse d’eau' : 'Entretien', $title, $title,
            $last === null ? 'Il n’a encore jamais été enregistré.' : sprintf('La dernière fois, c’était il y a %d jour%s.', $days, $days > 1 ? 's' : ''),
            rows: ($last === null ? [] : ['Dernière fois' => $last->format('d/m/Y')]) + ['Prévu tous les' => $this->config->getInt($configKey) . ' jours'],
            button: $measure ? 'Enregistrer la mesure' : 'Enregistrer l’entretien', path: $measure ? '/analyse' : '/',
        );
    }

    /**
     * Barres de progression du dashboard.
     * @return list<array<string, mixed>>
     */
    public function progress(): array
    {
        $rows = [];
        foreach (self::CHECKS as [$table, $type, $configKey, $label, , , $barClass]) {
            $now = Dates::daysBetween($this->measures->lastDate($table, $type));
            $max = max(1, $this->config->getInt($configKey));
            $rows[] = [
                'label' => $label,
                'days' => $now,
                'max' => $max,
                'remaining' => max(0, $max - $now),
                'percent' => $now >= $max ? 100 : (int)ceil($now * 100 / $max),
                'class' => $barClass,
            ];
        }

        return $rows;
    }

    /**
     * Échéances d'entretien pour le calendrier de l'accueil (WeekCalendar) : dernière fois faite et date prévue
     * (dernière fois + délai réglé ; jamais faite ⇒ aujourd'hui).
     * @return list<array{key: string, label: string, short: string, kind: string, last: ?string, due: string}>
     */
    public function schedule(?\DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new \DateTimeImmutable())->setTime(0, 0);
        $rows = [];
        foreach (self::CHECKS as $key => [$table, $type, $configKey, $label]) {
            $last = $this->measures->lastDate($table, $type)?->setTime(0, 0);
            $max = max(1, $this->config->getInt($configKey));
            $rows[] = [
                'key' => $key,
                'label' => $label,
                'short' => $table === M::WATER_PARAMS ? substr($label, strlen('Test ')) : $label,
                'kind' => $table === M::WATER_PARAMS ? 'test' : ($key === 'changement_eau' ? 'eau' : 'nettoyage'),
                'last' => $last?->format('Y-m-d'),
                'due' => ($last ? $last->modify("+$max days") : $today)->format('Y-m-d'),
            ];
        }

        return $rows;
    }

    /**
     * Encart affiché sous un délai de la page Configuration.
     * @return array{class: string, text: string}|null
     */
    public function nextAlert(string $configKey): ?array
    {
        $key = self::CONFIG_TO_CHECK[$configKey] ?? null;
        if ($key === null) {
            return null;
        }
        if ($configKey === 'check_analyse_eau') {
            [$table, $type] = [M::WATER_PARAMS, null];
            $overdue = $this->overdue($key) ? sprintf("Pas d'analyse d'eau depuis %d jours !", Dates::daysBetween($this->measures->lastDate($table))) : null;
        } else {
            [$table, $type] = self::CHECKS[$key];
            $overdue = $this->overdue($key);
        }
        if ($overdue) {
            return ['class' => 'alert alert-danger', 'text' => $overdue];
        }

        $left = $this->config->getInt($configKey) - Dates::daysBetween($this->measures->lastDate($table, $type));
        $when = match (true) {
            $left <= 0 => "aujourd'hui",
            $left === 1 => 'dans 1 jour',
            default => "dans {$left} jours",
        };

        return ['class' => $left <= 2 ? 'alert alert-warning' : 'alert alert-info', 'text' => 'Prochaine alerte ' . $when];
    }
}
