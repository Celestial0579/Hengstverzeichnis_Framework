<?php
// tests/Functional/EntsperrlinkTest.php

namespace Tests\Functional;

use App\Controllers\AuthController;
use App\Database;
use App\I18n\Translator;
use App\Security\Entsperrlink;
use Tests\Support\AuxiliaryServer;
use Tests\Support\FakeSmtpServer;
use Tests\Support\HttpClient;
use Tests\Support\HttpResponse;

/**
 * Entsperrlink der kontoweiten Anmeldebremse (Audit T23): Die Rechenaufgabe
 * löst auch ein Skript, das Postfach hat nur der Inhaber.
 *
 * Eigene Instanz aus demselben Grund wie in PasswordResetKetteTest: Sie muss
 * die Zertifizierungsstelle des Fake-SMTP-Servers erben. Der geteilte Server
 * verschickt keine Mails - dort (LoginRateLimitTest) bleibt es bei der
 * Rechenaufgabe, und auch das ist so gewollt.
 */
class EntsperrlinkTest extends FunctionalTestCase {

    use DsgvoFormHelper;

    private const APP_PORT = 8778;

    private const MAIL_SCHLUESSEL = [
        'mail_driver', 'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user',
        'smtp_pass', 'mail_from_email', 'mail_from_name', 'admin_notification_email',
    ];

    private static ?AuxiliaryServer $app = null;

    /** @var array<string, string>|null */
    private ?array $mailVorher = null;
    private ?string $stammUrlVorher = null;
    private int $zaehlerStand = 0;

    /** @var array{client: HttpClient, username: string, email: string, passwort: string, id: int} */
    private array $konto;

    public static function setUpBeforeClass(): void {
        parent::setUpBeforeClass();
        FakeSmtpServer::ensureStarted();
        self::$app = new AuxiliaryServer(self::APP_PORT, __DIR__ . '/../../public');
        self::$app->start();
    }

    public static function tearDownAfterClass(): void {
        self::$app?->stop();
        self::$app = null;
        FakeSmtpServer::stop();
        parent::tearDownAfterClass();
    }

    protected function setUp(): void {
        $admin = $this->authenticatedClient();
        $db = Database::getInstance();

        $this->mailVorher = [];
        $stmt = $db->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        foreach (self::MAIL_SCHLUESSEL as $schluessel) {
            $stmt->execute([$schluessel]);
            $wert = $stmt->fetchColumn();
            if ($wert !== false) {
                $this->mailVorher[$schluessel] = (string)$wert;
            }
        }
        $this->stammUrlVorher = self::stammUrlSetzen(self::TEST_STAMM_URL);

        $gespeichert = $admin->post('/admin/mail-settings', [
            'csrf_token' => $admin->get('/admin/mail-settings')->formField('csrf_token') ?? '',
            'mail_driver' => 'smtp',
            'smtp_host' => FakeSmtpServer::host(),
            'smtp_port' => (string)FakeSmtpServer::port(),
            'smtp_encryption' => 'tls',
            'smtp_user' => 'absender@example.com',
            'smtp_pass' => 'geheim',
            'mail_from_email' => 'absender@example.com',
            'mail_from_name' => '',
            'admin_notification_email' => '',
        ]);
        $this->assertStringNotContainsString('error', (string)$gespeichert->location(), "Body: {$gespeichert->body}");

        $this->konto = $this->angemeldetOhneFaktor($admin, 'entsperr');
        $this->zaehlerStand = (int)$db->query('SELECT COALESCE(MAX(id), 0) FROM login_attempts')->fetchColumn();
        $this->fehlversuche('uid:' . $this->konto['id'], AuthController::KONTO_BREMSE_TYP, AuthController::KONTO_BREMSE_AB);
        FakeSmtpServer::clear();
    }

    protected function tearDown(): void {
        $db = Database::getInstance();
        foreach ($this->mailVorher === null ? [] : self::MAIL_SCHLUESSEL as $schluessel) {
            if (array_key_exists($schluessel, (array)$this->mailVorher)) {
                $db->prepare(
                    'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
                )->execute([$schluessel, $this->mailVorher[$schluessel]]);
            } else {
                $db->prepare('DELETE FROM settings WHERE setting_key = ?')->execute([$schluessel]);
            }
        }
        if ($this->mailVorher !== null) {
            self::stammUrlSetzen($this->stammUrlVorher);
        }
        $this->mailVorher = null;
        $db->prepare('DELETE FROM login_attempts WHERE id > ?')->execute([$this->zaehlerStand]);
        parent::tearDown();
    }

    private function fehlversuche(string $schluessel, string $typ, int $anzahl): void {
        $stmt = Database::getInstance()->prepare(
            "INSERT INTO login_attempts (identifier, type, ip_address) VALUES (?, ?, '198.51.100.9')"
        );
        for ($i = 0; $i < $anzahl; $i++) {
            $stmt->execute([$schluessel, $typ]);
        }
    }

