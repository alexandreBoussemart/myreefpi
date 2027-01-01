<?php

namespace App\Command\Cron;

use App\Domain\Equipment;
use App\Mail\MailMessage;
use App\Service\Reminders;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('app:cron:rappel', "Mail quotidien (19h) : nourrissage du jour + entretiens en retard")]
final class RappelCommand extends Command
{
    public function __construct(private readonly CronTools $t, private readonly Reminders $reminders)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            if ($this->t->allDisabled() || !$this->t->status->isEnabled('cron_rappel')) {
                return Command::SUCCESS;
            }
            $food = array_values(Equipment::WEEKLY_FEEDING[date('D')]);
            $day = ['Sun' => 'dimanche', 'Mon' => 'lundi', 'Tue' => 'mardi', 'Wed' => 'mercredi', 'Thu' => 'jeudi', 'Fri' => 'vendredi', 'Sat' => 'samedi'][date('D')];
            $this->t->notifier->send(new MailMessage(
                MailMessage::A_FAIRE, 'taches', 'Rappel du soir', 'À ajouter ce soir : ' . mb_strtolower(implode(', ', $food)), 'À ajouter dans l’aquarium',
                'Le programme de ce ' . $day . '.', boxes: ['Ce soir' => $food], button: null,
            ));
            $this->t->push->notify('rappels', 'Rappel de 19 h', 'À ajouter aujourd\'hui : ' . implode(', ', Equipment::WEEKLY_FEEDING[date('D')]));
            $this->reminders->notifyOverdue();
        } catch (\Throwable $e) {
            $this->t->reportError('rappel', $e);

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
