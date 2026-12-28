<?php

namespace App\Service;

use App\Repository\ActivityRepository;

/**
 * Mise en route (Pi, planificateur ou service GPIO redémarré, service GPIO injoignable) : pendant ce temps les alertes sont
 * retenues, puis résumées en une seule notification (Mail\StartupReport). Fichier var/state/mise-en-route.json.
 * Durées mesurées avec l'horloge monotone (hrtime) et activité des crons comparée à une photo prise au début : le Pi n'a pas
 * d'horloge sauvegardée, son heure peut sauter pendant le démarrage.
 * @phpstan-type Hold array{first: float, deadline: float, message: ?string, checked: ?int, activity: array<string, string>, notes: list<string>}
 */
class StartupHold
{
    /** mise en route incomplète signalée après ce délai (s) */
    public const LIMIT = 300;
    /** service GPIO injoignable sans redémarrage détecté : signalé plus tôt (s) */
    public const GPIO_LIMIT = 180;
    /** durée totale maximale, même si le planificateur redémarre en boucle (s) */
    public const MAX = 600;

    private readonly string $file;
    /** @var \Closure(): float secondes depuis le démarrage du Pi */
    private readonly \Closure $clock;

    public function __construct(private readonly ActivityRepository $activity, string $varDir, ?\Closure $clock = null)
    {
        $this->file = $varDir . '/state/mise-en-route.json';
        $this->clock = $clock ?? static fn(): float => hrtime(true) / 1e9;
    }

    /** Planificateur démarré (Pi rallumé, déploiement) : toutes les tâches doivent repasser. */
    public function restart(): void
    {
        $this->begin(self::LIMIT, true);
    }

    /** Redémarrage du Pi ou du service GPIO détecté : $message ouvre la notification. */
    public function restarted(string $message): void
    {
        $this->begin(self::LIMIT, false, $message);
    }

    /** Service GPIO injoignable : on attend un peu, il redémarre peut-être. */
    public function gpioLost(): void
    {
        $this->begin(self::GPIO_LIMIT, false);
    }

    public function active(): bool
    {
        return $this->get() !== null;
    }

    /** @return Hold|null */
    public function get(): ?array
    {
        $data = is_file($this->file) ? json_decode((string)@file_get_contents($this->file), true) : null;
        if (!is_array($data) || !isset($data['first'], $data['deadline'])) {
            return null;
        }

        return [
            'first' => (float)$data['first'],
            'deadline' => (float)$data['deadline'],
            'message' => isset($data['message']) ? (string)$data['message'] : null,
            'checked' => isset($data['checked']) ? (int)$data['checked'] : null,
            'activity' => array_map(strval(...), (array)($data['activity'] ?? [])),
            'notes' => array_values(array_map(strval(...), (array)($data['notes'] ?? []))),
        ];
    }

    /** @param Hold $hold */
    public function expired(array $hold): bool
    {
        $now = ($this->clock)();

        return $now >= $hold['deadline'] || $now < $hold['first']; // horloge repartie de zéro : attente d'avant une coupure
    }

    /**
     * Contrôles dont le cron n'est pas encore passé depuis le début de la mise en route.
     * @param Hold $hold
     * @param list<string> $controles
     * @return list<string>
     */
    public function waiting(array $hold, array $controles): array
    {
        $now = $this->snapshot();

        return array_values(array_filter($controles, fn(string $c) => isset($now[$c]) && $now[$c] === ($hold['activity'][$c] ?? null)));
    }

    /**
     * Le cron de redémarrage est-il passé (il sait alors si le Pi ou le service GPIO a redémarré) ?
     * @param Hold $hold
     */
    public function restartChecked(array $hold): bool
    {
        return $hold['message'] !== null || $this->checkedAt() !== $hold['checked'];
    }

    /** Erreur de script pendant la mise en route : citée dans la notification. */
    public function note(string $message): void
    {
        $hold = $this->get();
        if ($hold !== null && !in_array($message, $hold['notes'], true)) {
            $this->write(['notes' => [...$hold['notes'], $message]] + $hold);
        }
    }

    public function end(): void
    {
        @unlink($this->file);
    }

    private function begin(int $limit, bool $rescan, ?string $message = null): void
    {
        $now = ($this->clock)();
        $hold = $this->get();
        if ($hold !== null && $now < $hold['first']) {
            $hold = null; // reste d'une mise en route interrompue par une coupure
        }
        $first = $hold['first'] ?? $now;
        $this->write([
            'first' => $first,
            'deadline' => max($hold['deadline'] ?? 0.0, min($now + $limit, $first + self::MAX)),
            'message' => $message ?? $hold['message'] ?? null,
            'checked' => $hold === null || $rescan ? $this->checkedAt() : $hold['checked'],
            'activity' => $hold === null || $rescan ? $this->snapshot() : $hold['activity'],
            'notes' => $hold['notes'] ?? [],
        ]);
    }

    /** Dernier passage du cron de redémarrage (il réécrit demarrage.json à chaque fois). */
    private function checkedAt(): ?int
    {
        $file = dirname($this->file) . '/demarrage.json';
        clearstatcache(true, $file);

        return is_file($file) ? (int)filemtime($file) : null;
    }

    /** @return array<string, string> */
    private function snapshot(): array
    {
        $dates = [];
        foreach ($this->activity->all() as $row) {
            $dates[(string)$row['value']] = (string)$row['created_at'];
        }

        return $dates;
    }

    /** @param Hold $hold */
    private function write(array $hold): void
    {
        if (!is_dir(dirname($this->file))) {
            mkdir(dirname($this->file), 0775, true);
        }
        // remplacé d'un coup : plusieurs crons lisent ce fichier en même temps
        $tmp = $this->file . '.' . getmypid();
        file_put_contents($tmp, json_encode($hold, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        rename($tmp, $this->file);
    }
}
