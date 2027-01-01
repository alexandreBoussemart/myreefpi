<?php

namespace App\Command\Cron;

use App\Mail\MailMessage;
use App\Service\Backup;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand('app:cron:dump', 'Sauvegarde de la base et des fichiers de configuration (zip dans var/backup, 30 jours conservés) envoyée par mail')]
final class DumpCommand extends Command
{
    public function __construct(private readonly CronTools $t, private readonly Backup $backup)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            if ($this->t->allDisabled()) {
                return Command::SUCCESS;
            }
            $file = $this->backup->dump();
            $this->t->notifier->send(new MailMessage(
                MailMessage::TECHNIQUE, 'sauvegarde', 'Sauvegarde', 'Sauvegarde du ' . date('d/m/Y'), 'Sauvegarde de la nuit', 'Elle est en pièce jointe de ce mail.',
                rows: ['Base de données' => 'Incluse', 'Fichiers de réglages' => 'Inclus'],
                boxes: ['À savoir' => ['Le fichier contient des mots de passe : ne transfère pas ce mail.']],
                button: null,
            ), false, $file);
            $output->writeln($file);
        } catch (\Throwable $e) {
            $this->t->reportError('dump', $e);

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
