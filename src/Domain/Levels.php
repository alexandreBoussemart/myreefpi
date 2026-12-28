<?php

namespace App\Domain;

/**
 * Interprétation des capteurs de niveau (entrées pull-up : 1 = contact ouvert, 0 = contact fermé).
 * Les valeurs reçues sont déjà remises dans le sens par défaut (App\Service\LevelSensors applique le réglage
 * « sens » de la page Capteurs). Fonctions pures, testées dans tests/Unit/LevelsTest.php. Noms d'entrées : config/gpio.json.
 */
final class Levels
{
    public const ECUMEUR_INPUTS = ['ecumeur_godet'];
    public const OSMOLATEUR_INPUTS = ['osmolateur_trop_haut', 'osmolateur_niveau_ok'];
    public const BAILLING_INPUTS = ['bailling_1', 'bailling_2', 'bailling_3'];
    public const CUVE_OSMOSE_INPUTS = ['cuve_osmose'];
    public const FILTRE_ROULEAU_INPUTS = ['filtre_rouleau'];
    public const FUITE_INPUTS = ['fuite'];
    public const REFUGE_TROP_PLEIN_INPUTS = ['refuge_trop_plein'];

    /**
     * Capteurs de niveau (page Capteurs) : libellé, état normal, état d'alerte et valeur brute qui signale l'alerte
     * dans le sens par défaut (0 = contact fermé, 1 = contact ouvert).
     */
    public const SENSORS = [
        'osmolateur_niveau_ok' => ['label' => 'Osmolateur : niveau OK', 'ok' => 'Niveau atteint', 'alert' => 'Remplissage nécessaire', 'alert_raw' => 0],
        'osmolateur_trop_haut' => ['label' => 'Osmolateur : niveau trop haut', 'ok' => 'Niveau normal', 'alert' => 'Niveau trop haut', 'alert_raw' => 1],
        'cuve_osmose' => ['label' => "Cuve d'eau osmosée", 'ok' => 'Niveau OK', 'alert' => 'Niveau bas', 'alert_raw' => 0],
        'fuite' => ['label' => 'Détecteur de fuite', 'ok' => 'Sec', 'alert' => 'Fuite détectée', 'alert_raw' => 0],
        'refuge_trop_plein' => ['label' => 'Refuge : trop-plein', 'ok' => 'Niveau normal', 'alert' => 'Niveau trop haut', 'alert_raw' => 0],
        'filtre_rouleau' => ['label' => 'Filtre à rouleau : niveau', 'ok' => 'Niveau normal', 'alert' => 'Niveau trop haut (papier encrassé)', 'alert_raw' => 0],
        'ecumeur_godet' => ['label' => 'Écumeur : godet', 'ok' => 'Godet OK', 'alert' => 'Godet trop plein', 'alert_raw' => 0],
        'bailling_1' => ['label' => 'Bailling : capteur 1', 'ok' => 'Niveau OK', 'alert' => 'Niveau bas', 'alert_raw' => 0],
        'bailling_2' => ['label' => 'Bailling : capteur 2', 'ok' => 'Niveau OK', 'alert' => 'Niveau bas', 'alert_raw' => 0],
        'bailling_3' => ['label' => 'Bailling : capteur 3', 'ok' => 'Niveau OK', 'alert' => 'Niveau bas', 'alert_raw' => 0],
    ];

    public const OSMO_TROP_HAUT = 'trop_haut';
    public const OSMO_OK = 'ok';
    public const OSMO_REMPLISSAGE = 'remplissage';

    /** Combinaison bailling 1/2/3 (1 = niveau OK) => [état, erreur, message] */
    private const BAILLING = [
        '111' => ['state_8', false, 'Bailling - OK'],
        '011' => ['state_1', true, 'Bailling - ERREUR - niveau 1 bas'],
        '001' => ['state_2', true, 'Bailling - ERREUR - niveau 1 et 2 bas'],
        '010' => ['state_3', true, 'Bailling - ERREUR - niveau 1 et 3 bas'],
        '100' => ['state_4', true, 'Bailling - ERREUR - niveau 2 et 3 bas'],
        '000' => ['state_5', true, 'Bailling - ERREUR - niveau 1, 2 et 3 bas'],
        '101' => ['state_6', true, 'Bailling - ERREUR - niveau 2 bas'],
        '110' => ['state_7', true, 'Bailling - ERREUR - niveau 3 bas'],
    ];

    /**
     * @param array<string, int> $values
     * @return array{0: string, 1: bool, 2: string}
     */
    public static function bailling(array $values): array
    {
        $key = implode('', array_map(static fn(string $input) => (string)(int)$values[$input], self::BAILLING_INPUTS));

        return self::BAILLING[$key];
    }

    /**
     * @param array<string, int> $values
     * @return array{0: string, 1: bool, 2: string}
     */
    public static function ecumeur(array $values): array
    {
        return (int)$values['ecumeur_godet'] === 0
            ? ['state_1', true, 'Écumeur - ERREUR - niveau godet trop haut']
            : ['state_2', false, 'Écumeur - niveau godet OK'];
    }

    /**
     * Température de l'eau par rapport aux seuils (la valeur reste en dernière partie : remplacée dans les rappels).
     * @return array{0: string, 1: bool, 2: string}
     */
    public static function temperature(float $value, float $min, float $max): array
    {
        $display = str_replace('.', ',', (string)$value) . ' °C';

        return match (true) {
            $value < $min => ['state_5', true, 'Température - ERREUR - eau trop froide - ' . $display],
            $value > $max => ['state_6', true, 'Température - ERREUR - eau trop chaude - ' . $display],
            default => ['state_7', false, 'Température - OK - ' . $display],
        };
    }

    /**
     * Cuve d'eau osmosée (réserve de l'osmolateur).
     * @param array<string, int> $values
     * @return array{0: string, 1: bool, 2: string}
     */
    public static function cuveOsmose(array $values): array
    {
        return (int)$values['cuve_osmose'] === 0
            ? ['state_1', true, "Cuve eau osmosée - ERREUR - niveau bas, cuve à remplir"]
            : ['state_2', false, 'Cuve eau osmosée - niveau OK'];
    }

    /**
     * Détecteur de fuite (contact sec : fermé = eau détectée, sens réglable page Capteurs).
     * @param array<string, int> $values
     * @return array{0: string, 1: bool, 2: string}
     */
    public static function fuite(array $values): array
    {
        return (int)$values['fuite'] === 0
            ? ['state_1', true, 'Détecteur de fuite - ERREUR - fuite détectée !']
            : ['state_2', false, 'Détecteur de fuite - sec'];
    }

    /**
     * Refuge : true si le flotteur anti-débordement est déclenché (contact fermé, sens réglable page Capteurs).
     * @param array<string, int> $values
     */
    public static function refugeTropPlein(array $values): bool
    {
        return (int)$values['refuge_trop_plein'] === 0;
    }

    /**
     * Filtre à rouleau : true si le niveau est trop haut (papier encrassé).
     * @param array<string, int> $values
     */
    public static function filtreRouleauHigh(array $values): bool
    {
        return (int)$values['filtre_rouleau'] === 0;
    }

    /** @param array<string, int> $values @return self::OSMO_* */
    public static function osmolateur(array $values): string
    {
        return match (true) {
            (int)$values['osmolateur_trop_haut'] === 1 => self::OSMO_TROP_HAUT,
            (int)$values['osmolateur_niveau_ok'] === 1 => self::OSMO_OK,
            default => self::OSMO_REMPLISSAGE,
        };
    }
}
