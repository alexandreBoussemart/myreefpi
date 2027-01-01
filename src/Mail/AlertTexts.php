<?php

namespace App\Mail;

use App\Domain\AlertLevels;
use App\Domain\Equipment as E;

/**
 * Textes des mails d'alerte d'après l'état d'un équipement (core_config_state) : titre, explication, chose à faire.
 * Un état sans texte propre reprend son message d'origine (celui du tableau de bord), sans les mots techniques.
 *
 * @phpstan-type Text array{title: string, text: string, todo?: list<string>, box?: string, value?: string, note?: string, rows?: array<string, string>, button?: string, path?: string}
 */
final class AlertTexts
{
    /** états d'information (ni alerte ni retour à la normale) : pause, tâches coupées, désactivé, remplissage, avance du papier */
    private const INFO = ['*' => ['state_97', 'state_98', 'state_99'], E::OSMOLATEUR => ['state_3'], E::FILTRE_ROULEAU => ['state_3', 'state_4', 'state_5']];

    private const DOSING = ['button' => 'Voir les pompes doseuses', 'path' => '/pompes-doseuses'];
    private const ROLLER = ['button' => 'Voir le filtre à rouleau', 'path' => '/filtre-rouleau'];
    private const MONITORING = ['button' => 'Voir la surveillance', 'path' => '/monitoring'];

