<?php

namespace App\Mail;

use App\Domain\AlertLevels;
use App\Domain\Equipment;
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
            $color = $state['error'] ? "color: red; text-transform: uppercase" : 'color: green;';
            $mailed = $this->notifier->trySend($state['message'], sprintf("<p style='%s'>%s</p>", $color, htmlspecialchars($state['message'])));
            $pushed = $this->push->notify(AlertLevels::sourceForPath((string)$state['path']), (string)($state['label'] ?: 'Aquarium'), (string)$state['message'], !$state['error']);
            if (!$mailed && !$pushed && ($this->notifier->failed() || $this->push->failed())) {
                $this->undelivered[(int)$state['id']] = (string)$state['value'];
                continue;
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
                $this->notifier->send($message, "<p style='color: red; text-transform: uppercase'>" . htmlspecialchars($message) . '</p>');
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
        $content = "<p style='color:green;text-transform:none;'>Cron - contrôle 8h - OK</p>";
        $content .= '<p>Dernière température enregistrée : ' . $this->lastValue(MeasureRepository::WATER_TEMPERATURE, ' °C') . '</p>';
        $overdue = $this->reminders->todo();
        if ($overdue) {
            $content .= '<p>RAPPEL À FAIRE :</p><ul>';
            foreach ($overdue as $message) {
                $content .= '<li>' . htmlspecialchars($message) . '</li>';
            }
            $content .= '</ul>';
        }
        $this->notifier->send('Cron - contrôle 8h - OK', $content);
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
            $this->notifier->send('Erreur - Spam mail', '<p style="color: red;">' . $message . '</p>', true);
            $this->logs->log($message);
        }
    }

    public function lastValue(string $table, string $suffix): string
    {
        $row = $this->measures->last($table);

        return str_replace('.', ',', (string)round((float)($row['value'] ?? 0), 2)) . $suffix;
    }
}
