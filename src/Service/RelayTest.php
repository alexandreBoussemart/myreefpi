<?php

namespace App\Service;

use App\Domain\Equipment;
use App\Repository\TimerRepository;

/**
 * Test direct d'une prise automatique (page Relais) : le bouton agit sur le relais, l'automatisme (cron écumeur, sécurité
 * chauffage) est suspendu MINUTES minutes, prolongées à chaque appui. À la fin (bouton ou cron app:cron:timer), la prise
 * retrouve l'état qu'elle avait avant le test, puis l'automatisme reprend la main.
 * Table timer : type « test_<relais> », relays = le relais s'il était allumé avant le test.
 */
final class RelayTest
{
    public const RELAYS = ['chauffage', 'ecumeur'];
    public const MINUTES = 5;
    private const PREFIX = 'test_';

    public function __construct(private readonly TimerRepository $timers, private readonly Relay $relay)
    {
    }

    public static function timer(string $relay): string
    {
        return self::PREFIX . $relay;
    }

    /** @throws \App\Gpio\GpioException (aucun test commencé si le service GPIO est injoignable) */
    public function switch(string $relay, bool $on, \DateTimeInterface $now): \DateTimeImmutable
    {
        if (!in_array($relay, self::RELAYS, true)) {
            throw new \InvalidArgumentException('Prise sans test direct : ' . $relay);
        }
        $type = self::timer($relay);
        $running = $this->timers->has($type);
        $before = $running
            ? $this->timers->relays($type)
            : (($this->relay->states()[$relay] ?? false) ? [$relay] : []);
        $until = \DateTimeImmutable::createFromInterface($now)->modify('+' . self::MINUTES . ' minutes');
        $this->timers->pauseUntil($type, $until, $before); // avant la commande : le cron ne doit pas l'annuler
        try {
            $this->relay->switch($relay, $on ? 'on' : 'off');
        } catch (\Throwable $e) {
            if (!$running) {
                $this->timers->remove($type);
            }
            throw $e;
        }

        return $until;
    }

    /** @return array<string, \DateTimeImmutable> tests en cours : relais => fin */
    public function running(): array
    {
        $running = [];
        foreach (self::RELAYS as $relay) {
            $until = $this->timers->get(self::timer($relay));
            if ($until !== null) {
                $running[$relay] = $until;
            }
        }

        return $running;
    }

    /**
     * Termine les tests échus à $now (null : tous) : état d'avant le test remis, automatisme rendu.
     * @return list<string> relais rendus à l'automatisme
     * @throws \App\Gpio\GpioException (le test est conservé pour réessayer)
     */
    public function finish(?\DateTimeInterface $now = null): array
    {
        $done = [];
        foreach ($this->running() as $relay => $until) {
            if ($now !== null && $until > $now) {
                continue;
            }
            $this->relay->switch($relay, $this->timers->relays(self::timer($relay)) !== [] ? 'on' : 'off');
            $this->timers->remove(self::timer($relay));
            $done[] = $relay;
        }

        return $done;
    }

    /**
     * Prises de la page Relais : celles en test direct montrent l'état réel du relais, pas l'interrupteur.
     * @param list<array<string, mixed>> $sockets Relay::sockets()
     * @return list<array<string, mixed>>
     */
    public function sockets(array $sockets): array
    {
        $running = $this->running();
        foreach ($sockets as &$s) {
            if (!in_array($s['name'], self::RELAYS, true)) {
                continue;
            }
            $s['on'] = $s['running'];
            $s['test'] = true;
            $s['text'] = ($s['on'] === null ? 'Inconnu' : ($s['on'] ? 'Allumée' : 'Éteinte'))
                . (isset($running[$s['name']]) ? ' · auto suspendu jusqu\'à ' . $running[$s['name']]->format('H:i') : '');
        }

        return $sockets;
    }
}
