<?php

namespace App\Domain;

/**
 * Codes utilisés dans core_config_status / core_config_state / last_activity / timer.
 */
final class Equipment
{
    public const OSMOLATEUR = 'osmolateur';
    public const ECUMEUR = 'ecumeur';
    public const BAILLING = 'bailling';
    public const CUVE_OSMOSE = 'cuve_osmose';
    public const CHAUFFAGE = 'chauffage';
    public const FILTRE_ROULEAU = 'filtre_rouleau';
    public const FUITE = 'fuite';
    public const REFUGE_TROP_PLEIN = 'refuge_trop_plein';
    public const DISQUE = 'disque';
    public const BIDONS = 'bidons';
    public const ROULEAU = 'rouleau';
    public const SANTE_PI = 'sante_pi';
    public const DOSAGE = 'dosage';
    public const NOURRISSAGE = 'nourrissage';
    public const TEMPERATURE = 'temperature';
    public const TEMPERATURE_AIR = 'temperature_air';
    public const TEMPERATURE_RPI = 'temperature_rpi';

    public const CONTROLE_ECUMEUR = 'controle_ecumeur';
    public const CONTROLE_BAILLING = 'controle_bailling';
    public const CONTROLE_OSMOLATEUR = 'controle_osmolateur';
    public const CONTROLE_TEMPERATURE = 'controle_temperature';
    public const CONTROLE_CUVE_OSMOSE = 'controle_cuve_osmose';
    public const CONTROLE_FILTRE_ROULEAU = 'controle_filtre_rouleau';
    public const CONTROLE_FUITE = 'controle_fuite';
    public const CONTROLE_REFUGE_TROP_PLEIN = 'controle_refuge_trop_plein';
    public const CONTROLE_DOSAGE = 'controle_dosage';
    public const CONTROLE_NOURRISSAGE = 'controle_nourrissage';

    /** contrôle => message d'erreur si l'équipement ne s'est pas manifesté depuis 1 minute */
    public const CONTROLES = [
        self::CONTROLE_BAILLING => 'Cron - ERREUR - script bailling',
        self::CONTROLE_ECUMEUR => 'Cron - ERREUR - script écumeur',
        self::CONTROLE_OSMOLATEUR => 'Cron - ERREUR - script osmolateur',
        self::CONTROLE_TEMPERATURE => 'Cron - ERREUR - script température',
        self::CONTROLE_CUVE_OSMOSE => 'Cron - ERREUR - script cuve eau osmosée',
        self::CONTROLE_FILTRE_ROULEAU => 'Cron - ERREUR - script filtre à rouleau',
        self::CONTROLE_FUITE => 'Cron - ERREUR - script détecteur de fuite',
        self::CONTROLE_REFUGE_TROP_PLEIN => 'Cron - ERREUR - script trop-plein du refuge',
        self::CONTROLE_DOSAGE => 'Cron - ERREUR - script pompes doseuses',
        self::CONTROLE_NOURRISSAGE => 'Cron - ERREUR - script nourrissage',
    ];

    public const DISABLE_ALL_CRON = 'disable_all_cron';


    public const BRASSAGE = 'brassage';
    public const REMONTEE = 'remontee';

    /** équipements pouvant être mis en pause (timer, durée : réglage timer_<type>) => libellé ; tous mis en pause par « Changement d'eau » */
    public const PAUSABLE = [
        self::ECUMEUR => "L'écumeur",
        self::OSMOLATEUR => "L'osmolateur",
        self::BRASSAGE => 'Le brassage',
        self::REMONTEE => 'La pompe de remontée',
        self::FILTRE_ROULEAU => 'Le filtre à rouleau',
    ];

    /** effet de chaque pause (bulle du bouton « Changement d'eau » de l'accueil) */
    public const PAUSE_EFFECTS = [
        self::ECUMEUR => 'prise de l\'écumeur coupée',
        self::OSMOLATEUR => 'aucun remplissage d\'eau osmosée',
        self::BRASSAGE => 'pompes de brassage 1 et 2 coupées',
        self::REMONTEE => 'pompe de remontée coupée',
        self::FILTRE_ROULEAU => 'aucune avance du papier',
    ];

    /** pauses qui coupent directement des prises (sans cron d'équipement) : type => relais coupés s'ils sont allumés, rallumés à la fin */
    public const PAUSE_RELAYS = [
        self::BRASSAGE => ['brassage_1', 'brassage_2'],
        self::REMONTEE => ['pompe_remontee'],
    ];

