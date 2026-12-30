<?php

namespace App\Command\Cron;

use App\Domain\Equipment as E;
use App\Domain\Levels;
use App\Gpio\GpioException;
use App\Repository\OsmoFillRepository;
use App\Service\LevelSensors;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Osmolateur : lecture des flotteurs (double lecture à 0,5 s) et pilotage de la pompe pendant une minute.
 * Sécurités : pompe coupée en premier en cas d'erreur ; durée max. de remplissage (state_8) ;
 * pendant l'appoint après niveau atteint, le flotteur « trop haut » reste surveillé ;
 * côté service GPIO, la pompe est coupée si elle n'est plus confirmée (watchdog, config/gpio.json).
 */
#[AsCommand('app:cron:osmolateur', "Osmolateur : lecture des niveaux et pilotage de la pompe (toutes les 0,5 s pendant 1 minute)")]
final class OsmolateurCommand extends Command
{
    private const PUMP = 'pompe_osmolateur';

    public function __construct(private readonly CronTools $t, private readonly LevelSensors $sensors, private readonly OsmoFillRepository $fills)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            if ($this->t->skipEquipment(E::OSMOLATEUR, E::CONTROLE_OSMOLATEUR, 'Osmolateur')) {
                $this->t->relay->tryOff(self::PUMP);

                return Command::SUCCESS;
            }
            $maxPumpSeconds = $this->t->config->getBounded('temps_coupure_pompe_osmolateur');
            $topUpSeconds = $this->t->config->getBounded('temps_mini_pompe_osmolateur');
            $this->t->untilEndOfMinute(fn() => $this->tick($maxPumpSeconds, $topUpSeconds), 120, 0.5);
        } catch (\Throwable $e) {
            // la pompe d'abord : l'erreur peut venir de la BDD, l'enregistrer pourrait échouer à son tour
            $this->t->relay->tryOff(self::PUMP);
            try {
                $e instanceof GpioException
                    ? $this->t->states->set(E::OSMOLATEUR, 'state_6', true, 'Osmolateur - ERREUR GPIO - ' . $e->getMessage())
                    : $this->t->states->set(E::OSMOLATEUR, 'state_7', true, 'Cron osmolateur - ERREUR - ' . $e->getMessage());
            } catch (\Throwable) {
                // BDD indisponible : la sortie en erreur suffit (journal du planificateur)
            }
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /** Un passage : lecture des flotteurs, mise à jour de l'état, pompe allumée ou coupée. */
    public function tick(int $maxPumpSeconds, int $topUpSeconds): void
    {
        $before = $this->fillState();
        try {
            $this->pass($maxPumpSeconds, $topUpSeconds);
        } finally {
            $this->recordFill($before);
        }
    }

    /** @return array<string, mixed>|null état avant le passage (null si illisible : la mesure ne doit jamais gêner la sécurité) */
    private function fillState(): ?array
    {
        try {
            return $this->t->states->find(E::OSMOLATEUR);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Fin d'un remplissage (state_3 quitté, appoint compris) : durée enregistrée pour le suivi de l'évaporation.
     * @param array<string, mixed>|null $before
     */
    private function recordFill(?array $before): void
    {
        if (($before['value'] ?? null) !== 'state_3') {
            return;
        }
        try {
            if (($this->fillState()['value'] ?? 'state_3') === 'state_3') {
                return;
            }
            $seconds = time() - (new \DateTimeImmutable((string)$before['created_at']))->getTimestamp();
            if ($seconds > 0 && $seconds < 86400) {
                $this->fills->add($seconds, new \DateTimeImmutable());
            }
        } catch (\Throwable) {
            // suivi de l'évaporation seulement : jamais bloquant
        }
    }

    private function pass(int $maxPumpSeconds, int $topUpSeconds): void
    {
        if ($this->t->timers->has(E::OSMOLATEUR)) {
            $this->t->relay->off(self::PUMP);
            $this->t->activity->touch(E::CONTROLE_OSMOLATEUR);
            $this->t->states->set(E::OSMOLATEUR, 'state_97', false, 'Osmolateur - en pause');

            return;
        }
        $this->readLevels($topUpSeconds);
        $this->t->activity->touch(E::CONTROLE_OSMOLATEUR);

        if ($this->t->states->isIn(E::OSMOLATEUR, ['state_3']) && !$this->pumpRunningTooLong($maxPumpSeconds)) {
            $this->t->relay->on(self::PUMP);
        } else {
            $this->t->relay->off(self::PUMP);
        }
    }

    private function readLevels(int $topUpSeconds): void
    {
        $values = $this->sensors->readStable(Levels::OSMOLATEUR_INPUTS, 0.5);
        if ($values === null) {
            return; // niveau en mouvement : on relira au prochain passage
        }
        if (!$this->t->status->isEnabled('on_off_osmolateur')) {
            $this->t->states->set(E::OSMOLATEUR, 'state_5', true, 'Osmolateur - arrêté', true);

            return;
        }
        switch (Levels::osmolateur($values)) {
            case Levels::OSMO_TROP_HAUT:
                $this->t->relay->off(self::PUMP);
                $this->t->states->set(E::OSMOLATEUR, 'state_1', true, "Osmolateur - ERREUR - niveau d'eau trop haut");
                break;
            case Levels::OSMO_OK:
                if ($this->t->states->isIn(E::OSMOLATEUR, ['state_3']) && !$this->topUp($topUpSeconds)) {
                    break; // trop haut pendant l'appoint : état déjà mis à jour
                }
                $this->t->states->set(E::OSMOLATEUR, 'state_2', false, "Osmolateur - niveau d'eau OK");
                break;
            default:
                if (!$this->t->states->isIn(E::OSMOLATEUR, ['state_8'])) {
                    $this->t->states->set(E::OSMOLATEUR, 'state_3', false, 'Osmolateur - remplissage en cours');
                }
        }
    }

    /**
     * Appoint : la pompe continue $seconds secondes après le niveau atteint, en surveillant le flotteur « trop haut ».
     * @return bool false si le niveau trop haut a été atteint (pompe coupée, état state_1)
     */
    private function topUp(int $seconds): bool
    {
        $end = microtime(true) + $seconds;
        while (microtime(true) < $end) {
            if ((int)$this->sensors->read(['osmolateur_trop_haut'])['osmolateur_trop_haut'] === 1) {
                $this->t->relay->off(self::PUMP);
                $this->t->states->set(E::OSMOLATEUR, 'state_1', true, "Osmolateur - ERREUR - niveau d'eau trop haut");

                return false;
            }
            $this->t->relay->on(self::PUMP); // renouvelle la commande (watchdog du service GPIO)
            usleep(250_000);
        }

        return true;
    }

    /** Sécurité : remplissage (state_3) depuis plus de $maxPumpSeconds secondes => erreur state_8. */
    private function pumpRunningTooLong(int $maxPumpSeconds): bool
    {
        $state = $this->t->states->find(E::OSMOLATEUR);
        if ($state === null || $state['value'] !== 'state_3') {
            return true;
        }
        $since = new \DateTimeImmutable($state['created_at']);
        if ($since > new \DateTimeImmutable()) {
            // horloge revenue en arrière (Pi sans pile, redémarré) : la durée max. ne serait jamais atteinte, on compte à partir de maintenant
            $this->t->states->touch((int)$state['id']);

            return false;
        }
        if ($since > new \DateTimeImmutable("-{$maxPumpSeconds} seconds")) {
            return false;
        }
        $this->t->states->set(E::OSMOLATEUR, 'state_8', true, "Osmolateur - ERREUR - pompe allumée plus de {$maxPumpSeconds} secondes");

        return true;
    }
}