    /** état => textes qui ne dépendent pas du message */
    private const TEXTS = [
        E::TEMPERATURE => [
            'state_5' => ['title' => 'Eau trop froide', 'text' => 'La température est passée sous le minimum réglé.',
                'todo' => ['Vérifie que le chauffage (prise 5) est allumé et bien immergé.']],
            'state_6' => ['title' => 'Eau trop chaude', 'text' => 'La température est passée au-dessus du maximum réglé.',
                'todo' => ['Vérifie que le chauffage (prise 5) est coupé et rafraîchis la pièce.']],
            'state_7' => ['title' => 'Température de l’eau normale', 'text' => 'L’eau est revenue entre les limites réglées.'],
        ],
        E::CHAUFFAGE => [
            'state_1' => ['title' => 'Chauffage coupé par sécurité', 'text' => 'L’eau est trop chaude. Le chauffage se rallumera tout seul quand elle aura refroidi.',
                'todo' => ['Vérifie le réglage du thermostat du chauffage.']],
            'state_2' => ['title' => 'Chauffage de nouveau normal', 'text' => 'L’eau n’est plus trop chaude.'],
        ],
        E::FUITE => [
            'state_1' => ['title' => 'Fuite d’eau détectée', 'text' => 'Le détecteur a trouvé de l’eau au sol.',
                'todo' => ['Va voir tout de suite autour de l’aquarium et de la décante.']],
            'state_2' => ['title' => 'Plus de fuite détectée', 'text' => 'Le détecteur est sec.'],
        ],
        E::REFUGE_TROP_PLEIN => [
            'state_1' => ['title' => 'Refuge trop plein', 'text' => 'La pompe du refuge est coupée pour éviter un débordement.',
                'todo' => ['Vérifie l’écoulement du refuge : il est sans doute bouché.']],
            'state_2' => ['title' => 'Niveau du refuge normal', 'text' => 'Le refuge ne risque plus de déborder.'],
            'state_5' => ['title' => 'Pompe du refuge toujours coupée', 'text' => 'Le niveau est redescendu, mais la pompe ne se rallume pas toute seule.',
                'todo' => ['Débouche l’écoulement du refuge, puis rallume la pompe (prise 4).']],
        ],
        E::OSMOLATEUR => [
            'state_1' => ['title' => 'Niveau d’eau trop haut', 'text' => 'La pompe de l’osmolateur est coupée.',
                'todo' => ['Vérifie le niveau de la décante et les flotteurs de l’osmolateur.']],
            'state_2' => ['title' => 'Niveau d’eau normal', 'text' => 'L’osmolateur fonctionne normalement.'],
            'state_3' => ['title' => 'Remplissage en cours', 'text' => 'L’osmolateur ajoute de l’eau osmosée.'],
            'state_8' => ['title' => 'Remplissage trop long', 'text' => 'Le niveau n’a pas été atteint à temps : la pompe de l’osmolateur est coupée.',
                'todo' => ['Vérifie que la cuve d’eau osmosée n’est pas vide.', 'Regarde ensuite le tuyau et les flotteurs.']],
        ],
        E::ECUMEUR => [
            'state_1' => ['title' => 'Godet de l’écumeur plein', 'text' => 'L’écumeur est arrêté pour éviter un débordement.',
                'todo' => ['Vide et rince le godet. L’écumeur repart ensuite tout seul.']],
            'state_2' => ['title' => 'Godet de l’écumeur normal', 'text' => 'L’écumeur peut fonctionner.'],
        ],
        E::CUVE_OSMOSE => [
            'state_1' => ['title' => 'Cuve d’eau osmosée à remplir', 'text' => 'Le niveau de la réserve est bas.',
                'todo' => ['Remplis la cuve d’eau osmosée avant que l’osmolateur n’en manque.']],
            'state_2' => ['title' => 'Cuve d’eau osmosée remplie', 'text' => 'Le niveau de la réserve est bon.'],
        ],
        E::BAILLING => [
            'state_8' => ['title' => 'Réservoirs Bailling remplis', 'text' => 'Les trois niveaux sont bons.'],
        ],
        E::FILTRE_ROULEAU => [
            'state_1' => ['title' => 'Filtre à rouleau bloqué', 'text' => 'L’eau reste haute malgré plusieurs avances du papier.',
                'todo' => ['Vérifie que le rouleau de papier n’est ni vide ni coincé.']] + self::ROLLER,
            'state_2' => ['title' => 'Filtre à rouleau normal', 'text' => 'Le niveau d’eau du filtre est bon.'] + self::ROLLER,
            'state_3' => ['title' => 'Papier du filtre avancé', 'text' => 'Première avance : le niveau d’eau était haut.'] + self::ROLLER,
            'state_4' => ['title' => 'Papier du filtre avancé', 'text' => 'Deuxième avance : le niveau d’eau est encore haut.'] + self::ROLLER,
            'state_5' => ['title' => 'Papier du filtre avancé', 'text' => 'Troisième avance : le niveau d’eau est toujours haut.'] + self::ROLLER,
        ],
        E::DISQUE => [
            'state_1' => ['title' => 'Carte SD presque pleine', 'text' => 'MyReefPi risque de ne plus pouvoir enregistrer ses mesures.',
                'todo' => ['Fais de la place sur le Pi : sauvegardes (var/backup), journaux et anciennes images Docker.']] + self::MONITORING,
            'state_2' => ['title' => 'Espace disque normal', 'text' => 'La carte SD a de nouveau assez de place.'] + self::MONITORING,
        ],
        E::BIDONS => [
            'state_1' => ['title' => 'Bidon Balling bientôt vide', 'text' => 'Prépare de la solution pour les pompes doseuses.', 'box' => 'À remplir'] + self::DOSING,
            'state_2' => ['title' => 'Bidons Balling remplis', 'text' => 'Les pompes doseuses ont assez de solution.'] + self::DOSING,
        ],
        E::ROULEAU => [
            'state_1' => ['title' => 'Rouleau de papier bientôt fini', 'text' => 'Le filtre à rouleau n’a presque plus de papier.',
                'todo' => ['Prévois un rouleau neuf, puis enregistre son remplacement dans l’appli.']] + self::ROLLER,
            'state_2' => ['title' => 'Rouleau de papier remplacé', 'text' => 'Il reste assez de papier.'] + self::ROLLER,
        ],
        E::SANTE_PI => [
            'state_1' => ['title' => 'Alimentation du Raspberry trop faible', 'text' => 'La tension a baissé : risque de plantage et de carte SD abîmée.',
                'todo' => ['Vérifie le câble et l’alimentation (5,1 V et 3 A conseillés).']] + self::MONITORING,
            'state_2' => ['title' => 'Raspberry en bonne santé', 'text' => 'Son alimentation et sa température sont normales.'] + self::MONITORING,
            'state_3' => ['title' => 'Raspberry trop chaud', 'text' => 'Son processeur ralentit pour se protéger.',
                'todo' => ['Aère le boîtier et vérifie que le ventilateur tourne.']] + self::MONITORING,
        ],
        E::DOSAGE => [
            'state_1' => ['title' => 'Dose non versée', 'text' => 'Une pompe doseuse n’a pas pu verser toute sa dose.', 'box' => 'Ce qui s’est passé'] + self::DOSING,
            'state_2' => ['title' => 'Pompes doseuses normales', 'text' => 'Les doses sont de nouveau versées.'] + self::DOSING,
        ],
        E::NOURRISSAGE => [
            'state_2' => ['title' => 'Nourrisseurs normaux', 'text' => 'Les repas sont de nouveau distribués.', 'button' => 'Voir le nourrissage', 'path' => '/nourrissage'],
        ],
    ];

    /** @param array<string, mixed> $state */
    public static function isInfo(array $state): bool
    {
        return !$state['error'] && in_array($state['value'], [...self::INFO['*'], ...(self::INFO[$state['path']] ?? [])], true);
    }

    /**
     * Titre seul (liste des alertes d'un rapport).
     * @param array<string, mixed> $state
     */
    public static function title(array $state): string
    {
        return self::describe($state)['title'];
    }

