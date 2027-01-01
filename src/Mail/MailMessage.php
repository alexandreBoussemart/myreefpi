<?php

namespace App\Mail;

/** Contenu d'un mail, mis en page par MailRenderer. Couleur (ton) et pictogramme selon le type de notification. */
final class MailMessage
{
    public const CRITIQUE = 'rouge';
    public const IMPORTANTE = 'orange';
    public const NORMAL = 'vert';
    public const RAPPORT = 'bleu';
    public const A_FAIRE = 'violet';
    public const TECHNIQUE = 'gris';

    /** ton => [bandeau et bouton, fond clair, texte sur fond clair, fond sombre, texte sur fond sombre] */
    public const TONES = [
        self::CRITIQUE => ['#C22F2A', '#FDECEA', '#9B1F1B', '#3A1E22', '#FFC9C4'],
        self::IMPORTANTE => ['#B45309', '#FEF1E0', '#8A3F05', '#38270F', '#FFD3A1'],
        self::NORMAL => ['#1F7A6E', '#E3F4F1', '#155C53', '#123530', '#A5E6DB'],
        self::RAPPORT => ['#0B6E99', '#E2F2F9', '#085372', '#0E3448', '#A9DDF3'],
        self::A_FAIRE => ['#6A4BA3', '#F0EBF9', '#513684', '#2C2346', '#D6C6F5'],
        self::TECHNIQUE => ['#4A6272', '#EAF0F3', '#374B58', '#1F3542', '#C7D8E2'],
    ];

    /**
     * @param key-of<self::TONES> $tone
     * @param string $icon pictogramme : public/build/img/mail/<icon>.png
     * @param string $label type de notification, en haut du bandeau
     * @param array<string, string> $rows lignes libellé => valeur
     * @param array<string, list<string>> $boxes encarts titre => points (un seul point : affiché sans puce)
     * @param string|null $button texte du bouton (affiché si l'adresse de l'appli est connue, cf. AppAddress)
     */
    public function __construct(
        public readonly string $tone,
        public readonly string $icon,
        public readonly string $label,
        public readonly string $subject,
        public readonly string $title,
        public readonly string $text,
        public readonly ?string $value = null,
        public readonly string $valueNote = '',
        public readonly array $rows = [],
        public readonly array $boxes = [],
        public readonly ?string $button = 'Voir l’aquarium',
        public readonly string $path = '/',
    ) {
    }

    /**
     * Ton d'une alerte d'après sa criticité (Configuration › Notifications).
     * @return key-of<self::TONES>
     */
    public static function toneOf(string $level): string
    {
        return match ($level) {
            'critique' => self::CRITIQUE,
            'importante' => self::IMPORTANTE,
            default => self::RAPPORT,
        };
    }

    public static function labelOf(string $level): string
    {
        return match ($level) {
            'critique' => 'Alerte critique',
            'importante' => 'Alerte importante',
            default => 'Information',
        };
    }
}
