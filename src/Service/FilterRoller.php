<?php

namespace App\Service;

use App\Repository\ConfigRepository;
use App\Repository\FilterRollRepository;
use App\Repository\LogRepository;

/**
 * Filtre à rouleau : avance du papier (moteur 12 V, relais « moteur_filtre_rouleau ») et historique des avances.
 * Utilisé par le cron app:cron:filtre-rouleau et par la page Filtre à rouleau (avance manuelle, calibrage Start / Stop).
 * Calibrage : Start allume le moteur, la page le confirme chaque seconde (watchdog de 3 s du service GPIO : page fermée
 * ⇒ moteur coupé), Stop le coupe et rend la durée ; l'utilisateur mesure le papier sorti ⇒ vitesse en cm/s.
 */
class FilterRoller
{
    public const MOTOR = 'moteur_filtre_rouleau';
    public const DURATION = 'temps_moteur_filtre_rouleau';
    /** niveau haut sans interruption pendant ce délai (s) avant une avance */
    public const DELAY = 'delai_niveau_filtre_rouleau';

    /** durée maximale d'un calibrage (s) ; confirmation manquée au-delà de LOST_SECONDS ⇒ calibrage à refaire */
    public const MAX_CALIBRATION_SECONDS = 60.0;
    /** marche manuelle (boutons Start / Stop sous le modèle 3D) : même mécanisme, durée maximale */
    public const MAX_MANUAL_SECONDS = 120.0;
    public const LOST_SECONDS = 2.5;

    private readonly TimedRelay $timed;

    public function __construct(
        private readonly Relay $relay,
        private readonly ConfigRepository $config,
        private readonly LogRepository $logs,
        private readonly FilterRollRepository $roll,
        ?\Closure $sleep = null,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%kernel.project_dir%/var/state/filtre-calibrage.json')]
        private readonly string $calibrationFile = '',
    ) {
        $this->timed = new TimedRelay($relay, $sleep);
    }

    /** Délai de niveau haut continu avant une avance (secondes, borné). */
    public function delay(): int
    {
        return $this->config->getBounded(self::DELAY);
    }

    /** Durée d'une avance (secondes au dixième, bornée : ConfigRepository::BOUNDS ; réglée par le calibrage). */
    public function duration(): float
    {
        return $this->config->getBoundedFloat(self::DURATION);
    }

    /** « 4,2 » / « 5 » */
    public static function seconds(float $seconds): string
    {
        return rtrim(rtrim(number_format($seconds, 1, ',', ''), '0'), ',');
    }

    /**
     * Fait tourner le moteur $seconds secondes : commande renouvelée toutes les 0,5 s (watchdog de 3 s du service GPIO),
     * moteur coupé quoi qu'il arrive. $step : n° de l'avance automatique (null = manuelle), gardé dans l'historique.
     * @throws \App\Gpio\GpioException
     */
    public function advance(?float $seconds = null, ?int $step = null): float
    {
        $seconds ??= $this->duration();
        $this->timed->run(self::MOTOR, $seconds);
        $this->roll->addAdvance($seconds, $step); // historique et compteur du rouleau, indépendants du journal

        return $seconds;
    }

    /** Avance demandée depuis la page (journalisée). */
    public function advanceManually(): float
    {
        $seconds = $this->advance();
        $this->logs->log(sprintf('Filtre à rouleau - avance manuelle du papier (%s s)', self::seconds($seconds)));

        return $seconds;
    }

    /** @return list<array{created_at: string, step: ?int, seconds: float}> dernières avances (table filter_advance) */
    public function history(int $limit = 10): array
    {
        return $this->roll->advances($limit);
    }

    public function countSince(\DateTimeInterface $since): int
    {
        return $this->roll->countAdvancesSince($since);
    }

    /** Calibrage en cours (moteur allumé par Start, confirmé récemment) : le cron n'avance pas le papier. */
    public function calibrating(?float $now = null): bool
    {
        $c = $this->calibration();

        return $c !== null && ($now ?? microtime(true)) - $c['last'] < self::LOST_SECONDS;
    }

