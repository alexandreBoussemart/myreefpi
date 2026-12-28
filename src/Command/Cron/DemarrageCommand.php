<?php

namespace App\Command\Cron;

use App\Gpio\GpioClient;
use App\Gpio\GpioException;
use App\Service\Pauses;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Redémarrage du Raspberry (coupure de courant…) ou du service GPIO : au démarrage, le service met tous les relais au repos
 * (prises NC alimentées : brassage, remontée ; NO coupées). Ce cron le détecte (heure de démarrage du Pi d'après /proc/uptime,
 * du service GPIO d'après « ping »), le signale (journal, puis notification unique de mise en route, source « redemarrage ») et recoupe les prises des
 * pauses en cours (pause brassage / remontée, changement d'eau, mode nourrissage). Dernières heures connues : var/state/demarrage.json.
 */
#[AsCommand('app:cron:demarrage', 'Détecte un redémarrage du Pi ou du service GPIO, alerte et réapplique les pauses')]
final class DemarrageCommand extends Command
{
    /** écart toléré entre deux calculs de l'heure de démarrage (s) */
    private const TOLERANCE = 90;

    /** @var \Closure(): ?float heure de démarrage du Pi (epoch) */
    private \Closure $bootTime;

    public function __construct(
        private readonly CronTools $t,
        private readonly GpioClient $gpio,
        private readonly Pauses $pauses,
        private readonly string $varDir,
        ?\Closure $bootTime = null,
    ) {
        parent::__construct();
        $this->bootTime = $bootTime ?? static function (): ?float {
            $uptime = @file_get_contents('/proc/uptime');

            return $uptime === false ? null : time() - (float)explode(' ', $uptime)[0];
        };
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->tick();
        } catch (GpioException $e) {
            $output->writeln($e->getMessage()); // les crons d'équipement alertent déjà

            return Command::FAILURE;
        } catch (\Throwable $e) {
            $this->t->reportError('demarrage', $e);

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /** @return string|null message du redémarrage (null : rien de nouveau) */
    public function tick(): ?string
    {
        $file = $this->varDir . '/state/demarrage.json';
        $known = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
        $boot = ($this->bootTime)();
        $gpio = $this->gpio->started(); // service injoignable : exception, les crons d'équipement alertent déjà
        $current = ['boot' => $boot, 'gpio' => $gpio];
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0775, true);
        }
        file_put_contents($file, json_encode($current));
        if ($known === []) {
            return null; // première exécution : référence enregistrée
        }

        $piRestarted = $boot !== null && isset($known['boot']) && abs($boot - (float)$known['boot']) > self::TOLERANCE;
        $gpioRestarted = $gpio !== null && isset($known['gpio']) && abs($gpio - (float)$known['gpio']) > 1;
        if (!$piRestarted && !$gpioRestarted) {
            return null;
        }

        $at = (new \DateTimeImmutable('@' . (int)($piRestarted ? $boot : $gpio)))->setTimezone(new \DateTimeZone(date_default_timezone_get()));
        $title = $piRestarted ? 'Redémarrage du Raspberry' : 'Redémarrage du service GPIO';
        $message = sprintf(
            '%s à %s%s : les prises ont repris leur état de repos (brassage, remontée et chauffage allumés, appareils 12 V coupés).',
            $title,
            $at->format('H:i'),
            $piRestarted ? ' (coupure de courant ?)' : '',
        );
        $cut = $this->pauses->reapply(new \DateTimeImmutable());
        if ($cut !== []) {
            $message .= ' Pauses en cours réappliquées : ' . implode(', ', array_map([\App\Domain\Equipment::class, 'relayLabel'], $cut)) . ' recoupées.';
        }
        $this->t->logs->log($message);
        $this->t->startup->restarted($message); // notification unique quand tout est en route (Mail\StartupReport)

        return $message;
    }
}
