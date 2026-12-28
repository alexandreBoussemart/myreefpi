<?php

namespace App\Command\Cron;

use App\Repository\MeasureRepository;
use App\Repository\FilterRollRepository;
use App\Repository\OsmoFillRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Purge automatique (chaque nuit, cron_task « 15 3 * * * ») : mesures de température et journaux de plus de RETENTION_DAYS jours,
 * comme le bouton « Purger » de la page Configuration. Limite la taille de la base et l'usure de la carte SD.
 */
#[AsCommand('app:cron:purge', 'Purge automatique des mesures de température et des journaux de plus de 30 jours (chaque nuit)')]
final class PurgeCommand extends Command
{
    public const RETENTION_DAYS = 30;
    public const FILLS_RETENTION_DAYS = 400;
    public const ADVANCES_RETENTION_DAYS = 400;

    public function __construct(private readonly CronTools $t, private readonly MeasureRepository $measures, private readonly OsmoFillRepository $fills, private readonly FilterRollRepository $roll)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            if ($this->t->allDisabled()) {
                return Command::SUCCESS;
            }
            $this->measures->purgeOlderThan(new \DateTimeImmutable('-' . self::RETENTION_DAYS . ' days'));
            $this->fills->purgeOlderThan(new \DateTimeImmutable('-' . self::FILLS_RETENTION_DAYS . ' days')); // suivi de l'évaporation : plus d'un an
            $this->roll->purgeAdvancesOlderThan(new \DateTimeImmutable('-' . self::ADVANCES_RETENTION_DAYS . ' days')); // filtre à rouleau
            $this->t->logs->log(sprintf('Purge automatique : mesures et journaux de plus de %d jours supprimés', self::RETENTION_DAYS));
        } catch (\Throwable $e) {
            $this->t->reportError('purge', $e);

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
