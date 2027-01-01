<?php

namespace App\Mail;

/**
 * Heure de début de chaque alerte envoyée (var/state/alertes.json), pour « Depuis » et « Durée de l'alerte » dans les mails :
 * la date de l'état en base est ramenée à l'heure de l'envoi puis de chaque rappel.
 */
final class AlertClock
{
    private readonly string $file;

    public function __construct(string $varDir)
    {
        $this->file = $varDir . '/state/alertes.json';
    }

    /** Début de l'alerte de cet équipement : celui déjà connu, sinon $at (enregistré). */
    public function start(string $path, \DateTimeImmutable $at): \DateTimeImmutable
    {
        $known = $this->since($path);
        if ($known !== null) {
            return $known;
        }
        $this->write([$path => $at->getTimestamp()] + $this->read());

        return $at;
    }

    public function since(string $path): ?\DateTimeImmutable
    {
        $at = $this->read()[$path] ?? null;

        return $at === null ? null : (new \DateTimeImmutable('@' . $at))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    public function end(string $path): void
    {
        $all = $this->read();
        if (isset($all[$path])) {
            unset($all[$path]);
            $this->write($all);
        }
    }

    /** « 45 minutes », « 2 h 20 », « 3 jours » */
    public static function duration(\DateTimeInterface $from, \DateTimeInterface $to): string
    {
        $minutes = max(0, intdiv($to->getTimestamp() - $from->getTimestamp(), 60));

        return match (true) {
            $minutes < 1 => 'moins d’une minute',
            $minutes < 60 => $minutes . ' minute' . ($minutes > 1 ? 's' : ''),
            $minutes < 2880 => intdiv($minutes, 60) . ' h' . ($minutes % 60 ? sprintf(' %02d', $minutes % 60) : ''),
            default => intdiv($minutes, 1440) . ' jours',
        };
    }

    /** « 14 h 05 » aujourd'hui, sinon « le 31/12 à 14 h 05 » */
    public static function moment(\DateTimeInterface $at, \DateTimeInterface $now): string
    {
        return ($at->format('Y-m-d') === $now->format('Y-m-d') ? '' : 'le ' . $at->format('d/m') . ' à ') . $at->format('G \h i');
    }

    /** @return array<string, int> */
    private function read(): array
    {
        $data = is_file($this->file) ? json_decode((string)@file_get_contents($this->file), true) : null;

        return is_array($data) ? array_map(intval(...), $data) : [];
    }

    /** @param array<string, int> $data */
    private function write(array $data): void
    {
        if (!is_dir(dirname($this->file))) {
            @mkdir(dirname($this->file), 0775, true);
        }
        @file_put_contents($this->file, json_encode($data), LOCK_EX);
    }
}
