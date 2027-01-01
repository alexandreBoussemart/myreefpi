<?php

namespace App\Mail;

use App\Domain\AlertLevels;
use App\Repository\LogRepository;
use App\Repository\PushConfigRepository;

/**
 * Notifications iPhone via ntfy (appli ntfy abonnée au sujet), en plus des mails et indépendamment de l'interrupteur « mail ».
 * Envoi selon la criticité de la source (AlertLevels) et le seuil réglé ; un échec est journalisé, jamais propagé.
 * Heures calmes (réglables, 22:00 → 08:00 par défaut) : seules les alertes critiques sonnent, les autres arrivent sans son
 * (priorité ntfy basse, QUIET_PRIORITY).
 * @phpstan-import-type PushSettings from PushConfigRepository
 */
class PushNotifier
{
    public const QUIET_PRIORITY = 2;

    /** @var \Closure(string, array<string, string>, string): array{0: int, 1: string} */
    private readonly \Closure $transport;
    private bool $failed = false;

    /** @param (\Closure(string, array<string, string>, string): array{0: int, 1: string})|null $transport */
    public function __construct(
        private readonly PushConfigRepository $config,
        private readonly LogRepository $logs,
        ?\Closure $transport = null,
    ) {
        $this->transport = $transport ?? self::httpPost(...);
    }

    /**
     * Envoie une alerte si les notifications sont activées et que la criticité de la source atteint le seuil.
     * @return bool true si une notification est partie
     */
    public function notify(string $source, string $title, string $message, bool $recovery = false): bool
    {
        $this->failed = false;
        $settings = $this->config->settings();
        if (!$settings['enabled'] || $settings['topic'] === '') {
            return false;
        }
        $level = $this->level($source);
        if ($level === 'aucune' || AlertLevels::rank($level) < AlertLevels::rank($settings['min_level'])) {
            return false;
        }
        try {
            $this->publish($settings, $title, $message, $level, $recovery, self::isQuiet($settings, new \DateTimeImmutable()));

            return true;
        } catch (\Throwable $e) {
            $this->failed = true;
            $this->logs->log('Notification iPhone - ERREUR - ' . $e->getMessage());

            return false;
        }
    }

    /** Le dernier notify() a échoué (réseau, ntfy), par opposition à une notification désactivée ou sous le seuil. @phpstan-impure */
    public function failed(): bool
    {
        return $this->failed;
    }

    /** Criticité réglée pour une source (Configuration › Notifications). */
    public function level(string $source): string
    {
        return $this->config->levels()[$source] ?? 'importante';
    }

    /**
     * Source la plus critique d'après les niveaux réglés.
     * @param non-empty-list<string> $sources
     */
    public function mostCritical(array $sources): string
    {
        $levels = $this->config->levels();
        usort($sources, fn(string $a, string $b) => AlertLevels::rank($levels[$b] ?? 'importante') <=> AlertLevels::rank($levels[$a] ?? 'importante'));

        return $sources[0];
    }

    /**
     * Notification de test avec les réglages donnés (même non enregistrés) et la criticité choisie.
     * Ignore les heures calmes (un test doit s'entendre).
     * @param PushSettings $settings
     * @throws \RuntimeException
     */
    public function test(array $settings, string $level): void
    {
        $this->publish($settings, 'MyReefPi - Test de notification', sprintf(
            'Notification de test envoyée le %s (criticité : %s).',
            date('d/m/Y à H:i:s'),
            AlertLevels::LEVELS[$level]['label'] ?? $level,
        ), $level, false);
    }

    /**
     * Heure $at dans la plage calme (qui peut passer minuit) ?
     * @param PushSettings $settings
     */
    public static function isQuiet(array $settings, \DateTimeInterface $at): bool
    {
        if (!$settings['quiet_enabled'] || $settings['quiet_start'] === $settings['quiet_end']) {
            return false;
        }
        $hm = $at->format('H:i');
        [$start, $end] = [$settings['quiet_start'], $settings['quiet_end']];

        return $start < $end ? ($hm >= $start && $hm < $end) : ($hm >= $start || $hm < $end);
    }

    /** @param PushSettings $settings */
    private function publish(array $settings, string $title, string $message, string $level, bool $recovery, bool $quiet = false): void
    {
        $info = AlertLevels::LEVELS[$level] ?? AlertLevels::LEVELS['importante'];
        $priority = $recovery ? AlertLevels::RECOVERY_PRIORITY : max(1, $info['priority']);
        if ($quiet && $level !== 'critique') {
            $priority = min($priority, self::QUIET_PRIORITY); // heures calmes : sans son, lue au réveil
        }
        $payload = [
            'topic' => $settings['topic'],
            'title' => $title,
            'message' => $message,
            'priority' => $priority,
            'tags' => array_values(array_filter([$recovery ? AlertLevels::RECOVERY_TAG : $info['tag'], 'aquarium'])),
        ];
        $headers = ['Content-Type' => 'application/json'];
        if ($settings['token'] !== '') {
            $headers['Authorization'] = 'Bearer ' . $settings['token'];
        }
        [$status, $body] = ($this->transport)(rtrim($settings['server'], '/'), $headers, json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException(sprintf('ntfy a répondu %d : %s', $status, mb_substr(trim($body), 0, 200)));
        }
    }

    /**
     * POST HTTP (sans dépendance), délai 8 s.
     * @param array<string, string> $headers
     * @return array{0: int, 1: string}
     */
    private static function httpPost(string $url, array $headers, string $body): array
    {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", array_map(fn($k, $v) => "$k: $v", array_keys($headers), $headers)),
            'content' => $body,
            'timeout' => 8,
            'ignore_errors' => true,
        ]]);
        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            throw new \RuntimeException('serveur ntfy injoignable (' . $url . ')');
        }
        $status = 0;
        foreach (http_get_last_response_headers() ?? [] as $line) {
            if (preg_match('#^HTTP/\S+ (\d{3})#', $line, $m)) {
                $status = (int)$m[1];
            }
        }

        return [$status, $response];
    }
}
