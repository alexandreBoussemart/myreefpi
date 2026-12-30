<?php

namespace App\Tests\Unit\Cron;

use App\Gpio\GpioClient;
use App\Gpio\GpioException;

/** Faux service GPIO en mémoire : entrées modifiables, relais mémorisés, historique des commandes. */
final class FakeGpioClient extends GpioClient
{
    /** @var array<string, int> */
    public array $inputs = ['osmolateur_trop_haut' => 0, 'osmolateur_niveau_ok' => 1, 'ecumeur_godet' => 1, 'bailling_1' => 1, 'bailling_2' => 1, 'bailling_3' => 1, 'cuve_osmose' => 1, 'filtre_rouleau' => 1, 'fuite' => 1, 'refuge_trop_plein' => 1];
    /** @var array<string, bool> */
    public array $relays = ['brassage_1' => true, 'brassage_2' => true, 'brassage_3' => true, 'pompe_remontee' => true, 'pompe_refuge' => true, 'ecumeur' => false, 'pompe_osmolateur' => false, 'refuge_eclairage' => false, 'moteur_filtre_rouleau' => false, 'dose_1' => false, 'dose_2' => false, 'dose_3' => false, 'nourrisseur' => false, 'nourrisseur_coraux' => false];
    /** @var list<string> */
    public array $commands = [];
    public bool $down = false;
    /** @var (\Closure(self, string, bool): void)|null appelé avant chaque commande de relais (panne en cours de route) */
    public ?\Closure $onSet = null;
    /** heure de démarrage du service (ping) */
    public ?float $started = 1_000_000.0;
    /** @var (\Closure(self, int): void)|null appelé à chaque lecture (simule un niveau qui évolue) */
    public ?\Closure $onRead = null;
    private int $reads = 0;

    public function __construct()
    {
        parent::__construct('fake:0');
    }

    public function read(array $inputs): array
    {
        $this->failIfDown();
        if ($this->onRead !== null) {
            ($this->onRead)($this, ++$this->reads);
        }

        return array_intersect_key($this->inputs, array_flip($inputs));
    }

    /** @return array<string, int> */
    public function readStable(array $inputs, float $delaySeconds): array
    {
        return $this->read($inputs);
    }

    public function setRelay(string $relay, bool $on): void
    {
        if ($this->onSet !== null) {
            ($this->onSet)($this, $relay, $on);
        }
        $this->failIfDown();
        $this->relays[$relay] = $on;
        $this->commands[] = $relay . ':' . ($on ? 'on' : 'off');
    }

    public function ping(): bool
    {
        return !$this->down;
    }

    public function started(): ?float
    {
        $this->failIfDown();

        return $this->started;
    }

    public function relays(): array
    {
        $this->failIfDown();

        return $this->relays;
    }

    private function failIfDown(): void
    {
        if ($this->down) {
            throw new GpioException('Service GPIO injoignable (test)');
        }
    }
}
