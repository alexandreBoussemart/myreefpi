<?php

namespace App\Service;

/**
 * Fait tourner un appareil (relais avec watchdog côté service GPIO) pendant une durée donnée : commande « on »
 * renouvelée toutes les 0,5 s, relais coupé quoi qu'il arrive. Filtre à rouleau, pompes doseuses.
 */
class TimedRelay
{
    /** @var \Closure(float): void */
    private readonly \Closure $sleep;
    private float $elapsed = 0.0;

    public function __construct(private readonly Relay $relay, ?\Closure $sleep = null)
    {
        $this->sleep = $sleep ?? static fn(float $seconds) => usleep((int)($seconds * 1_000_000));
    }

    /** @throws \App\Gpio\GpioException */
    public function run(string $relay, float $seconds): void
    {
        $this->runAll([$relay], $seconds);
    }

    /**
     * Plusieurs relais ensemble (amorçage des 3 pompes doseuses) : tous coupés quoi qu'il arrive.
     * @param list<string> $relays
     * @throws \App\Gpio\GpioException
     */
    public function runAll(array $relays, float $seconds): void
    {
        $this->elapsed = 0.0;
        try {
            for ($elapsed = 0.0; $elapsed < $seconds; $elapsed += 0.5) {
                foreach ($relays as $relay) {
                    $this->relay->on($relay);
                }
                ($this->sleep)(min(0.5, $seconds - $elapsed));
                $this->elapsed = min($seconds, $elapsed + 0.5);
            }
        } finally {
            foreach ($relays as $relay) {
                $this->relay->tryOff($relay);
            }
        }
    }

    /** Durée de marche de la dernière commande (s), même interrompue par une erreur. */
    public function elapsed(): float
    {
        return $this->elapsed;
    }
}
