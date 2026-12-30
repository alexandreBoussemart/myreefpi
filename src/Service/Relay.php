<?php

namespace App\Service;

use App\Domain\Equipment;
use App\Gpio\GpioClient;
use App\Repository\StatusRepository;
use App\Gpio\GpioException;

/** Pilotage des relais via le service GPIO (l'état réel est celui que le service maintient). */
final class Relay
{
    /** relais branché sur IN1 / K1 du module 8 relais du boîtier */
    public const BOARD_FIRST = 8;

    public function __construct(private readonly GpioClient $gpio, private readonly ?StatusRepository $status = null)
    {
    }

    public function on(string $relay): void
    {
        $this->switch($relay, 'on');
    }

    public function off(string $relay): void
    {
        $this->switch($relay, 'off');
    }

    /** Coupe sans lever d'exception (chemins d'erreur : on coupe d'abord, on signale ensuite). */
    public function tryOff(string $relay): bool
    {
        try {
            $this->off($relay);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Coupe ceux de $relays qui sont allumés : tous, ou aucun (erreur en route : ceux déjà coupés sont rallumés).
     * @param list<string> $relays
     * @return list<string> relais coupés
     * @throws GpioException service GPIO injoignable
     */
    public function cutRunning(array $relays): array
    {
        $states = $this->gpio->relays();
        $running = array_values(array_filter($relays, static fn(string $r) => !empty($states[$r])));
        $cut = [];
        try {
            foreach ($running as $relay) {
                $cut[] = $relay;
                $this->off($relay);
            }
        } catch (GpioException $e) {
            foreach ($cut as $relay) {
                try {
                    $this->on($relay);
                } catch (GpioException) {
                    // service injoignable : il remet les prises au repos (allumées) à son redémarrage
                }
            }
            throw $e;
        }

        return $running;
    }

    /** @throws GpioException */
    public function switch(string $relay, string $action): void
    {
        if (!isset(Equipment::RELAYS[$relay]) || !in_array($action, ['on', 'off'], true)) {
            throw new \InvalidArgumentException(sprintf('Relais inconnu : %s/%s', $relay, $action));
        }
        $this->gpio->setRelay($relay, $action === 'on');
    }

    /**
     * Prises dans l'ordre, avec leur état (null = inconnu, service GPIO injoignable).
     * Prise commandée par un interrupteur (Equipment::RELAYS « switch », ex. écumeur) : on = interrupteur (« en marche »),
     * running = état réel du relais (le cron peut la couper : godet plein, pause).
     * text = état affiché (Allumée / Éteinte / Inconnu ; En marche / Arrêté pour une prise commandée par un interrupteur).
     * @return list<array{name: string, label: string, icon: string, auto: ?string, dc12v: bool, on: ?bool, switch: ?string, running: ?bool, text: string}>
     */
    public function sockets(): array
    {
        $states = $this->states();
        $sockets = [];
        foreach (Equipment::RELAYS as $name => $relay) {
            if (($relay['dashboard'] ?? true) === false) {
                continue; // pompes doseuses : pilotées depuis leur page
            }
            $running = $states[$name] ?? null;
            $switch = $relay['switch'] ?? null;
            $on = $switch !== null && $this->status ? $this->status->isEnabled($switch) : $running;
            $sockets[] = [
                'name' => $name,
                'label' => $relay['label'],
                'icon' => $relay['icon'],
                'auto' => $relay['auto'] ?? null,
                'dc12v' => !empty($relay['dc12v']),
                'on' => $on,
                'switch' => $switch,
                'running' => $running,
                'text' => match (true) {
                    $switch !== null => !$on ? 'Arrêté' : ($running === false ? 'En marche · prise coupée' : 'En marche'),
                    $on === null => 'Inconnu',
                    default => $on ? 'Allumée' : 'Éteinte',
                },
            ];
        }

        return $sockets;
    }

    /**
     * Module 8 relais du boîtier (relais du circuit 12 V de gpio.json, IN1-IN8 = relais 8 à 15) : canal, appareil,
     * GPIO et broche du Pi, connecteur de sortie (broche du + 12 V commuté) et état lu en direct. Page Relais.
     *
     * @param array{inputs: array<string, int>, relays: array<string, array{n: int, pin: int, circuit?: string, watchdog?: int}>} $config contenu de config/gpio.json
     * @return list<array{name: string, n: int, k: int, label: string, icon: string, bcm: int, pin: int, connector: ?int, connector_label: ?string, connector_pins: list<int>, watchdog: ?int, on: ?bool}>
     */
    public function board(array $config): array
    {
        $states = $this->states();
        $outputs = [];
        foreach (\App\Domain\Connectors::all($config) as $c) {
            foreach ($c['pins'] as $p) {
                if ($p['kind'] === \App\Domain\Connectors::SW12) {
                    $outputs[$p['gpio']] ??= ['number' => $c['number'], 'label' => $c['label'], 'pins' => []];
                    $outputs[$p['gpio']]['pins'][] = $p['n'];
                }
            }
        }
        $board = [];
        foreach ($config['relays'] as $name => $r) {
            if (($r['circuit'] ?? '') !== '12v' || !isset(Equipment::RELAYS[$name])) {
                continue;
            }
            $board[] = [
                'name' => $name,
                'n' => $r['n'],
                'k' => $r['n'] - self::BOARD_FIRST + 1,
                'label' => Equipment::RELAYS[$name]['label'],
                'icon' => Equipment::RELAYS[$name]['icon'],
                'bcm' => $r['pin'],
                'pin' => \App\Domain\GpioWiring::physicalPin($r['pin']),
                'connector' => $outputs[$name]['number'] ?? null,
                'connector_label' => $outputs[$name]['label'] ?? null,
                'connector_pins' => $outputs[$name]['pins'] ?? [],
                'watchdog' => $r['watchdog'] ?? null,
                'on' => $states[$name] ?? null,
            ];
        }
        usort($board, fn(array $a, array $b) => $a['n'] <=> $b['n']);

        return $board;
    }

    /** @return array<string, bool>|null état de chaque relais, null si le service GPIO est injoignable */
    public function states(): ?array
    {
        try {
            return $this->gpio->relays();
        } catch (GpioException) {
            return null;
        }
    }
}