    /**
     * Relais (noms de config/gpio.json, dans l'ordre des relais) : prises 1 à 7 des rallonges (relais 1 à 7) puis
     * appareils 12 V sur l'alimentation commune (relais 8 à 15, circuit « 12v » dans gpio.json).
     * dashboard = false : pas de bouton sur l'accueil ni la page Relais (pompes doseuses, nourrisseurs : pages dédiées).
     * label, icon (Font Awesome 4), auto = ce qui pilote la prise automatiquement (un changement manuel peut être annulé),
     * free = prise non attribuée (pilotable à la main, hors des pauses brassage et nourrissage),
     * switch = interrupteur que le bouton de la prise bascule à la place du relais (le cron allume / coupe selon lui).
     */
    public const RELAYS = [
        'brassage_1' => ['label' => 'Pompe de brassage 1', 'icon' => 'fa-refresh'],
        'brassage_2' => ['label' => 'Pompe de brassage 2', 'icon' => 'fa-refresh'],
        'brassage_3' => ['label' => 'Prise 3 (non attribuée)', 'icon' => 'fa-plug', 'free' => true], // ex-pompe de brassage 3, relais toujours câblé
        'pompe_refuge' => ['label' => 'Pompe du refuge', 'icon' => 'fa-recycle', 'auto' => 'coupée si le refuge déborde (flotteur trop-plein)'],
        'chauffage' => ['label' => 'Chauffage', 'icon' => 'fa-fire', 'auto' => 'coupé si l\'eau dépasse la température max.'],
        'ecumeur' => ['label' => 'Écumeur', 'icon' => 'fa-filter', 'auto' => 'cron écumeur', 'switch' => 'on_off_ecumeur'],
        'pompe_remontee' => ['label' => 'Pompe de remontée', 'icon' => 'fa-arrow-circle-up'],
        'pompe_osmolateur' => ['label' => 'Pompe osmolateur', 'icon' => 'fa-tint', 'auto' => 'cron osmolateur', 'dc12v' => true],
        'refuge_eclairage' => ['label' => 'Éclairage refuge', 'icon' => 'fa-leaf', 'auto' => 'plage horaire du refuge', 'dc12v' => true],
        'moteur_filtre_rouleau' => ['label' => 'Moteur filtre à rouleau', 'icon' => 'fa-film', 'auto' => 'avance du papier quand le niveau monte ; allumé à la main, coupé au bout de 3 s', 'dc12v' => true],
        'dose_1' => ['label' => 'Pompe doseuse 1', 'icon' => 'fa-eyedropper', 'auto' => 'programmation des pompes doseuses', 'dc12v' => true, 'dashboard' => false],
        'dose_2' => ['label' => 'Pompe doseuse 2', 'icon' => 'fa-eyedropper', 'auto' => 'programmation des pompes doseuses', 'dc12v' => true, 'dashboard' => false],
        'dose_3' => ['label' => 'Pompe doseuse 3', 'icon' => 'fa-eyedropper', 'auto' => 'programmation des pompes doseuses', 'dc12v' => true, 'dashboard' => false],
        'nourrisseur' => ['label' => 'Nourrisseur poissons', 'icon' => 'fa-cutlery', 'auto' => 'programmation du nourrissage', 'dc12v' => true, 'dashboard' => false],
        'nourrisseur_coraux' => ['label' => 'Nourrisseur coraux', 'icon' => 'fa-pagelines', 'auto' => 'programmation du nourrissage', 'dc12v' => true, 'dashboard' => false],
    ];

    /**
     * Prises sans relais, toujours alimentées : n° de prise => appareil.
     * @var array<int, array{name: string, label: string, icon: string}>
     */
    public const DIRECT_SOCKETS = [
        8 => ['name' => 'eclairage_decante', 'label' => 'Éclairage décante', 'icon' => 'fa-lightbulb-o'],
        9 => ['name' => 'eclairage_aquarium', 'label' => 'Éclairage aquarium', 'icon' => 'fa-sun-o'],
        10 => ['name' => 'alimentation_raspberry', 'label' => 'Alimentation Raspberry', 'icon' => 'fa-power-off'],
    ];

    public static function relayLabel(string $relay): string
    {
        return self::RELAYS[$relay]['label'] ?? $relay;
    }

    /**
     * Rappels hebdomadaires (mail quotidien + calendrier du dashboard ; « poisson » placé aux créneaux du nourrisseur des
     * poissons). Nourriture des coraux : nourrisseur des coraux (créneaux lundi et jeudi à 19 h 30 par défaut, migration 047).
     */
    public const WEEKLY_FEEDING = [
        'Mon' => ['poisson' => 'Nourriture poisson', 'bacterie' => 'Bactérie'],
        'Tue' => ['poisson' => 'Nourriture poisson'],
        'Wed' => ['poisson' => 'Nourriture poisson'],
        'Thu' => ['poisson' => 'Nourriture poisson'],
        'Fri' => ['poisson' => 'Nourriture poisson'],
        'Sat' => ['poisson' => 'Nourriture poisson'],
        'Sun' => ['poisson' => 'Nourriture poisson'],
    ];

    public const FEEDING_COLORS = [
        'poisson' => '#3a87ad',
        'coraux' => '#E74C3C',
        'bacterie' => '#9B59B6',
    ];
}
