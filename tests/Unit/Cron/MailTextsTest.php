<?php

namespace App\Tests\Unit\Cron;

use App\Domain\Equipment as E;
use App\Domain\Levels;
use App\Mail\AlertClock;
use App\Mail\AlertTexts;
use App\Mail\MailMessage;
use App\Service\AppAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;

/** Textes, couleurs et mise en page des mails. */
final class MailTextsTest extends CronTestCase
{
    /** @return iterable<string, array{string, string, bool, string, string, string}> état, valeur, erreur, message => titre, extrait du mail */
    public static function states(): iterable
    {
        $rows = [
            [E::TEMPERATURE, ...Levels::temperature(19.25, 23, 27), 'Eau trop froide', '19,25 °C'],
            [E::TEMPERATURE, ...Levels::temperature(28.5, 23, 27), 'Eau trop chaude', '28,5 °C'],
            [E::TEMPERATURE, ...Levels::temperature(24, 23, 27), 'Température de l’eau normale', '24 °C'],
            [E::TEMPERATURE, 'state_2', true, 'Cron température - ERREUR - format du fichier incorrect (x)', 'Libellé : erreur', 'Format du fichier incorrect (x)'],
            [E::CHAUFFAGE, 'state_1', true, 'Chauffage - ERREUR - coupé, eau trop chaude (28,1 °C > 27 °C)', 'Chauffage coupé par sécurité', 'Maximum réglé : 27 °C'],
            [E::CHAUFFAGE, 'state_1', true, 'Chauffage - ERREUR - toujours coupé, eau encore à 27,2 °C', 'Chauffage coupé par sécurité', '27,2 °C'],
            [E::CHAUFFAGE, 'state_3', true, 'Chauffage - ERREUR GPIO - Service GPIO injoignable', 'Libellé : plus de réponse', 'Service GPIO injoignable'],
            [E::OSMOLATEUR, 'state_8', true, 'Osmolateur - ERREUR - pompe allumée plus de 25 secondes', 'Remplissage trop long', '25 secondes'],
            [E::BAILLING, ...Levels::bailling(['bailling_1' => 0, 'bailling_2' => 1, 'bailling_3' => 0]), 'Réservoir Bailling à remplir', 'les réservoirs 1 et 3'],
            [E::BAILLING, ...Levels::bailling(['bailling_1' => 1, 'bailling_2' => 0, 'bailling_3' => 1]), 'Réservoir Bailling à remplir', 'le réservoir 2'],
            [E::DISQUE, 'state_1', true, 'Espace disque - ERREUR - carte SD remplie à 87 % (12,3 Go libres) : vider var/backup', 'Carte SD presque pleine', '12,3 Go libres'],
            [E::BIDONS, 'state_1', true, 'Bidons des pompes doseuses - ERREUR - bientôt vide : Balling 1 : 300 ml restants ; Balling 2 : 90 ml restants', 'Bidon Balling bientôt vide', '- Balling 2 : 90 ml restants'],
            [E::ROULEAU, 'state_1', true, 'Rouleau du filtre - ERREUR - bientôt fini : environ 2,1 m de papier (40 avances), 3 jours', 'Rouleau de papier bientôt fini', 'environ 2,1 m'],
            [E::SANTE_PI, 'state_1', true, 'Santé du Pi - ERREUR - sous-tension en ce moment : alimentation trop faible, CPU 51,2 °C', 'Alimentation du Raspberry trop faible', '51,2 °C'],
            [E::DOSAGE, 'state_1', true, 'Pompes doseuses - ERREUR - Balling 1 : pompe non calibrée, aucune dose possible.', 'Dose non versée', 'Balling 1 : pompe non calibrée'],
            [E::ECUMEUR, 'state_97', false, 'Écumeur - en pause', 'Libellé : en pause', 'reprise est automatique'],
            [E::CONTROLE_ECUMEUR, 'state_2', true, E::CONTROLES[E::CONTROLE_ECUMEUR], 'Tâche « Libellé » arrêtée', 'ne tourne plus'],
            ['controle', 'state_2', true, 'Cron contrôle - ERREUR - base absente', 'Contrôle des tâches en erreur', 'Base absente'],
        ];
        foreach ($rows as $row) {
            yield $row[0] . ' ' . $row[3] => $row;
        }
    }

    #[DataProvider('states')]
    public function testEveryAlertHasAClearText(string $path, string $value, bool $error, string $message, string $title, string $extract): void
    {
        $mail = AlertTexts::mail(['path' => $path, 'value' => $value, 'error' => $error, 'message' => $message, 'label' => str_starts_with($path, 'controle_') ? 'Cron Libellé' : 'Libellé'], 'critique', null, new \DateTimeImmutable());
        self::assertSame($title, $mail->title);
        $text = $this->renderer()->text($mail);
        self::assertStringContainsString($extract, $text);
        self::assertDoesNotMatchRegularExpression('/ERREUR|state_/', $mail->subject . $text);
        self::assertSame($error, $mail->tone === MailMessage::CRITIQUE);
    }

