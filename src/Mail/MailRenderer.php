<?php

namespace App\Mail;

use App\Service\AppAddress;
use Symfony\Component\Mime\Email;
use Twig\Environment;

/** Mise en page commune de tous les mails (templates/mail/layout.html.twig), version texte et résumé pour la page Logs. */
final class MailRenderer
{
    private const IMAGES = __DIR__ . '/../../public/build/img/mail/';

    public function __construct(private readonly Environment $twig, private readonly AppAddress $address)
    {
    }

    /** Corps du mail : HTML, texte seul et images jointes dans le message (affichées sans accès au Pi). */
    public function fill(Email $email, MailMessage $mail): Email
    {
        return $email
            ->subject($mail->subject)
            ->text($this->text($mail))
            ->html($this->html($mail))
            ->embedFromPath(self::IMAGES . 'poisson.png', 'poisson', 'image/png')
            ->embedFromPath(self::IMAGES . $mail->icon . '.png', 'picto', 'image/png');
    }

    public function html(MailMessage $mail): string
    {
        $html = $this->twig->render('mail/layout.html.twig', [
            'mail' => $mail,
            'colors' => MailMessage::TONES[$mail->tone],
            'url' => $mail->button === null ? null : $this->address->url($mail->path),
        ]);

        return self::spaces($html);
    }

    public function text(MailMessage $mail): string
    {
        $parts = [$mail->title, $mail->text];
        if ($mail->value !== null) {
            $parts[] = $mail->value . ($mail->valueNote !== '' ? ' (' . $mail->valueNote . ')' : '');
        }
        foreach ($mail->rows as $label => $value) {
            $parts[] = $label . ' : ' . $value;
        }
        foreach ($mail->boxes as $title => $items) {
            $parts[] = $title . " :\n" . implode("\n", array_map(static fn(string $item) => '- ' . $item, $items));
        }
        $url = $mail->button === null ? null : $this->address->url($mail->path);
        if ($url !== null) {
            $parts[] = $mail->button . ' : ' . $url;
        }

        return implode("\n\n", $parts);
    }

    /** Résumé enregistré dans log_mail (balises gardées par le filtre Twig mail_html). */
    public function summary(MailMessage $mail): string
    {
        $e = static fn(string $text): string => htmlspecialchars($text);
        $html = sprintf(
            '<p><span style="background: %s; color: #fff; border-radius: 6px; padding: 1px 8px">%s</span></p><p>%s</p>',
            MailMessage::TONES[$mail->tone][0],
            $e($mail->label),
            $e($mail->text . ($mail->value !== null ? ' ' . $mail->value . '.' : '')),
        );
        foreach ($mail->boxes as $title => $items) {
            $html .= '<p>' . $e($title) . ' :</p><ul>' . implode('', array_map(static fn(string $item) => '<li>' . $e($item) . '</li>', $items)) . '</ul>';
        }

        return $html;
    }

    /** Espaces insécables de la typographie française (pas de « : » ni de « °C » seul en début de ligne). */
    private static function spaces(string $html): string
    {
        $nbsp = "\u{00A0}";

        return (string)preg_replace(['/(?<=[^\s:;{}]) (?=(?:[:;!?»](?:\s|<)|°C|%(?:[\s<,)]|$)))/u', '/« /u'], [$nbsp, '«' . $nbsp], $html);
    }
}
