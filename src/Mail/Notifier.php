<?php

namespace App\Mail;

use App\Config\AppConfig;
use App\Repository\LogRepository;
use App\Repository\MailConfigRepository;
use App\Repository\StatusRepository;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Envoi des alertes par mail. Si le statut "mail" est désactivé, le mail est seulement
 * enregistré dans log_mail (sauf $force).
 * SMTP : réglages de la page Configuration (core_config_mail), sinon ceux de config.json.
 */
final class Notifier
{
    private ?Mailer $mailer = null;
    private ?string $mailerDsn = null;
    private bool $failed = false;

    public function __construct(
        private readonly AppConfig $config,
        private readonly StatusRepository $status,
        private readonly LogRepository $logs,
        private readonly MailConfigRepository $mailConfig,
        private readonly MailRenderer $renderer,
    ) {
    }

    /** @return bool true si le mail est parti (false : envoi désactivé, seulement enregistré) */
    public function send(MailMessage $mail, bool $force = false, ?string $attachment = null): bool
    {
        if (!$force && !$this->status->isEnabled('mail')) {
            $this->logs->logMail($mail->subject, $this->renderer->summary($mail));

            return false;
        }

        $settings = $this->settings();
        $email = $this->email($settings, $mail);
        if ($attachment !== null) {
            $email->attachFromPath($attachment);
        }

        $this->mailer($settings->dsn())->send($email);
        $this->logs->logMail($mail->subject, $this->renderer->summary($mail));

        return true;
    }

    /**
     * Envoie sans jamais lever d'exception (l'erreur est loguée, cf. failed()).
     * @return bool true si le mail est parti
     */
    public function trySend(MailMessage $mail, bool $force = false): bool
    {
        $this->failed = false;
        try {
            return $this->send($mail, $force);
        } catch (\Throwable $e) {
            $this->failed = true;
            $this->logs->log('Mail - ERREUR - ' . $e->getMessage());

            return false;
        }
    }

    /** Le dernier trySend() a échoué (réseau, SMTP), par opposition à un envoi désactivé. @phpstan-impure */
    public function failed(): bool
    {
        return $this->failed;
    }

    /**
     * Mail de test avec les réglages donnés (même non enregistrés), quel que soit l'interrupteur « mail ».
     * @throws \Throwable erreur SMTP (connexion, authentification…)
     */
    public function sendTest(MailSettings $settings): void
    {
        $mail = new MailMessage(MailMessage::TECHNIQUE, 'mail', 'Mail de test', 'Test réussi : les mails fonctionnent', 'Les mails fonctionnent',
            'Ce test a été envoyé depuis la page Configuration.', rows: [
                'Envoyé le' => date('d/m/Y à G \h i'),
                'Serveur' => $settings->host . ', port ' . $settings->port,
                'Chiffrement' => MailSettings::ENCRYPTIONS[$settings->encryption] ?? $settings->encryption,
            ]);
        $transport = Transport::fromDsn($settings->dsn());
        if ($transport instanceof SmtpTransport && ($stream = $transport->getStream()) instanceof SocketStream) {
            $stream->setTimeout(15); // ne pas bloquer la page une minute sur un serveur injoignable
        }
        (new Mailer($transport))->send($this->email($settings, $mail));
        $this->logs->logMail($mail->subject, $this->renderer->summary($mail));
    }

    /** Réglages en vigueur : page Configuration si le serveur y est renseigné, sinon config.json. */
    public function settings(): MailSettings
    {
        return $this->mailConfig->find() ?? $this->jsonSettings();
    }

    /** true si les réglages viennent de la page Configuration (false : config.json). */
    public function isConfiguredInInterface(): bool
    {
        return $this->mailConfig->find() !== null;
    }

    private function jsonSettings(): MailSettings
    {
        $smtp = $this->config->smtp();

        return MailSettings::fromJson($this->config->mailerDsn(), $smtp['mail'], $smtp['name'] ?? '', $this->config->mailTo());
    }

    private function email(MailSettings $settings, MailMessage $mail): Email
    {
        return $this->renderer->fill((new Email())
            ->from(new Address($settings->fromEmail, $settings->fromName))
            ->to(...$settings->recipients()), $mail);
    }

    /** Transport mis en cache tant que les réglages ne changent pas (les crons tournent longtemps). */
    private function mailer(string $dsn): Mailer
    {
        if ($this->mailer === null || $this->mailerDsn !== $dsn) {
            $this->mailer = new Mailer(Transport::fromDsn($dsn));
            $this->mailerDsn = $dsn;
        }

        return $this->mailer;
    }
}
