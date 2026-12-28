<?php

namespace App\Domain;

/**
 * Criticité des alertes (notifications iPhone via ntfy) : niveaux, sources d'alerte et niveau par défaut de chacune.
 * Le niveau d'une source se règle dans Configuration › Notifications (table core_config_alert_level).
 */
final class AlertLevels
{
    /** niveau => [libellé, priorité ntfy (1 à 5), étiquette ntfy (emoji)] ; « aucune » : jamais envoyé sur l'iPhone */
    public const LEVELS = [
        'critique' => ['label' => 'Critique', 'priority' => 5, 'tag' => 'rotating_light'],
        'importante' => ['label' => 'Importante', 'priority' => 4, 'tag' => 'warning'],
        'info' => ['label' => 'Info', 'priority' => 3, 'tag' => 'information_source'],
        'aucune' => ['label' => 'Aucune', 'priority' => 0, 'tag' => ''],
    ];

    /** priorité ntfy d'un retour à la normale (basse) */
    public const RECOVERY_PRIORITY = 2;
    public const RECOVERY_TAG = 'white_check_mark';

    /** source => [libellé, niveau par défaut, description] */
    public const SOURCES = [
        'osmolateur' => ['label' => 'Osmolateur', 'default' => 'critique', 'help' => 'niveau trop haut, durée max. de remplissage, erreur GPIO'],
        'temperature' => ['label' => "Température de l'eau", 'default' => 'critique', 'help' => 'trop chaud, trop froid, sonde illisible'],
        'fuite' => ['label' => 'Détecteur de fuite', 'default' => 'critique', 'help' => 'eau détectée au sol'],
        'refuge_trop_plein' => ['label' => 'Trop-plein du refuge', 'default' => 'critique', 'help' => 'refuge sur le point de déborder, pompe du refuge coupée'],
        'dosage' => ['label' => 'Pompes doseuses', 'default' => 'critique', 'help' => 'dose refusée (non calibrée, trop longue), erreur de pompe'],
        'nourrissage' => ['label' => 'Nourrissage', 'default' => 'importante', 'help' => 'nourrisseur en erreur (GPIO)'],
        'chauffage' => ['label' => 'Sécurité chauffage', 'default' => 'critique', 'help' => 'chauffage coupé car eau trop chaude'],
        'bailling' => ['label' => 'Bailling', 'default' => 'importante', 'help' => 'réservoir bas'],
        'ecumeur' => ['label' => 'Écumeur', 'default' => 'importante', 'help' => 'godet plein, erreur GPIO'],
        'cuve_osmose' => ['label' => "Cuve d'eau osmosée", 'default' => 'importante', 'help' => 'cuve à remplir'],
        'filtre_rouleau' => ['label' => 'Filtre à rouleau', 'default' => 'importante', 'help' => 'rouleau vide ou bloqué'],
        'controles' => ['label' => 'Contrôle des crons', 'default' => 'importante', 'help' => 'une tâche automatique ne tourne plus'],
        'redemarrage' => ['label' => 'Redémarrage du Pi', 'default' => 'importante', 'help' => 'une seule notification quand tout est de nouveau en route (ou la liste de ce qui ne marche pas)'],
        'evaporation' => ['label' => "Appoint d'eau osmosée", 'default' => 'importante', 'help' => 'appoint anormalement élevé (fuite ?) ou nul (osmolateur ou flotteur bloqué ?)'],
        'disque' => ['label' => 'Espace disque', 'default' => 'importante', 'help' => 'carte SD du Pi remplie à 85 % ou plus'],
        'bidons' => ['label' => 'Bidons Balling', 'default' => 'importante', 'help' => 'bidon des pompes doseuses bientôt vide (niveau estimé)'],
        'rouleau' => ['label' => 'Rouleau du filtre', 'default' => 'importante', 'help' => 'rouleau de papier bientôt fini (avances comptées)'],
        'sante_pi' => ['label' => 'Santé du Pi', 'default' => 'importante', 'help' => 'alimentation trop faible (sous-tension) ou surchauffe du Raspberry'],
        'systeme' => ['label' => 'Système', 'default' => 'importante', 'help' => 'erreur de script, anti-spam des mails'],
        'rappels' => ['label' => "Rappels d'entretien", 'default' => 'info', 'help' => 'changement d\'eau, nettoyages, analyses, rappel de 19 h'],
        'rapport' => ['label' => 'Rapport de 8 h', 'default' => 'info', 'help' => 'résumé quotidien'],
    ];

    /** Source d'alerte d'un état (core_config_state.path). */
    public static function sourceForPath(string $path): string
    {
        return match (true) {
            str_starts_with($path, 'controle') => 'controles',
            isset(self::SOURCES[$path]) => $path,
            default => 'systeme',
        };
    }

    /** Rang d'un niveau (0 = aucune, 3 = critique) pour comparer au seuil d'envoi. */
    public static function rank(string $level): int
    {
        return ['aucune' => 0, 'info' => 1, 'importante' => 2, 'critique' => 3][$level] ?? 0;
    }
}
