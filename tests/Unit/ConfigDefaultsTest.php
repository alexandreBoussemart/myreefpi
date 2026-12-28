<?php

namespace App\Tests\Unit;

use App\Repository\ConfigRepository;
use PHPUnit\Framework\TestCase;

final class ConfigDefaultsTest extends TestCase
{
    public function testDefaultWithUnitFromLabel(): void
    {
        self::assertSame('25 secondes', ConfigRepository::defaultLabel('temps_coupure_pompe_osmolateur', 'Sécurité : durée max. de remplissage (secondes)'));
        self::assertSame('23 °C', ConfigRepository::defaultLabel('temperature_min', "Température de l'eau minimale (°C)"));
        self::assertSame('25 minutes', ConfigRepository::defaultLabel('timer_ecumeur', "Durée de pause de l'écumeur"));
        self::assertNull(ConfigRepository::defaultLabel('inconnu', 'Autre'));
    }
}