    /**
     * Mail d'un nouvel état ou rappel d'une alerte toujours en cours.
     * @param array<string, mixed> $state ligne de core_config_state
     * @param string $level criticité réglée pour cet équipement
     * @param \DateTimeImmutable|null $since début de l'alerte (erreur en cours, ou qui vient de se terminer)
     */
    public static function mail(array $state, string $level, ?\DateTimeImmutable $since, \DateTimeImmutable $now, bool $reminder = false, ?string $value = null, string $note = ''): MailMessage
    {
        $t = self::describe($state);
        $value ??= $t['value'] ?? null;
        $note = $note !== '' ? $note : ($t['note'] ?? '');
        $title = $t['title'];
        $rows = $t['rows'] ?? [];
        $boxes = isset($t['todo']) && $t['todo'] !== [] ? [($t['box'] ?? 'À faire') => $t['todo']] : [];
        $button = $t['button'] ?? 'Voir l’aquarium';
        $path = $t['path'] ?? '/';
        $inSubject = $state['path'] === E::TEMPERATURE && $value !== null ? ' : ' . $value : '';

        if ($state['error']) {
            $start = $since ?? $now;
            if ($reminder) {
                return new MailMessage(MailMessage::toneOf($level), 'rappel', 'Alerte toujours en cours', 'Rappel : ' . self::lower($title) . ($inSubject !== '' ? ' (' . $value . ')' : ''), $title,
                    'Le problème signalé ' . (self::sameDay($start, $now) ? 'à ' : '') . AlertClock::moment($start, $now) . ' n’est pas réglé.',
                    $value, $note, ['Depuis' => AlertClock::duration($start, $now)] + $rows, $boxes, $button, $path);
            }

            return new MailMessage(MailMessage::toneOf($level), 'alerte', MailMessage::labelOf($level), $title . $inSubject, $title, $t['text'],
                $value, $note, ['Depuis' => AlertClock::moment($start, $now)] + $rows, $boxes, $button, $path);
        }
        if (self::isInfo($state)) {
            return new MailMessage(MailMessage::TECHNIQUE, 'info', 'Information', $title, $title, $t['text'], $value, $note, $rows, $boxes, $button, $path);
        }
        if ($since !== null) {
            return new MailMessage(MailMessage::NORMAL, 'ok', 'Retour à la normale', 'C’est réglé : ' . self::lower($title), $title, $t['text'],
                $value, $note, ['Durée de l’alerte' => AlertClock::duration($since, $now)] + $rows, $boxes, $button, $path);
        }

        return new MailMessage(MailMessage::NORMAL, 'ok', 'Tout va bien', $title, $title, $t['text'], $value, $note, $rows, $boxes, $button, $path);
    }

    /**
     * @param array<string, mixed> $state
     * @return Text
     */
    private static function describe(array $state): array
    {
        $path = (string)$state['path'];
        $value = (string)$state['value'];
        $message = trim((string)$state['message']);
        $label = (string)($state['label'] ?? '') ?: 'Aquarium';
        $known = self::TEXTS[$path][$value] ?? null;
        if (str_starts_with($path, 'controle')) {
            return self::task($path, $label, (bool)$state['error'], $message);
        }
        if ($known === null || str_contains($message, 'ERREUR GPIO')) {
            return self::generic($value, $label, (bool)$state['error'], $message);
        }

        /** @var Text $text */
        $text = self::details($path, $value, $message) + $known;

        return $text;
    }

    /**
     * Précisions tirées du message d'origine (valeurs mesurées).
     * @return array<string, mixed>
     */
    private static function details(string $path, string $value, string $message): array
    {
        $after = static fn(string $needle): string => str_contains($message, $needle) ? trim(substr((string)strstr($message, $needle), strlen($needle))) : '';
        $match = static fn(string $regex): ?string => preg_match($regex, $message, $m) ? $m[1] : null;

        return array_filter(match ($path . '/' . $value) {
            'temperature/state_5', 'temperature/state_6', 'temperature/state_7' => ['value' => $match('/(-?[\d.,]+ °C)$/')],
            'chauffage/state_1' => ['value' => ($v = $match('/(-?[\d.,]+) °C/')) === null ? null : $v . ' °C', 'note' => ($max = $match('/> (-?[\d.,]+) °C/')) === null ? null : 'Maximum réglé : ' . $max . ' °C'],
            'osmolateur/state_8' => ['rows' => ($s = $match('/plus de (\d+) secondes/')) === null ? null : ['Durée maximale' => $s . ' secondes']],
            'disque/state_1' => ['value' => $match('/à (\d+ %)/'), 'note' => $match('/\(([^()]* libres)\)/')],
            'bidons/state_1' => ['todo' => $after('bientôt vide : ') === '' ? null : explode(' ; ', $after('bientôt vide : '))],
            'rouleau/state_1' => ['rows' => $after('bientôt fini : ') === '' ? null : ['Il reste' => $after('bientôt fini : ')]],
            'sante_pi/state_1', 'sante_pi/state_3' => ['rows' => ($cpu = $match('/CPU ([\d,]+ °C)/')) === null ? null : ['Température du processeur' => $cpu]],
            'dosage/state_1' => ['todo' => $after('ERREUR - ') === '' ? null : [$after('ERREUR - ')]],
            default => [],
        }, static fn(mixed $v) => $v !== null);
    }