    private function browser(): HttpClient {
        return new HttpClient((string)self::$app?->baseUrl());
    }

    /** @param array<string, string> $mehr */
    private function anmelden(HttpClient $client, string $kennung, string $passwort, array $mehr = [], ?HttpResponse $seite = null): HttpResponse {
        $seite ??= $client->get('/login');
        return $client->post('/login', [
            'csrf_token' => $seite->formField('csrf_token') ?? '',
            'kennung' => $kennung,
            'password' => $passwort,
        ] + $mehr);
    }

    /** Anmeldung unter der Bremse samt gelöster Rechenaufgabe. */
    private function anmeldenMitAufgabe(HttpClient $client, string $kennung, string $passwort): HttpResponse {
        $seite = $this->anmelden($client, $kennung, $passwort);
        $this->assertStringContainsString('name="captcha"', $seite->body, 'Die Aufgabe steht bei jedem davor.');
        $loesung = (string)$this->solveCaptcha($seite);
        $this->waitForMinimumSolveTime();
        return $this->anmelden($client, $kennung, $passwort, ['captcha' => $loesung, 'login_captcha' => '1'], $seite);
    }

    private function assertHinweis(HttpResponse $antwort, string $fall = ''): void {
        $this->assertNull($antwort->location(), "Keine Anmeldung ({$fall})");
        $this->assertStringContainsString(htmlspecialchars(Translator::t('auth.login_unlock_hint')), $antwort->body, $fall);
    }

    private function tokenAusMail(): string {
        $this->assertTrue(FakeSmtpServer::waitForMessages(1), 'Die Entsperrmail ist nicht angekommen.');
        $nachrichten = FakeSmtpServer::messages();
        $text = '';
        foreach (preg_split('/\R/', (string)end($nachrichten)) ?: [] as $zeile) {
            $zeile = trim($zeile);
            if ($zeile !== '' && preg_match('#^[A-Za-z0-9+/=]+$#', $zeile) === 1) {
                $text .= (string)base64_decode($zeile, true);
            }
        }
        $this->assertSame(
            1,
            preg_match('#' . preg_quote(self::TEST_STAMM_URL, '#') . 'login/entsperren\?token=([0-9]+-[0-9]+-[0-9a-f]{64})#', $text, $treffer),
            "Kein Entsperrlink in der Mail:\n" . $text
        );
        return $treffer[1];
    }

    /** @return array{id: int, email: string, session_version: int} */
    private function zeile(): array {
        $stmt = Database::getInstance()->prepare('SELECT id, email, session_version FROM users WHERE id = ?');
        $stmt->execute([$this->konto['id']]);
        $zeile = (array)$stmt->fetch(\PDO::FETCH_ASSOC);
        return ['id' => (int)$zeile['id'], 'email' => (string)$zeile['email'], 'session_version' => (int)$zeile['session_version']];
    }

    /** Der Kern: gelöste Aufgabe und richtiges Passwort reichen nicht, der Link aus der Mail schon. */
    public function testErstDerLinkAusDerMailLaesstDenInhaberHinein(): void {
        $client = $this->browser();
        $this->assertHinweis($this->anmeldenMitAufgabe($client, $this->konto['username'], $this->konto['passwort']), 'ohne Link');
        $token = $this->tokenAusMail();

        $frei = $client->get('/login/entsperren?token=' . $token);
        $this->assertSame('/login?success=unlocked', $frei->location(), "Body: {$frei->body}");
        $this->assertStringContainsString(
            htmlspecialchars(Translator::t('auth.login_unlocked')),
            $client->get('/login?success=unlocked')->body
        );
        // Der Link allein meldet niemanden an, und das falsche Passwort bleibt falsch.
        $this->assertStringStartsWith('/login', (string)$client->get('/admin')->location());
        $falsch = $this->anmelden($client, $this->konto['username'], 'falsches-Passwort-1!');
        $this->assertNull($falsch->location());
        $this->assertStringContainsString(htmlspecialchars(Translator::t('auth.invalid_credentials')), $falsch->body);

        $angemeldet = $this->anmelden($client, $this->konto['username'], $this->konto['passwort']);
        $this->assertSame(302, $angemeldet->statusCode, "Body: {$angemeldet->body}");

        // Freigegeben ist nur dieser Browser.
        $anderer = $this->anmelden($this->browser(), $this->konto['username'], $this->konto['passwort']);
        $this->assertNull($anderer->location());
        $this->assertStringContainsString('name="captcha"', $anderer->body);
    }

