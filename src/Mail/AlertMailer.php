<?php

namespace App\Mail;

use App\Domain\AlertLevels;
use App\Domain\Equipment;
use App\Repository\ConfigRepository;
use App\Repository\LogRepository;
use App\Repository\MeasureRepository;
use App\Repository\StateRepository;
use App\Repository\StatusRepository;
use App\Service\Reminders;

/** Mails liés aux changements d'état des équipements (cron app:cron:mail). */
final class AlertMailer
{
    /** @var array<int, string> états non envoyés (ni mail ni iPhone) pendant ce lancement du cron : id => valeur, réessayés au suivant */
    private array $undelivered = [];

    public function __construct(
        private readonly StateRepository $states,
        private readonly StatusRepository $status,
        private readonly LogRepository $logs,
        private readonly MeasureRepository $measures,
        private readonly Notifier $notifier,
        private readonly Reminders $reminders,
        private readonly PushNotifier $push,
        private readonly StartupReport $startup,
        private readonly AlertClock $clock,
        private readonly ConfigRepository $config,
    ) {
    }

    /**
     * Un mail par nouvel état (erreur en rouge, retour à la normale en vert). Rien n'est parti (réseau coupé) : l'état reste à
     * notifier, nouvel essai au prochain lancement du cron (chaque minute).
     */
    public function sendNewStates(): void
    {
        $pending = $this->states->pendingNotifications();
        $holding = $this->startup->holding($pending);
        foreach ($pending as $state) {
            if ($holding && !StartupReport::isDanger($state)) {
                continue; // mise en route : résumé en une seule notification
            }
            if (($this->undelivered[(int)$state['id']] ?? null) === (string)$state['value']) {
                continue;
            }
            $now = new \DateTimeImmutable();
            $path = (string)$state['path'];
            $since = $state['error'] ? $this->clock->start($path, self::date($state['created_at'] ?? null) ?? $now) : $this->clock->since($path);
            $mailed = $this->notifier->trySend($this->alert($state, $since, $now));
            $pushed = $this->push->notify(AlertLevels::sourceForPath((string)$state['path']), (string)($state['label'] ?: 'Aquarium'), (string)$state['message'], !$state['error']);
            if (!$mailed && !$pushed && ($this->notifier->failed() || $this->push->failed())) {
                $this->undelivered[(int)$state['id']] = (string)$state['value'];
                continue;
            }
            if (!$state['error']) {
                $this->clock->end($path);
            }
            $this->states->markNotified($state);
        }
        if ($holding) {
            $this->startup->finish();
        }
    }

    /** Relance les erreurs toujours actives après le délai "temps_rappel_mail" (ex. "-45 minutes"). */
    public function sendReminders(string $delay): void
    {
        if ($this->startup->holding([])) {
            return; // erreurs encore actives citées dans la notification de mise en route
        }
        foreach ($this->states->errorsSince(new \DateTimeImmutable($delay)) as $state) {
            $message = str_replace('ERREUR', 'RAPPEL ERREUR', $state['message']);
            if ($state['path'] === Equipment::TEMPERATURE) {
                $parts = array_map('trim', explode('-', $message));
                array_pop($parts);
                $parts[] = $this->lastValue(MeasureRepository::WATER_TEMPERATURE, ' °C');
                $message = implode(' - ', $parts);
            }
            $this->push->notify(AlertLevels::sourceForPath((string)$state['path']), (string)($state['label'] ?: 'Aquarium') . ' - rappel', $message);
            try {
                $now = new \DateTimeImmutable();
                $since = $this->clock->start((string)$state['path'], self::date($state['created_at'] ?? null) ?? $now);
                $this->notifier->send($this->alert($state, $since, $now, true));
                $this->logs->log($message);
            } catch (\Throwable $e) {
                $this->logs->log($e->getMessage());
            }
            $this->states->touch((int)$state['id']);
        }
    }

