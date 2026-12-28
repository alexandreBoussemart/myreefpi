<?php

namespace App\Service;

use App\Domain\Equipment as E;
use App\Repository\ConfigRepository;
use App\Repository\FeedingRepository;
use App\Repository\TimerRepository;

/**
 * Pauses minutées (boutons Pause … et Changement d'eau de l'accueil).
 * Écumeur / osmolateur : leur cron s'arrête tant que la pause court. Brassage / pompe de remontée (Equipment::PAUSE_RELAYS) :
 * les prises allumées sont coupées ici, puis seules celles-ci sont rallumées à la fin (bouton ✕ ou échéance, cron app:cron:timer).
 */
final class Pauses
{
    public const DEFAULT_DURATION = '25 minutes';

    public function __construct(
        private readonly TimerRepository $timers,
        private readonly ConfigRepository $config,
        private readonly Relay $relay,
        private readonly FeedingRepository $feeding,
    ) {
    }

    /**
     * Met $type en pause pour sa durée (réglage timer_<type>, prolonge une pause en cours).
     * @throws \App\Gpio\GpioException si une prise n'a pas pu être coupée (aucune pause enregistrée)
     */
    public function pause(string $type, \DateTimeInterface $now): \DateTimeImmutable
    {
        if (!isset(E::PAUSABLE[$type])) {
            throw new \InvalidArgumentException('Pause inconnue : ' . $type);
        }
        $until = $this->until($type, $now);
        $relays = null;
        if (isset(E::PAUSE_RELAYS[$type])) {
            $states = $this->relay->states() ?? [];
            $toStop = array_values(array_filter(E::PAUSE_RELAYS[$type], fn(string $r) => !empty($states[$r])));
            foreach ($toStop as $relay) {
                $this->relay->off($relay);
            }
            // déjà coupées par le mode nourrissage : c'est cette pause qui les rallumera
            $fromFeeding = array_intersect($this->feeding->pause()['relays'], E::PAUSE_RELAYS[$type]);
            $relays = array_values(array_unique([...$this->timers->relays($type), ...$toStop, ...$fromFeeding]));
        }
        $this->timers->pauseUntil($type, $until, $relays);

        return $until;
    }

    /**
     * Fin de la pause : prises rallumées (celles coupées par la pause seulement), pause supprimée.
     * @throws \App\Gpio\GpioException (la pause est conservée pour réessayer)
     */
    public function resume(string $type): void
    {
        foreach ($this->timers->relays($type) as $relay) {
            $this->relay->on($relay);
        }
        $this->timers->remove($type);
    }

    /**
     * Pauses échues : prises rallumées puis pauses supprimées.
     * @return list<string> types repris
     * @throws \App\Gpio\GpioException
     */
    public function resumeExpired(\DateTimeInterface $now): array
    {
        // les tests de prises (RelayTest, même table) ont leur propre fin
        $types = array_values(array_filter($this->timers->expired($now), fn(string $t) => isset(E::PAUSABLE[$t])));
        foreach ($types as $type) {
            $this->resume($type);
        }

        return $types;
    }

    /**
     * Après un redémarrage (prises remises au repos : brassage et remontée rallumés), recoupe les prises des pauses en cours.
     * @return list<string> prises recoupées
     * @throws \App\Gpio\GpioException
     */
    public function reapply(\DateTimeInterface $now): array
    {
        $cut = [];
        foreach (array_keys(E::PAUSE_RELAYS) as $type) {
            $until = $this->timers->get($type);
            if ($until === null || $until <= $now) {
                continue;
            }
            foreach ($this->timers->relays($type) as $relay) {
                $this->relay->off($relay);
                $cut[] = $relay;
            }
        }
        $feeding = $this->feeding->pause(); // mode nourrissage en cours
        if ($feeding['until'] !== null && $feeding['until'] > $now->format('Y-m-d H:i:s')) {
            foreach (array_diff($feeding['relays'], $cut) as $relay) {
                $this->relay->off($relay);
                $cut[] = $relay;
            }
        }

        return $cut;
    }

    /** durée de la pause de $type en minutes (réglage timer_<type>, 25 si illisible ou nulle) */
    public function minutes(string $type, \DateTimeInterface $now): int
    {
        $base = \DateTimeImmutable::createFromInterface($now);

        return intdiv($this->until($type, $base)->getTimestamp() - $base->getTimestamp(), 60);
    }

    private function until(string $type, \DateTimeInterface $now): \DateTimeImmutable
    {
        $base = \DateTimeImmutable::createFromInterface($now);
        $duration = trim((string)$this->config->getRaw('timer_' . $type));
        try {
            $until = $base->modify('+' . ltrim($duration ?: self::DEFAULT_DURATION, '+'));
        } catch (\Throwable) {
            $until = false;
        }

        // durée illisible ou nulle : 25 minutes (une pause sans fin laisserait les pompes coupées)
        return $until instanceof \DateTimeImmutable && $until > $base ? $until : $base->modify('+' . self::DEFAULT_DURATION);
    }
}
