<?php

namespace App\Service;

use App\Domain\Equipment as E;
use App\Repository\FeedingRepository;
use App\Repository\TimerRepository;

/**
 * Nourrissage automatique : deux nourrisseurs à moteur 12 V (FEEDERS : poissons, relais « nourrisseur » ; coraux, relais
 * « nourrisseur_coraux » ; watchdog 3 s). Une portion = durée de marche réglable pour chacun (calibrage). Créneaux heure / jours / portions, versés une seule fois par jour,
 * rattrapés seulement dans les CATCH_UP_MINUTES ; « désactiver aujourd'hui » (accueil) saute les créneaux restants du jour.
 * Mode nourrissage : à chaque repas (programmé ou manuel), les pompes de brassage qui tournent sont coupées pendant
 * « pause_minutes » puis rallumées (cron du nourrissage) ; l'écumeur n'est pas touché. La distribution attend « calm_seconds »
 * (15 s par défaut) après la coupure pour que l'eau se calme (pas d'attente si le brassage était déjà coupé).
 */
class Feeding
{
    public const RELAY = 'nourrisseur';
    public const FISH = 1;
    public const CORAL = 2;
    /** nourrisseurs : numéro (colonne feeder) => clé, relais, libellés, icône */
    public const FEEDERS = [
        self::FISH => ['key' => 'poissons', 'relay' => 'nourrisseur', 'label' => 'Poissons', 'name' => 'Nourrisseur poissons', 'icon' => 'fa-cutlery', 'food' => 'granulés'],
        self::CORAL => ['key' => 'coraux', 'relay' => 'nourrisseur_coraux', 'label' => 'Coraux', 'name' => 'Nourrisseur coraux', 'icon' => 'fa-pagelines', 'food' => 'poudre'],
    ];
    public const MAX_PORTIONS = 10;
    public const MAX_SECONDS = 120.0;
    public const CATCH_UP_MINUTES = 5;
    /** pompes coupées pendant un repas (mode nourrissage) */
    public const PAUSED_RELAYS = ['brassage_1', 'brassage_2'];

    public const MAX_CALM_SECONDS = 60;

    private readonly TimedRelay $timed;
    /** @var \Closure(float): void attente avant de distribuer (eau calme) */
    private readonly \Closure $wait;

    /**
     * @param (\Closure(float): void)|null $sleep pas de la marche chronométrée du moteur (tests)
     * @param (\Closure(float): void)|null $wait attente entre coupure du brassage et distribution (tests)
     */
    public function __construct(
        private readonly FeedingRepository $repository,
        private readonly Relay $relay,
        private readonly TimerRepository $timers,
        ?\Closure $sleep = null,
        ?\Closure $wait = null,
    )
    {
        $this->timed = new TimedRelay($relay, $sleep);
        $this->wait = $wait ?? static fn(float $seconds) => usleep((int)($seconds * 1_000_000));
    }

    /**
     * Mode nourrissage : coupe les pompes de brassage allumées pour « pause_minutes » (prolonge une pause en cours).
     * @return bool true si des pompes viennent d'être coupées (l'eau bouge encore : attendre avant de distribuer)
     * @throws \App\Gpio\GpioException
     */
    public function pauseCirculation(\DateTimeInterface $now): bool
    {
        $minutes = $this->repository->pauseMinutes();
        if ($minutes <= 0) {
            return false;
        }
        $pause = $this->repository->pause();
        $states = $this->relay->states() ?? [];
        $toStop = array_values(array_filter(self::PAUSED_RELAYS, fn(string $r) => !empty($states[$r])));
        foreach ($toStop as $relay) {
            $this->relay->off($relay);
        }
        $relays = array_values(array_unique([...$pause['relays'], ...$toStop]));
        $this->repository->setPause(\DateTimeImmutable::createFromInterface($now)->modify("+$minutes minutes")->format('Y-m-d H:i:s'), $relays);

        return $toStop !== [];
    }

    /**
     * Fin de la pause du brassage : rallume les pompes coupées par le mode nourrissage si l'heure est passée (ou tout de suite).
     * @return bool true si les pompes ont été rallumées
     * @throws \App\Gpio\GpioException
     */
    public function resumeCirculation(\DateTimeInterface $now, bool $force = false): bool
    {
        $pause = $this->repository->pause();
        if ($pause['until'] === null || (!$force && $now->format('Y-m-d H:i:s') < $pause['until'])) {
            return false;
        }
        // pompes tenues coupées par une « Pause brassage » / un changement d'eau en cours : cette pause les rallumera
        $held = [];
        foreach (E::PAUSE_RELAYS as $type => $relays) {
            if ($this->timers->has($type)) {
                $held = [...$held, ...$relays];
            }
        }
        foreach (array_diff($pause['relays'], $held) as $relay) {
            $this->relay->on($relay);
        }
        $this->repository->setPause(null, []);

        return true;
    }

