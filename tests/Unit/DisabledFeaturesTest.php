<?php

namespace App\Tests\Unit;

use App\Service\DisabledFeatures;
use PHPUnit\Framework\TestCase;

final class DisabledFeaturesTest extends TestCase
{
    public function testListsOnlyFeaturesThatAreOff(): void
    {
        $labels = array_column(DisabledFeatures::labels([
            ['name' => 'fuite', 'value' => 0, 'label' => 'Surveillance du détecteur de fuite'],
            ['name' => 'nourrissage', 'value' => 0, 'label' => 'Nourrissage automatique'],
            ['name' => 'dosage', 'value' => 1, 'label' => 'Dosage automatique'],
            ['name' => 'force_turn_on_eclairage', 'value' => 0, 'label' => 'Allumer maintenant'],
            ['name' => 'disable_all_cron', 'value' => 0, 'label' => 'Pause'],
        ]), 0);
        self::assertSame(['Nourrisseurs automatiques', 'Surveillance du détecteur de fuite'], $labels);
    }

    public function testGlobalPauseComesFirst(): void
    {
        $labels = DisabledFeatures::labels([['name' => 'mail', 'value' => 0, 'label' => ''], ['name' => 'disable_all_cron', 'value' => 1, 'label' => '']]);
        self::assertSame(['Toutes les tâches automatiques (en pause)', "Mails d'alerte"], array_column($labels, 0));
    }
}
