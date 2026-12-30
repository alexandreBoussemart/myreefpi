<?php

namespace App\Mail;

use App\Domain\AlertLevels;
use App\Domain\Equipment as E;
use App\Gpio\GpioClient;
use App\Repository\LogRepository;
use App\Repository\StateRepository;
use App\Service\StartupHold;

/**
 * Une seule notification par mise en route : « tout est en route » dès que le service GPIO répond et que chaque tâche est
 * repassée, ou la liste de ce qui ne marche pas quand le délai est écoulé (StartupHold). Les vrais dangers (fuite,
 * débordement, eau trop chaude) partent tout de suite.
 */
final class StartupReport
{
    /** états envoyés sans attendre : état => valeurs */
    private const DANGERS = [
        E::FUITE => ['state_1'],
        E::REFUGE_TROP_PLEIN => ['state_1', 'state_5'],
        E::CHAUFFAGE => ['state_1'],
        E::TEMPERATURE => ['state_6'],
        E::OSMOLATEUR => ['state_1', 'state_8'],
    ];

    public function __construct(
        private readonly StartupHold $hold,
        private readonly StateRepository $states,
        private readonly GpioClient $gpio,
        private readonly LogRepository $logs,
        private readonly Notifier $notifier,
        private readonly PushNotifier $push,
    ) {
    }

    /** @param array<string, mixed> $state */
    public static function isDanger(array $state): bool
    {
        return $state['error'] && in_array($state['value'], self::DANGERS[$state['path']] ?? [], true);
    }

    /** Panne de service (GPIO, script), et non un problème de l'aquarium. */
    public static function isServiceFailure(string $message): bool
    {
        return preg_match('/ERREUR GPIO|^Cron .* - ERREUR/u', $message) === 1;
    }

    /**
     * Mise en route en cours ? Une erreur GPIO nouvelle en ouvre une : le service redémarre peut-être.
     * @param list<array<string, mixed>> $pending états à notifier
     */
    public function holding(array $pending): bool
    {
        if ($this->hold->active()) {
            return true;
        }
        foreach ($pending as $state) {
            if ($state['error'] && str_contains((string)$state['message'], 'ERREUR GPIO')) {
                $this->hold->gpioLost();

                return true;
            }
        }

        return false;
    }

    /** Termine la mise en route si tout tourne ou si le délai est écoulé. @return string|null message envoyé */
    public function finish(): ?string
    {
        $hold = $this->hold->get();
        if ($hold === null) {
            return null;
        }
        $expired = $this->hold->expired($hold);
        $waiting = $this->hold->waiting($hold, array_keys(E::CONTROLES));
        if (!$expired && ($waiting !== [] || !$this->hold->restartChecked($hold))) {
            return null;
        }
        $errors = $this->states->activeErrorStates();
        $failures = array_values(array_filter($errors, fn(array $s) => self::isServiceFailure((string)$s['message']) && !str_starts_with((string)$s['path'], 'controle')));
        $gpioDown = !$this->gpio->ping();
        if (!$expired && ($gpioDown || $failures !== [])) {
            return null;
        }

        $this->hold->end();
        foreach ($waiting as $controle) {
            $this->states->set($controle, 'state_2', true, E::CONTROLES[$controle]); // sinon le contrôle des crons le signalerait à son tour
        }
        foreach (array_diff(array_keys(E::CONTROLES), $waiting) as $controle) {
            $this->states->set($controle, 'state_1', false, "Cron contrôle {$controle} - OK");
        }
        $errors = $this->states->activeErrorStates();
        foreach ($this->states->pendingNotifications() as $state) {
            if (!$state['error']) {
                $this->states->markNotified($state); // revenus à la normale
            }
        }

        $ready = $waiting === [] && $failures === [] && !$gpioDown;
        $alerts = array_map(fn(array $s) => trim((string)$s['message'], ' .'), $errors);
        if ($gpioDown) {
            array_unshift($alerts, 'service GPIO injoignable (capteurs et prises non pilotés)');
        }
        $alerts = array_values(array_unique([...$alerts, ...$hold['notes']]));
        $restart = $hold['message'];
        if ($ready && $restart === null && $alerts === []) {
            $this->logs->log('Mise en route terminée : tout fonctionne'); // planificateur relancé ou coupure brève du service GPIO

            return null;
        }
        $title = match (true) {
            !$ready => 'MyReefPi : mise en route incomplète',
            $restart !== null => 'MyReefPi est en route',
            default => 'MyReefPi : alertes en cours',
        };
        $message = ($restart ?? 'Services redémarrés.') . ($ready ? ' Tout est en route.' : ' Tout ne fonctionne pas.')
            . ($alerts !== [] ? ' ' . ($ready ? 'Alertes en cours' : 'À vérifier') . ' : ' . implode(' ; ', $alerts) . '.' : '');
        $this->logs->log($title . ' - ' . $message);
        $mailed = $this->notifier->trySend($title, '<p>' . htmlspecialchars($message) . '</p>');
        $sources = array_map(fn(array $s) => AlertLevels::sourceForPath((string)$s['path']), $errors);
        $pushed = $this->push->notify($this->push->mostCritical(['redemarrage', ...$sources, ...($gpioDown ? ['osmolateur'] : [])]), $title, $message, $ready && $alerts === []);
        if ($mailed || $pushed || !($this->notifier->failed() || $this->push->failed())) {
            foreach ($errors as $state) {
                $this->states->markNotified($state); // cités dans le message (rien n'est parti : ils restent à notifier)
            }
        }

        return $message;
    }
}
