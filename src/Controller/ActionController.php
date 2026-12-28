<?php

namespace App\Controller;

use App\Domain\Equipment as E;
use App\Gpio\GpioException;
use App\Repository\LogRepository;
use App\Repository\MeasureRepository;
use App\Repository\StatusRepository;
use App\Service\Pauses;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Actions du dashboard : interrupteurs rapides, pauses, changements d'eau. */
final class ActionController extends AbstractController
{
    public function __construct(private readonly LogRepository $logs)
    {
    }

    /** AJAX : interrupteur « Activer l'osmolateur » (l'écumeur se met en marche / s'arrête depuis sa prise). */
    #[Route('/actions-rapides', name: 'quick_actions', methods: ['POST'])]
    public function quickActions(Request $request, StatusRepository $status): Response
    {
        $status->set('on_off_osmolateur', $request->request->has('on_off_osmolateur'));
        $this->logs->log('Actions rapides : osmolateur ' . ($request->request->has('on_off_osmolateur') ? 'en marche' : 'arrêté'));

        return new Response('ok');
    }

    #[Route('/pause/{type}', name: 'timer_pause', requirements: ['type' => 'ecumeur|osmolateur|brassage|remontee|filtre_rouleau'], methods: ['POST'])]
    public function pause(string $type, Pauses $pauses): Response
    {
        $this->pauseOne($type, $pauses);

        return $this->redirectToRoute('dashboard');
    }

    #[Route('/reprise/{type}', name: 'timer_resume', requirements: ['type' => 'ecumeur|osmolateur|brassage|remontee|filtre_rouleau'], methods: ['POST'])]
    public function resume(string $type, Pauses $pauses): Response
    {
        try {
            $pauses->resume($type);
            $this->notify(E::PAUSABLE[$type] . " n'est plus en pause.");
        } catch (GpioException $e) {
            $this->addFlash('error', E::PAUSABLE[$type] . ' : reprise impossible, service GPIO injoignable (' . $e->getMessage() . '). Nouvel essai automatique à la fin de la pause.');
        }

        return $this->redirectToRoute('dashboard');
    }

    /** Changement d'eau : pause de tous les équipements (écumeur, osmolateur, brassage, pompe de remontée, filtre à rouleau). */
    #[Route('/pause-changement-eau', name: 'timer_water_change', methods: ['POST'])]
    public function waterChangePause(Pauses $pauses): Response
    {
        $messages = [];
        foreach (array_keys(E::PAUSABLE) as $type) {
            if ($message = $this->pauseOne($type, $pauses, false)) {
                $messages[] = $message;
            }
        }
        $this->logs->log("Timer changement d'eau activé : " . implode(' ', $messages));

        return $this->redirectToRoute('dashboard');
    }

    #[Route('/changement-eau', name: 'water_change_add', methods: ['POST'])]
    public function addWaterChange(Request $request, MeasureRepository $measures): Response
    {
        $value = str_replace(',', '.', (string)$request->request->get('value'));
        if (!is_numeric($value) || (float)$value <= 0) {
            $this->addFlash('error', 'Volume invalide.');

            return $this->redirectToRoute('dashboard');
        }
        $measures->add(MeasureRepository::WATER_CHANGES, (float)$value);
        $this->notify("Le changement d'eau a été sauvegardé.");

        return $this->redirectToRoute('dashboard');
    }

    #[Route('/changement-eau/{id}/supprimer', name: 'water_change_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteWaterChange(int $id, MeasureRepository $measures): Response
    {
        $measures->deleteWaterChange($id);
        $this->notify("Le changement d'eau a été supprimé.");

        return $this->redirectToRoute('logs');
    }

    /** Page Logs : supprime toutes les lignes d'un bloc (journal, mails ou changements d'eau), pas seulement celles affichées. */
    #[Route('/logs/vider/{block}', name: 'logs_clear', requirements: ['block' => 'journal|mails|changements-eau'], methods: ['POST'])]
    public function clearLogs(string $block, MeasureRepository $measures): Response
    {
        [$count, $label] = match ($block) {
            'journal' => [$this->logs->clear(), 'Journal vidé'],
            'mails' => [$this->logs->clearMails(), 'Log des mails vidé'],
            default => [$measures->clearWaterChanges(), "Historique des changements d'eau vidé"],
        };
        $message = sprintf('%1$s : %2$d ligne%3$s supprimée%3$s.', $label, $count, $count > 1 ? 's' : '');
        $this->addFlash('success', $message);
        if ($block !== 'journal') { // le journal qu'on vient de vider reste vide
            $this->logs->log($message);
        }

        return $this->redirectToRoute('logs');
    }

    /** Met $type en pause ; message affiché (et journalisé si $log), null si la prise n'a pas pu être coupée. */
    private function pauseOne(string $type, Pauses $pauses, bool $log = true): ?string
    {
        try {
            $until = $pauses->pause($type, new \DateTimeImmutable());
        } catch (GpioException $e) {
            $this->addFlash('error', E::PAUSABLE[$type] . ' : pause impossible, service GPIO injoignable (' . $e->getMessage() . ').');

            return null;
        }
        $message = E::PAUSABLE[$type] . match ($type) {
            E::BRASSAGE => ' est coupé',
            E::REMONTEE => ' est coupée',
            default => ' a été mis en pause',
        } . " jusqu'à " . $until->format('H:i') . '.';
        $log ? $this->notify($message) : $this->addFlash('success', $message);

        return $message;
    }

    /** Confirmation à l'écran et dans le journal (pas de mail : réservé aux alertes, rappels et rapport). */
    private function notify(string $message): void
    {
        $this->addFlash('success', $message);
        $this->logs->log($message);
    }
}