    /** @throws \App\Gpio\GpioException */
    public function calibrationStart(?float $now = null, bool $manual = false): void
    {
        $now ??= microtime(true);
        $this->writeCalibration(['started' => $now, 'last' => $now, 'manual' => $manual]);
        $this->relay->on(self::MOTOR);
    }

    /**
     * Confirmation de la page (chaque seconde) : moteur maintenu jusqu'à MAX_CALIBRATION_SECONDS, puis arrêté.
     * @return array{running: bool, seconds: float, error: ?string}
     */
    public function calibrationKeep(?float $now = null): array
    {
        $now ??= microtime(true);
        $c = $this->calibration();
        if ($c === null) {
            return ['running' => false, 'seconds' => 0.0, 'error' => 'Aucun calibrage en cours.'];
        }
        if ($now - $c['started'] >= self::maxSeconds($c['manual']) || $now - $c['last'] >= self::LOST_SECONDS) {
            return ['running' => false] + $this->calibrationStop($now);
        }
        $this->relay->on(self::MOTOR);
        $this->writeCalibration(['last' => $now] + $c);

        return ['running' => true, 'seconds' => round($now - $c['started'], 1), 'error' => null];
    }

    /**
     * Stop : moteur coupé, durée de marche rendue (papier compté sur le rouleau). Confirmation perdue (page fermée,
     * réseau) : le watchdog a coupé le moteur à une heure inconnue ⇒ erreur, calibrage à refaire.
     * @return array{seconds: float, error: ?string}
     */
    public function calibrationStop(?float $now = null): array
    {
        $now ??= microtime(true);
        $this->relay->tryOff(self::MOTOR);
        $c = $this->calibration();
        @unlink($this->calibrationFile);
        if ($c === null) {
            return ['seconds' => 0.0, 'error' => 'Aucun calibrage en cours.'];
        }
        $lost = $now - $c['last'] >= self::LOST_SECONDS;
        $end = $lost ? min($now, $c['last'] + 3.0) : min($now, $c['started'] + self::maxSeconds($c['manual'])); // watchdog : 3 s après la dernière confirmation
        $seconds = round(max(0.0, $end - $c['started']), 1);
        $this->roll->addSeconds($seconds);
        if ($c['manual']) {
            $this->logs->log(sprintf('Filtre à rouleau - marche manuelle : moteur %s s%s', number_format($seconds, 1, ',', ''), $lost ? ' (connexion perdue, coupé par sécurité)' : ''));

            return ['seconds' => $seconds, 'error' => $lost ? 'Moteur coupé par sécurité (page fermée ou connexion perdue).' : null];
        }
        if ($lost) {
            $this->logs->log(sprintf('Filtre à rouleau - calibrage interrompu (connexion perdue, environ %s s)', number_format($seconds, 1, ',', '')));

            return ['seconds' => $seconds, 'error' => 'Calibrage interrompu (page fermée ou connexion perdue) : le moteur a été coupé par sécurité, recommencer.'];
        }
        $this->logs->log(sprintf('Filtre à rouleau - calibrage : moteur %s s', number_format($seconds, 1, ',', '')));

        return ['seconds' => $seconds, 'error' => null];
    }

    private static function maxSeconds(bool $manual): float
    {
        return $manual ? self::MAX_MANUAL_SECONDS : self::MAX_CALIBRATION_SECONDS;
    }

    /** @return array{started: float, last: float, manual: bool}|null */
    private function calibration(): ?array
    {
        if ($this->calibrationFile === '' || !is_file($this->calibrationFile)) {
            return null;
        }
        $data = json_decode((string)@file_get_contents($this->calibrationFile), true);

        return is_array($data) && isset($data['started'], $data['last'])
            ? ['started' => (float)$data['started'], 'last' => (float)$data['last'], 'manual' => !empty($data['manual'])]
            : null;
    }

    /** @param array{started: float, last: float, manual: bool} $data */
    private function writeCalibration(array $data): void
    {
        if ($this->calibrationFile === '') {
            throw new \RuntimeException('Fichier de calibrage non configuré.');
        }
        if (!is_dir(dirname($this->calibrationFile))) {
            @mkdir(dirname($this->calibrationFile), 0775, true);
        }
        file_put_contents($this->calibrationFile, json_encode($data));
    }
}
