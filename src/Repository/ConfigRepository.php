<?php

namespace App\Repository;

use Doctrine\DBAL\Connection;

/** Table core_config_value : paramètres modifiables depuis la page Configuration. */
final class ConfigRepository
{
    /** Bornes des réglages numériques sensibles : nom => [min, max, valeur par défaut si absente ou invalide] */
    public const BOUNDS = [
        'temps_coupure_pompe_osmolateur' => [5, 600, 25],
        'temps_mini_pompe_osmolateur' => [0, 60, 10],
        'temps_moteur_filtre_rouleau' => [1, 60, 5],
        'delai_niveau_filtre_rouleau' => [0, 600, 20],
        'duree_amorcage_pompes' => [1, 120, 15],
    ];

    /** Valeurs d'origine affichées dans les bulles d'aide de Configuration (les réglages bornés viennent de BOUNDS). */
    private const DEFAULTS = [
        'check_changement_eau' => '14', 'check_clean_refuge' => '45', 'check_clean_ecumeur' => '30', 'check_clean_pompes' => '350', 'check_analyse_eau' => '10',
        'temperature_min' => '23', 'temperature_max' => '27', 'temps_rappel_mail' => '-45 minutes', 'debit_pompe_osmolateur' => '10',
        'timer_ecumeur' => '25 minutes', 'timer_osmolateur' => '25 minutes', 'timer_brassage' => '25 minutes', 'timer_remontee' => '25 minutes', 'timer_filtre_rouleau' => '25 minutes',
        'eclairage_refuge_debut' => '22:30', 'eclairage_refuge_fin' => '10:00', 'eclairage_aquarium_debut' => '10:00', 'eclairage_aquarium_fin' => '22:00',
    ];

    /** Valeur par défaut d'un réglage, avec l'unité donnée entre parenthèses dans son libellé (« 25 secondes », « 23 °C »). */
    public static function defaultLabel(string $name, string $label): ?string
    {
        $value = isset(self::BOUNDS[$name]) ? (string)self::BOUNDS[$name][2] : (self::DEFAULTS[$name] ?? null);
        if ($value === null) {
            return null;
        }

        return $value . (preg_match('/\(([^()]+)\)\s*$/u', $label, $m) ? ' ' . $m[1] : '');
    }

    public function __construct(private readonly Connection $db)
    {
    }

    public function getRaw(string $name): ?string
    {
        $value = $this->db->fetchOne('SELECT `value` FROM `core_config_value` WHERE `name` = ?', [$name]);

        return $value === false ? null : (string)$value;
    }

    public function getInt(string $name, int $default = 0): int
    {
        $value = $this->getRaw($name);

        return $value === null ? $default : (int)$value;
    }

    public function getFloat(string $name, float $default = 0.0): float
    {
        $value = $this->getRaw($name);

        return $value === null ? $default : (float)$value;
    }

    /** Valeur entière bornée (ConfigRepository::BOUNDS) : défaut si absente ou hors bornes, pour qu'une sécurité ne soit jamais désactivée. */
    public function getBounded(string $name): int
    {
        [$min, $max, $default] = self::BOUNDS[$name];
        $value = $this->getRaw($name);
        if ($value === null || !is_numeric($value) || (int)$value < $min || (int)$value > $max) {
            return $default;
        }

        return (int)$value;
    }

    /** Valeur décimale bornée (ConfigRepository::BOUNDS), au dixième : défaut si absente ou hors bornes. */
    public function getBoundedFloat(string $name): float
    {
        [$min, $max, $default] = self::BOUNDS[$name];
        $value = str_replace(',', '.', (string)$this->getRaw($name));
        if (!is_numeric($value) || (float)$value < $min || (float)$value > $max) {
            return (float)$default;
        }

        return round((float)$value, 1);
    }

    public function set(string $name, string $value): void
    {
        $this->db->executeStatement('UPDATE `core_config_value` SET `value` = ? WHERE `name` = ?', [$value, $name]);
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->db->fetchAllAssociative('SELECT * FROM `core_config_value` ORDER BY `groupe`, `id`');
    }
}
