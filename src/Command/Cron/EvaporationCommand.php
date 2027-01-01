<?php

namespace App\Command\Cron;

use App\Domain\Equipment as E;
use App\Mail\MailMessage;
use App\Service\Evaporation;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Chaque matin (cron_task « 50 7 * * * ») : appoint d'eau osmosée de la veille comparé aux 14 jours précédents. */
#[AsCommand('app:cron:evaporation', "Alerte si l'appoint d'eau osmosée de la veille est anormal (trop élevé ou nul)")]
final class EvaporationCommand extends Command
{
    public function __construct(private readonly CronTools $t, private readonly Evaporation $evaporation)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            if ($this->t->allDisabled() || !$this->t->status->isEnabled(E::OSMOLATEUR)) {
                return Command::SUCCESS;
            }
            $message = $this->evaporation->check(new \DateTimeImmutable('yesterday'));
            if ($message !== null) {
                $this->t->logs->log($message);
                $this->t->notifier->trySend(new MailMessage(
                    MailMessage::toneOf($level = $this->t->push->level('evaporation')), 'alerte', MailMessage::labelOf($level),
                    'Appoint d’eau osmosée anormal', 'Appoint d’eau anormal', $message,
                ));
                $this->t->push->notify('evaporation', "Appoint d'eau osmosée", $message);
                $output->writeln($message);
            }
        } catch (\Throwable $e) {
            $this->t->reportError('evaporation', $e);

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