    /**
     * Contrôle d'une tâche automatique (controle_*).
     * @return Text
     */
    private static function task(string $path, string $label, bool $error, string $message): array
    {
        $name = trim((string)preg_replace('/^Cron\b/u', '', $label)) ?: trim(str_replace(['controle', '_'], ['', ' '], $path));
        $link = ['button' => 'Voir les tâches', 'path' => '/crons'];
        if ($path === 'controle' || $name === '') {
            return ['title' => $error ? 'Contrôle des tâches en erreur' : 'Contrôle des tâches normal', 'text' => $error ? 'MyReefPi ne peut plus vérifier que ses tâches tournent.' : 'Les tâches automatiques sont de nouveau surveillées.']
                + ($error ? ['todo' => [self::clean($message)], 'box' => 'Détail technique'] : []) + $link;
        }

        return ($error
            ? ['title' => "Tâche « {$name} » arrêtée", 'text' => 'Cette tâche automatique ne tourne plus.', 'todo' => ['Regarde sa dernière exécution et relance-la si besoin.']]
            : ['title' => "Tâche « {$name} » repartie", 'text' => 'Cette tâche automatique tourne normalement.']) + $link;
    }

    /**
     * État sans texte propre : panne du service GPIO, erreur d'une tâche, pause, désactivation.
     * @return Text
     */
    private static function generic(string $value, string $label, bool $error, string $message): array
    {
        if ($value === 'state_98') {
            return ['title' => 'Tâches automatiques coupées', 'text' => 'L’interrupteur général est coupé : plus rien n’est surveillé (' . $label . ').', 'button' => 'Ouvrir la configuration', 'path' => '/configuration'];
        }
        if ($value === 'state_97' || $value === 'state_99') {
            return ['title' => $label . ($value === 'state_97' ? ' : en pause' : ' : désactivé'), 'text' => $value === 'state_97' ? 'La reprise est automatique à la fin de la pause.' : 'Cette fonction n’est plus surveillée.'];
        }
        $detail = self::clean($message);
        if (str_contains($message, 'ERREUR GPIO')) {
            return ['title' => $label . ' : plus de réponse', 'text' => 'Le service GPIO ne répond pas : cet équipement n’est plus surveillé ni piloté.', 'todo' => [$detail], 'box' => 'Détail technique'] + self::MONITORING;
        }
        if ($error && preg_match('/niveaux? (.+) bas$/u', $message, $m) === 1) {
            return ['title' => 'Réservoir Bailling à remplir', 'text' => 'Niveau bas dans ' . (preg_match('/,| et /u', $m[1]) === 1 ? 'les réservoirs ' : 'le réservoir ') . $m[1] . '.', 'todo' => ['Prépare et remplis la solution.']];
        }
        if ($error) {
            return ['title' => $label . ' : erreur', 'text' => 'La surveillance de cet équipement ne fonctionne plus.', 'todo' => [$detail], 'box' => 'Détail technique'] + self::MONITORING;
        }

        return ['title' => $label . ' : état normal', 'text' => $detail . '.'];
    }

    /** « Cron écumeur - ERREUR - détail » → « Détail » */
    private static function clean(string $message): string
    {
        $parts = preg_split('/ - /u', $message) ?: [$message];
        $detail = count($parts) > 1 ? implode(' - ', array_slice($parts, str_contains($parts[1], 'ERREUR') && count($parts) > 2 ? 2 : 1)) : $message;

        return mb_strtoupper(mb_substr($detail, 0, 1)) . rtrim(mb_substr($detail, 1), ' .!');
    }

    private static function lower(string $title): string
    {
        return preg_match('/^(Bailling|Raspberry)/u', $title) === 1 ? $title : mb_strtolower(mb_substr($title, 0, 1)) . mb_substr($title, 1);
    }

    private static function sameDay(\DateTimeInterface $a, \DateTimeInterface $b): bool
    {
        return $a->format('Y-m-d') === $b->format('Y-m-d');
    }

    /**
     * Source d'alerte (criticité) d'un état.
     * @param array<string, mixed> $state
     */
    public static function source(array $state): string
    {
        return AlertLevels::sourceForPath((string)$state['path']);
    }
}