    /** Falsches Passwort und unbekannte Kennung bekommen dieselbe Antwort wie das richtige Passwort ohne Link. */
    public function testDieAntwortVerraetWederKontoNochPasswort(): void {
        $this->assertHinweis($this->anmeldenMitAufgabe($this->browser(), $this->konto['username'], 'falsches-Passwort-1!'), 'falsches Passwort');
        $this->assertTrue(FakeSmtpServer::waitForMessages(1));
        FakeSmtpServer::clear();

        $kennung = 'niemand-' . uniqid() . '@example.com';
        $this->fehlversuche(
            AuthController::unbekannteKennungKey($kennung, (string)getenv('APP_KEY')),
            AuthController::KONTO_BREMSE_TYP,
            AuthController::KONTO_BREMSE_AB
        );
        $this->assertHinweis($this->anmeldenMitAufgabe($this->browser(), $kennung, 'egal-was'), 'unbekannte Kennung');
        $this->assertSame([], FakeSmtpServer::messages());
    }

    /** Das Postfach des Inhabers läuft nicht voll, und die Bremse bleibt trotzdem zu. */
    public function testNachDreiMailsKommtKeineWeitere(): void {
        $this->fehlversuche(Entsperrlink::mailSchluessel($this->zeile()), Entsperrlink::MAIL_TYP, Entsperrlink::MAIL_MAX);

        $this->assertHinweis($this->anmeldenMitAufgabe($this->browser(), $this->konto['username'], $this->konto['passwort']));
        $this->assertSame([], FakeSmtpServer::messages());
    }

    /** Ohne Adresse oder bei gescheitertem Versand wäre die Linkpflicht eine Aussperrung. */
    public function testOhneZustellbareMailGenuegtDieRechenaufgabe(): void {
        $db = Database::getInstance();
        $db->prepare("UPDATE settings SET setting_value = '9' WHERE setting_key = 'smtp_port'")->execute();
        $versandScheitert = $this->anmeldenMitAufgabe($this->browser(), $this->konto['username'], $this->konto['passwort']);
        $this->assertSame(302, $versandScheitert->statusCode, "Body: {$versandScheitert->body}");

        $db->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'smtp_port'")->execute([(string)FakeSmtpServer::port()]);
        $db->prepare('UPDATE users SET email = NULL WHERE id = ?')->execute([$this->konto['id']]);
        $ohneAdresse = $this->anmeldenMitAufgabe($this->browser(), $this->konto['username'], $this->konto['passwort']);
        $this->assertSame(302, $ohneAdresse->statusCode, "Body: {$ohneAdresse->body}");
        $this->assertSame([], FakeSmtpServer::messages());
    }

    public function testUngueltigeLinksGebenNichtsFrei(): void {
        $appKey = (string)getenv('APP_KEY');
        $zeile = $this->zeile();
        $gut = Entsperrlink::token($zeile, time() + 600, $appKey);
        $this->assertSame(
            '/login?success=unlocked',
            $this->browser()->get('/login/entsperren?token=' . $gut)->location(),
            'Gegenprobe: So gebaut gilt ein Token.'
        );

        $faelle = [
            'leer' => '',
            'verändert' => substr($gut, 0, -1) . ($gut[-1] === '0' ? '1' : '0'),
            'anderes Konto' => (string)preg_replace('/^\d+/', '1', $gut),
            'verlängert' => (string)preg_replace('/-\d+-/', '-' . (time() + 99999) . '-', $gut),
            'abgelaufen' => Entsperrlink::token($zeile, time() - 5, $appKey),
            'fremder Schlüssel' => Entsperrlink::token($zeile, time() + 600, str_repeat('x', 32)),
        ];
        foreach ($faelle as $fall => $token) {
            $this->assertLinkUngueltig($token, $fall);
        }

        // Erst jetzt: Danach passt keine Signatur mehr, und die Fälle oben
        // fielen schon deshalb durch - auch der abgelaufene Link.
        Database::getInstance()->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = ?')
            ->execute([$this->konto['id']]);
        $this->assertLinkUngueltig($gut, 'vor dem Passwortwechsel');
    }

    private function assertLinkUngueltig(string $token, string $fall): void {
        $antwort = $this->browser()->get('/login/entsperren?token=' . $token);
        $this->assertNull($antwort->location(), $fall);
        $this->assertStringContainsString(htmlspecialchars(Translator::t('auth.login_unlock_invalid')), $antwort->body, $fall);
    }

    /** Wer sein Passwort per Mail zurücksetzt, steht danach nicht wieder vor der Bremse. */
    public function testPasswortResetGibtDenBrowserFrei(): void {
        $token = bin2hex(random_bytes(32));
        Database::getInstance()
            ->prepare('INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, NOW() + INTERVAL 15 MINUTE)')
            ->execute([$this->konto['email'], hash('sha256', $token)]);
        $client = $this->browser();
        $neu = 'NachDemReset789!';
        $reset = $client->post('/reset-password', [
            'csrf_token' => $client->get('/reset-password?token=' . $token)->formField('csrf_token') ?? '',
            'token' => $token,
            'password' => $neu,
            'password_confirm' => $neu,
        ]);
        $this->assertSame('/login?success=password_reset', $reset->location(), "Body: {$reset->body}");

        $angemeldet = $this->anmelden($client, $this->konto['username'], $neu);
        $this->assertSame(302, $angemeldet->statusCode, "Body: {$angemeldet->body}");
    }
}
