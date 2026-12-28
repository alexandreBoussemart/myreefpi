<?php

namespace App\Twig;

use App\Command\Cron\RefugeEclairageCommand as Lighting;
use App\Repository\ConfigRepository;
use App\Service\DisabledFeatures;
use App\Service\Urgency;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class AppExtension extends AbstractExtension
{
    public function __construct(private readonly ConfigRepository $config, private readonly Urgency $urgency, private readonly DisabledFeatures $disabled)
    {
    }

    public function getFunctions(): array
    {
        return [
            // LED d'urgence virtuelle de la barre du haut (erreurs actives, To Do list)
            new TwigFunction('urgency', fn(): array => $this->urgency->status()),
            // fonctions désactivées (barre du haut)
            new TwigFunction('disabled_features', fn(): array => $this->disabled->all()),
            // plage d'éclairage du refuge (horloge jour/nuit de la barre du haut)
            new TwigFunction('lighting_period', function (): array {
                $start = Lighting::normalizeTime($this->config->getRaw('eclairage_refuge_debut'), Lighting::DEFAULT_START);
                $end = Lighting::normalizeTime($this->config->getRaw('eclairage_refuge_fin'), Lighting::DEFAULT_END);

                return ['start' => $start, 'end' => $end, 'on' => Lighting::isOnPeriod(new \DateTimeImmutable(), $start, $end)];
            }),
        ];
    }

    public function getFilters(): array
    {
        return [
            // "02/11/2026 à 21:45:12"
            new TwigFilter('date_fr', static fn($date) => $date ? self::toDate($date)->format('d/m/Y à H:i:s') : ''),
            // "02/11/2026"
            new TwigFilter('date_short', static fn($date) => $date ? self::toDate($date)->format('d/m/Y') : ''),
            // nombre à la française sans décimales inutiles : 25 → « 25 », 25.5 → « 25,5 », 1.25 → « 1,25 »
            new TwigFilter('num', static fn($value, int $decimals = 2) => self::number((float)$value, $decimals)),
            // corps HTML d'un mail enregistré (page Logs) : quelques balises de mise en forme, sans attribut sauf style
            new TwigFilter('mail_html', static fn(?string $html) => self::mailHtml((string)$html), ['is_safe' => ['html']]),
        ];
    }

    public static function number(float $value, int $decimals = 2): string
    {
        $formatted = number_format($value, $decimals, ',', ' ');

        return str_contains($formatted, ',') ? rtrim(rtrim($formatted, '0'), ',') : $formatted;
    }

    /**
     * Garde <p>, <br>, <ul>, <li>, <b>, <strong>, <span> et leur seul attribut style (couleur des messages) ; tout le reste
     * est retiré : strip_tags() seul laisserait passer onclick="…", onmouseover="…" sur les balises autorisées.
     */
    public static function mailHtml(string $html): string
    {
        $html = strip_tags($html, ['p', 'br', 'ul', 'li', 'b', 'strong', 'span']);

        return (string)preg_replace_callback('~<(/?)([a-z]+)\b([^>]*)>~i', static function (array $m): string {
            $tag = strtolower($m[2]);
            if ($m[1] === '/') {
                return '</' . $tag . '>';
            }
            $style = preg_match('~\sstyle\s*=\s*(["\'])(.*?)\1~is', $m[3], $s) && !preg_match('~url\s*\(|expression|javascript:~i', $s[2])
                ? ' style="' . htmlspecialchars($s[2], ENT_QUOTES) . '"'
                : '';

            return '<' . $tag . $style . '>';
        }, $html);
    }

    private static function toDate(\DateTimeInterface|string $date): \DateTimeInterface
    {
        return is_string($date) ? new \DateTimeImmutable($date) : $date;
    }
}