    /** Rapport quotidien de 8h00. */
    public function sendDailyReport(): void
    {
        $overdue = $this->reminders->todo();
        $alerts = array_map(AlertTexts::title(...), $this->states->activeErrorStates());
        $todo = array_values(array_map(static fn(string $task) => rtrim($task, ' !'), $overdue));
        $summary = array_filter([self::count(count($alerts), 'alerte'), self::count(count($todo), 'chose') . ($todo !== [] ? ' à faire' : '')]);
        $last = $this->measures->last(MeasureRepository::WATER_TEMPERATURE);
        $this->notifier->send(new MailMessage(
            MailMessage::RAPPORT, 'matin', 'Rapport du matin',
            'Rapport du matin : ' . ($summary === [] ? 'tout va bien' : implode(', ', $summary)),
            $alerts === [] ? 'Tout fonctionne' : self::count(count($alerts), 'alerte') . ' en cours',
            $alerts === [] ? 'Aucune alerte en cours ce matin.' : 'Voici ce qui demande ton attention ce matin.',
            $last === null ? null : $this->lastValue(MeasureRepository::WATER_TEMPERATURE, ' °C'),
            'Température de l’eau',
            boxes: ($alerts === [] ? [] : ['Alertes en cours' => $alerts]) + ($todo === [] ? [] : ['À faire' => $todo]),
        ));
        $this->push->notify('rapport', 'Rapport de 8 h', $overdue ? count($overdue) . ' tâche(s) à faire : ' . implode(' ; ', $overdue) : 'Tout est OK, rien à faire.');
    }

    /** Coupe l'envoi de mails si plus de 10 mails en 2 minutes. */
    public function preventSpam(): void
    {
        $count = $this->logs->countMailsSince(new \DateTimeImmutable('-2 minutes'));
        if ($count > 10 && $this->status->isEnabled('mail')) {
            $this->status->set('mail', false);
            $message = sprintf('Spam Mail, %d mails envoyés depuis le %s. Envoi des mails désactivé.', $count, date('d/m/Y à H:i:s'));
            $this->push->notify('systeme', 'Anti-spam des mails', $message);
            $level = $this->push->level('systeme');
            $this->notifier->send(new MailMessage(
                MailMessage::toneOf($level), 'rappel', MailMessage::labelOf($level), 'Envoi des mails suspendu', 'Envoi des mails suspendu',
                $count . ' mails sont partis en 2 minutes : l’envoi est coupé pour ne pas remplir ta boîte.',
                boxes: ['À faire' => ['Regarde les alertes en cours, puis réactive les mails dans Configuration › Fonctions.']],
                button: 'Ouvrir la configuration', path: '/configuration#interrupteurs',
            ), true);
            $this->logs->log($message);
        }
    }

    /** @param array<string, mixed> $state */
    private function alert(array $state, ?\DateTimeImmutable $since, \DateTimeImmutable $now, bool $reminder = false): MailMessage
    {
        [$value, $note] = [null, ''];
        if ($state['path'] === Equipment::TEMPERATURE && in_array($state['value'], ['state_5', 'state_6', 'state_7'], true)) {
            [$min, $max] = [$this->degrees('temperature_min'), $this->degrees('temperature_max')];
            $note = match ($state['value']) {
                'state_5' => 'Minimum réglé : ' . $min . ' °C',
                'state_6' => 'Maximum réglé : ' . $max . ' °C',
                default => 'Entre ' . $min . ' et ' . $max . ' °C',
            };
            $value = $reminder ? $this->lastValue(MeasureRepository::WATER_TEMPERATURE, ' °C') : null; // sinon celle du message
        }

        return AlertTexts::mail($state, $this->push->level(AlertTexts::source($state)), $since, $now, $reminder, $value, $note);
    }

    private function degrees(string $setting): string
    {
        return str_replace('.', ',', (string)$this->config->getFloat($setting));
    }

    private static function count(int $n, string $word): string
    {
        return $n === 0 ? '' : $n . ' ' . $word . ($n > 1 ? 's' : '');
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        return is_string($value) && $value !== '' ? new \DateTimeImmutable($value) : null;
    }

    public function lastValue(string $table, string $suffix): string
    {
        $row = $this->measures->last($table);

        return str_replace('.', ',', (string)round((float)($row['value'] ?? 0), 2)) . $suffix;
    }
}