    /**
     * Distribue $portions portions avec le nourrisseur $feeder.
     * @throws \InvalidArgumentException|\App\Gpio\GpioException
     * @return float durée de marche (s)
     */
    public function feed(int $portions, string $kind = 'manuel', ?int $scheduleId = null, int $feeder = self::FISH): float
    {
        if (!isset(self::FEEDERS[$feeder])) {
            throw new \InvalidArgumentException('Nourrisseur inconnu.');
        }
        $seconds = $portions * $this->repository->portionSeconds($feeder);
        if ($portions < 1 || $portions > self::MAX_PORTIONS || $seconds > self::MAX_SECONDS) {
            throw new \InvalidArgumentException(sprintf('De 1 à %d portions, %d s de marche au maximum.', self::MAX_PORTIONS, self::MAX_SECONDS));
        }
        // mode nourrissage : brassage coupé, puis quelques secondes pour que l'eau se calme avant de distribuer
        if ($kind !== 'test' && $this->pauseCirculation(new \DateTimeImmutable())) {
            $calm = min(self::MAX_CALM_SECONDS, max(0, $this->repository->calmSeconds()));
            if ($calm > 0) {
                ($this->wait)((float)$calm);
            }
        }
        try {
            $this->timed->run(self::FEEDERS[$feeder]['relay'], $seconds);
        } catch (\Throwable $e) {
            $this->repository->log($kind, $portions, 0, false, 'Erreur : ' . $e->getMessage(), $scheduleId, $feeder);
            throw $e;
        }
        $this->repository->log($kind, $portions, $seconds, true, sprintf('%d portion%s en %s s', $portions, $portions > 1 ? 's' : '', Dosing::ml($seconds)), $scheduleId, $feeder);

        return $seconds;
    }

    public function isSkippedOn(\DateTimeInterface $day): bool
    {
        return $this->repository->skipDate() === $day->format('Y-m-d');
    }

    /**
     * Créneaux à traiter maintenant (des deux nourrisseurs) : jour coché, heure passée depuis moins de CATCH_UP_MINUTES,
     * pas encore traité aujourd'hui.
     * @return list<array{id: int, feeder: int, time: string, portions: int, days: string, enabled: bool}>
     */
    public function due(\DateTimeInterface $now): array
    {
        $handled = $this->repository->handledOn($now);
        $due = [];
        foreach ($this->repository->schedules() as $s) {
            if (!$s['enabled'] || isset($handled[$s['id']]) || !str_contains($s['days'], $now->format('N'))) {
                continue;
            }
            $late = ($now->getTimestamp() - strtotime($now->format('Y-m-d') . ' ' . $s['time'])) / 60;
            if ($late >= 0 && $late < self::CATCH_UP_MINUTES) {
                $due[] = $s;
            }
        }

        return $due;
    }

    /**
     * Créneaux du jour pour l'accueil (des deux nourrisseurs, par heure) : nourrisseur, heure, portions et statut
     * (fait, sauté, erreur, à venir, manqué, désactivé aujourd'hui).
     * @return list<array{feeder: int, time: string, portions: int, status: string}>
     */
    public function today(\DateTimeInterface $now): array
    {
        $handled = $this->repository->handledOn($now);
        $skipped = $this->isSkippedOn($now);
        $today = [];
        foreach ($this->repository->schedules() as $s) {
            if (!$s['enabled'] || !str_contains($s['days'], $now->format('N'))) {
                continue;
            }
            $past = $now->format('H:i') >= $s['time'];
            $status = match (true) {
                ($handled[$s['id']] ?? null) === 'auto' => 'fait',
                ($handled[$s['id']] ?? null) === 'saute' => 'saute',
                isset($handled[$s['id']]) => 'erreur',
                $skipped => 'desactive',
                $past => 'manque',
                default => 'a_venir',
            };
            $today[] = ['feeder' => $s['feeder'], 'time' => $s['time'], 'portions' => $s['portions'], 'status' => $status];
        }

        return $today;
    }
}
