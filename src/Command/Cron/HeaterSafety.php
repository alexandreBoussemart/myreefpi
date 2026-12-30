<?php

namespace App\Command\Cron;

use App\Domain\Equipment as E;
use App\Gpio\GpioException;
use App\Service\RelayTest;

/**
 * Sécurité chauffage (appelée par app:cron:temperature à chaque mesure valide) : relais du chauffage coupé
 * au-dessus de « temperature_max », rallumé sous « temperature_max − HYSTERESIS » uniquement s'il avait été
 * coupé par cette sécurité (un arrêt manuel n'est jamais annulé). États (path « chauffage ») :
 * state_1 coupé (erreur, mail), state_2 en marche, state_3 erreur GPIO, state_4 erreur GPIO alors qu'il était coupé par la
 * sécurité (à rallumer quand l'eau aura refroidi), state_99 sécurité désactivée.
 */
final class HeaterSafety
{
    public const RELAY = 'chauffage';
    public const STATUS = 'securite_chauffage';
    /** écart sous le seuil avant de rallumer : évite que le relais claque autour de la température max. */
    public const HYSTERESIS = 0.5;

    public function __construct(private readonly CronTools $t)
    {
    }

    public function apply(float $temperature): void
    {
        if ($this->t->timers->has(RelayTest::timer(self::RELAY))) {
            return; // test direct depuis la page Relais (5 min) : la sécurité reprend à la mesure suivante
        }
        $cutBySafety = $this->t->states->isIn(E::CHAUFFAGE, ['state_1', 'state_4']);
        try {
            if (!$this->t->status->isEnabled(self::STATUS)) {
                if ($cutBySafety) {
                    $this->t->relay->on(self::RELAY); // désactivation : on rend le chauffage tel qu'il était
                }
                $this->t->states->set(E::CHAUFFAGE, 'state_99', false, 'Chauffage - sécurité température désactivée');

                return;
            }
            $max = $this->t->config->getFloat('temperature_max');
            if ($max <= 0) {
                return; // seuil non réglé : on ne touche à rien
            }
            $display = number_format($temperature, 2, ',', '');
            if ($temperature > $max) {
                $this->t->relay->off(self::RELAY); // à chaque mesure : même rallumé à la main, il est recoupé
                $this->t->states->set(E::CHAUFFAGE, 'state_1', true, sprintf('Chauffage - ERREUR - coupé, eau trop chaude (%s °C > %s °C)', $display, $max));
            } elseif ($cutBySafety && $temperature <= $max - self::HYSTERESIS) {
                $this->t->relay->on(self::RELAY);
                $this->t->states->set(E::CHAUFFAGE, 'state_2', false, sprintf('Chauffage - rallumé, eau revenue à %s °C', $display));
            } elseif (!$cutBySafety) {
                $this->t->states->set(E::CHAUFFAGE, 'state_2', false, 'Chauffage - température sous le seuil');
            } elseif ($this->t->states->isIn(E::CHAUFFAGE, ['state_4'])) {
                $this->t->relay->off(self::RELAY); // service GPIO revenu (prise remise au repos, donc allumée) : coupé jusqu'au seuil de rallumage
                $this->t->states->set(E::CHAUFFAGE, 'state_1', true, sprintf('Chauffage - ERREUR - toujours coupé, eau encore à %s °C', $display));
            }
        } catch (GpioException $e) {
            $cutBySafety
                ? $this->t->states->set(E::CHAUFFAGE, 'state_4', true, 'Chauffage - ERREUR GPIO (coupé par la sécurité) - ' . $e->getMessage())
                : $this->t->states->set(E::CHAUFFAGE, 'state_3', true, 'Chauffage - ERREUR GPIO - ' . $e->getMessage());
        }
    }
}