    public function testColorFollowsTheLevelAndTheKindOfNotification(): void
    {
        $now = new \DateTimeImmutable('2027-01-01 16:25');
        $since = new \DateTimeImmutable('2027-01-01 14:05');
        $error = ['path' => E::ECUMEUR, 'value' => 'state_1', 'error' => 1, 'message' => 'x', 'label' => 'Écumeur'];
        $ok = ['value' => 'state_2', 'error' => 0] + $error;
        $pause = ['value' => 'state_97', 'error' => 0] + $error;
        self::assertSame(MailMessage::CRITIQUE, AlertTexts::mail($error, 'critique', $since, $now)->tone);
        self::assertSame(MailMessage::IMPORTANTE, AlertTexts::mail($error, 'importante', $since, $now)->tone);
        self::assertSame('14 h 05', AlertTexts::mail($error, 'importante', $since, $now)->rows['Depuis']);

        $reminder = AlertTexts::mail($error, 'importante', $since, $now, true);
        self::assertSame('Rappel : godet de l’écumeur plein', $reminder->subject);
        self::assertSame('Le problème signalé à 14 h 05 n’est pas réglé.', $reminder->text);
        self::assertSame('2 h 20', $reminder->rows['Depuis']);

        $solved = AlertTexts::mail($ok, 'critique', $since, $now);
        self::assertSame([MailMessage::NORMAL, 'Retour à la normale', 'C’est réglé : godet de l’écumeur normal'], [$solved->tone, $solved->label, $solved->subject]);
        self::assertSame('Tout va bien', AlertTexts::mail($ok, 'critique', null, $now)->label, 'aucune alerte avant : rien à « régler »');
        self::assertSame(MailMessage::TECHNIQUE, AlertTexts::mail($pause, 'critique', $since, $now)->tone);
    }

    public function testStartOfAnAlertIsKeptThroughRemindersUntilItEnds(): void
    {
        $clock = new AlertClock($this->varDir);
        $start = new \DateTimeImmutable('2026-12-31 23:10');
        $clock->start(E::FUITE, $start);
        $clock->start(E::FUITE, new \DateTimeImmutable('2027-01-01 08:00'));
        $clock->start(E::ECUMEUR, new \DateTimeImmutable('2027-01-01 09:00'));
        $clock->end(E::ECUMEUR);
        self::assertNull($clock->since(E::ECUMEUR));
        self::assertSame($start->getTimestamp(), $clock->since(E::FUITE)?->getTimestamp());
        $now = new \DateTimeImmutable('2027-01-01 08:00');
        self::assertSame('le 31/12 à 23 h 10', AlertClock::moment($start, $now));
        self::assertSame(['moins d’une minute', '1 minute', '45 minutes', '1 h', '2 h 05', '3 jours'], array_map(
            static fn(int $s) => AlertClock::duration($now, $now->modify("+$s seconds")), [20, 60, 2700, 3600, 7500, 3 * 86400 + 5]));
    }

    public function testLayoutEscapesTextsAndEmbedsItsImages(): void
    {
        $mail = new MailMessage(MailMessage::IMPORTANTE, 'alerte', 'Alerte', 'Sujet', 'Titre', 'a <b onclick="x">b</b>', boxes: ['Détail' => ['<script>1</script>']]);
        $renderer = $this->renderer();
        self::assertStringNotContainsString('<script', $renderer->html($mail) . $renderer->summary($mail));
        self::assertStringNotContainsString('<b onclick', $renderer->html($mail) . $renderer->summary($mail));
        self::assertStringNotContainsString('href=', $renderer->html($mail), 'adresse inconnue : pas de bouton');

        $raw = $renderer->fill((new Email())->from('a@example.org')->to('b@example.org'), $mail)->toString();
        self::assertStringContainsString('multipart/related', $raw);
        self::assertSame(2, substr_count($raw, 'Content-ID:'));
        self::assertStringNotContainsString('cid:picto', $raw, 'image reliée à sa pièce jointe');
    }

    public function testEveryPictogramExists(): void
    {
        foreach (['poisson', 'alerte', 'rappel', 'ok', 'matin', 'taches', 'sauvegarde', 'mail', 'info'] as $icon) {
            self::assertFileExists(dirname(__DIR__, 3) . "/public/build/img/mail/$icon.png");
        }
    }

    public function testButtonUsesTheLastAddressAndPrefersHttps(): void
    {
        $address = new AppAddress($this->varDir);
        self::assertNull($address->url());
        $address->remember('http://192.168.1.16');
        self::assertSame('http://192.168.1.16/crons', $address->url('/crons'));
        $address->remember('https://aquarium.example/');
        $address->remember('http://192.168.1.16');
        self::assertSame('https://aquarium.example/', $address->url());
        $mail = new MailMessage(MailMessage::NORMAL, 'ok', 'x', 'x', 'x', 'x');
        self::assertStringContainsString('href="https://aquarium.example/"', $this->renderer()->html($mail));
    }
}
