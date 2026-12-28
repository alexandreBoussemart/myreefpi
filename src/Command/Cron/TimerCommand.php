<?php

namespace App\Command\Cron;

use App\Domain\Equipment as E;
use App\Service\Pauses;
use App\Service\RelayTest;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('app:cron:timer', 'Fin des pauses : rallume le brassage / la pompe de remontée et supprime les pauses échues')]
final class TimerCommand extends Command
{
    public function __construct(private readonly CronTools $t, private readonly Pauses $pauses, private readonly RelayTest $tests)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            // vérifié toutes les 5 s : les pompes repartent à l'heure. Même si toutes les tâches sont en pause
            // (interrupteur général) : la fin d'une pause demandée à la main rallume les pompes qu'elle a coupées.
            $this->t->untilEndOfMinute(function () {
                foreach ($this->tests->finish(new \DateTimeImmutable()) as $relay) {
                    $this->t->logs->log(E::relayLabel($relay) . ' : fin du test de la prise, automatisme repris.');
                }
                foreach ($this->pauses->resumeExpired(new \DateTimeImmutable()) as $type) {
                    $this->t->logs->log(E::PAUSABLE[$type] . ' : fin de la pause.');
                }
            }, 12, 5);
        } catch (\Throwable $e) {
            $this->t->reportError('timer', $e);

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
