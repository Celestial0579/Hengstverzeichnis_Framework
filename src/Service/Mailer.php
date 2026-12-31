<?php
// src/Service/Mailer.php

namespace App\Service;

use App\Database;
use App\Security\BaseUrl;
use App\Security\Crypto;

class Mailer {

    /** Aktion im Audit-Log, wenn ein Token-Link mangels Stamm-URL nicht verschickt wird (Audit M6). */
    public const AUDIT_VERSAND_VERWEIGERT = 'E-Mail-Versand verweigert (keine feste Stamm-URL)';

    private array $config = [];

    public function __construct() {
        $db = Database::getInstance();
        $stmt = $db->query("SELECT setting_key, setting_value FROM settings WHERE setting_key LIKE 'mail_%' OR setting_key LIKE 'smtp_%' OR setting_key = 'site_name' OR setting_key = 'base_url' OR setting_key = 'admin_notification_email'");
        $rows = $stmt->fetchAll();

        foreach ($rows as $row) {
            $this->config[$row['setting_key']] = $row['setting_value'];
        }
    }

    /**
     * Verbandsname für Betreff und Text. ?: statt ??, aus demselben Grund wie
     * beim Absender (#132): settings speichert ein geleertes Feld als
     * Leerstring, der Schlüssel existiert also - ?? griffe nie, und die Mails
     * gingen mit "Passwort zurücksetzen - " im Betreff raus (#452).
     */
    private function siteName(): string {
        return ($this->config['site_name'] ?? '') ?: 'Hengstverzeichnis';
    }

    /**
     * Basis für Links in Mails OHNE Einmal-Token (Update-, Digest- und
     * Willkommensmails; das Addon kontaktanfrage ruft sie ebenfalls auf).
     * Signatur und Verhalten bleiben deshalb unverändert.
     *
     * Für Mails mit Einmal-Token gilt trustedBase() - dort gibt es keinen
     * Rückfall auf den Host der Anfrage ohne TRUSTED_HOSTS (Audit M6).
     */
    public function getBaseUrl(): string {
        if (!empty($this->config['base_url'])) {
            return rtrim($this->config['base_url'], '/') . '/';
        }
        if (defined('APP_URL') && !empty(APP_URL)) {
            return rtrim(APP_URL, '/') . '/';
        }
        // Fallback ohne base_url/APP_URL: Host-Header nur validiert übernehmen
        // (Issue #116, Reset-Link-Poisoning) - siehe App\Security\TrustedHost.
        // Praktisch toter Code, solange config/config.php die Konstante
        // APP_URL immer definiert (dort mit demselben Rückfall). Token-Mails
        // nutzen ihn nicht mehr, siehe trustedBase().
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $host = \App\Security\TrustedHost::resolve() ?: 'hengstverzeichnis.de';
        return $scheme . $host . '/';
    }

    /**
     * Basis für Links mit Einmal-Token (Passwort-Reset, Verifizierung,
     * Adressbestätigung) - oder null, wenn es keine vertrauenswürdige Quelle
     * gibt (App\Security\BaseUrl::forLinks(), Audit M6).
     *
     * Bei null wird der Versand verweigert und das im Audit-Log vermerkt:
     * Ein Link aus dem Host-Header der Anfrage leitete das Token sonst auf
     * die Domain dessen, der die Anfrage geschickt hat. Die Empfängeradresse
     * steht bewusst nicht im Eintrag - /forgot-password ist anonym
     * auslösbar, und das Protokoll soll keine eingetippten Fremdadressen
     * sammeln.
     */
    private function trustedBase(string $zweck): ?string {
        $basis = BaseUrl::forLinks($this->config['base_url'] ?? null);
        if ($basis === null) {
            error_log("E-Mail-Versand verweigert ({$zweck}): keine feste Stamm-URL (base_url, APP_URL oder TRUSTED_HOSTS).");
            self::versandVerweigertProtokollieren($zweck);
        }
        return $basis;
    }

    /**
     * Audit-Eintrag für einen verweigerten Token-Versand - auch für Aufrufer,
     * die schon VOR dem Versand prüfen (EmailVerification::erneutSenden()).
     */
    public static function versandVerweigertProtokollieren(string $zweck): void {
        AuditLogger::log(
            self::AUDIT_VERSAND_VERWEIGERT,
            'email',
            $zweck . ' - Stamm-URL unter Admin > Systemeinstellungen festlegen oder APP_URL bzw. TRUSTED_HOSTS setzen',
            null,
            'SYSTEM'
        );
    }

    /**
     * Kann diese Installation ueberhaupt Mail versenden? Prueft NUR die
     * Konfiguration, nimmt keine Verbindung auf und verschickt nichts.
     *
     * Gedacht fuer Stellen, die eine Zusage an den Mailversand knuepfen und
     * das dem Betreiber sagen sollten, BEVOR er sich darauf verlaesst - allen
     * voran die Update-Automatik: "wer automatisch einspielen laesst, muss
     * erfahren, was passiert ist" ist wertlos, wenn keine Mail rausgeht.
     *
     * Der Anlass ist ein echter Befund von der Dev-Instanz dieses Hosts: Dort
     * war die Automatik samt Benachrichtigung eingeschaltet, aber in den
     * Settings stand keine einzige smtp_*-Zeile. Formal war die Bedingung
     * erfuellt, praktisch waere jedes automatische Update stumm geblieben -
     * sichtbar nur im Audit-Log, in das niemand schaut, der nichts ahnt.
     *
     * Bewusst dieselben Bedingungen wie in send()/sendViaSmtp(), nur ohne
     * Nebenwirkung; wer dort etwas aendert, zieht hier nach. Reine Funktion,
     * damit sie sich isoliert festnageln laesst.
     *
     * @param array<string, mixed> $config Settings-Array wie in $this->config
     */
    public static function isDeliverable(array $config): bool {
        $driver = $config['mail_driver'] ?? 'smtp';

        // PHP mail() braucht keine eigene Konfiguration - ob der MTA des
        // Systems tatsaechlich zustellt, laesst sich von hier aus nicht
        // sagen, und eine Vermutung waere schlechter als keine Aussage.
        if ($driver === 'mail') {
            return true;
        }

        $verschluesselung = strtolower(trim((string)($config['smtp_encryption'] ?? 'tls')));
        if (!in_array($verschluesselung, ['ssl', 'tls'], true)) {
            return false;
        }

        return trim((string)($config['smtp_host'] ?? '')) !== ''
            && trim((string)($config['smtp_user'] ?? '')) !== '';
    }

    /**
     * Empfänger der Admin-Benachrichtigung (DSGVO-Anfragen), oder null, wenn
     * keine gültige Adresse konfiguriert ist (Audit N71). Reine Funktion wie
     * isDeliverable().
     *
     * ?:-Kaskade statt ??, aus demselben Grund wie beim Absender (#132) und
     * beim Verbandsnamen (#452): updateMailSettings() speichert ein geleertes
     * Feld als Leerstring, der Schlüssel existiert also - mit ?? griff der
     * Rückfall nie, und die Benachrichtigung ging an eine leere Adresse. Der
     * frühere letzte Rückfall auf eine Beispieladresse entfällt: Eine Mail dorthin
     * erreicht niemanden, sie sieht nur nach Versand aus.
     *
     * @param array<string, mixed> $config Settings-Array wie in $this->config
     */
    public static function resolveAdminRecipient(array $config): ?string {
        foreach (['admin_notification_email', 'mail_from_email', 'smtp_user'] as $schluessel) {
            $kandidat = trim((string)($config[$schluessel] ?? ''));
            if ($kandidat !== '' && filter_var($kandidat, FILTER_VALIDATE_EMAIL) !== false) {
                return $kandidat;
            }
        }
        return null;
    }

    /**
     * Pseudonyme Referenz auf eine Empfängeradresse, die zu keinem Konto
     * gehört (Station, DSGVO-Antragsteller, Kontakt) - für das Mail-Protokoll
     * (Audit N17, Entscheidung D32): 'extern:' plus die ersten 12 Hexzeichen
     * eines HMAC-SHA256 über die normalisierte Adresse. Ohne APP_KEY ist sie
     * nicht nachzurechnen; wer die Adresse UND den Schlüssel kennt, kann
     * gezielt prüfen, ob an sie versendet wurde. Ändert sich APP_KEY, ändern
     * sich auch die Referenzen.
     *
     * APP_KEY kommt aus der Konstante, ersatzweise aus der Umgebung: Ein
     * PHPUnit-Prozess, der den Schlüssel nur per putenv kennt (Addons-Tests),
     * rechnet so dieselbe Referenz wie der Server. Ohne Schlüssel: 'extern'.
     * $appKey übersteuert beides - für Tests, deren Prozess einen anderen
     * Schlüssel kennt als der Server, gegen den sie prüfen.
     */
    public static function externeEmpfaengerReferenz(string $email, ?string $appKey = null): string {
        $appKey ??= defined('APP_KEY') && (string)APP_KEY !== '' ? (string)APP_KEY : (string)getenv('APP_KEY');
        if ($appKey === '') {
            return 'extern';
        }
        $schluessel = hash('sha256', 'mail-log|' . $appKey);
        return 'extern:' . substr(hash_hmac('sha256', mb_strtolower(trim($email)), $schluessel), 0, 12);
    }

    /**
     * Mail-Typ des laufenden Versands für das Protokoll - gesetzt von
     * sendTyped(), sonst 'allgemein' (direkte send()-Aufrufe: Addons,
     * Testmail).
     */
    private ?string $protokollTyp = null;

    /**
     * Versand mit festem Mail-Typ fürs Protokoll. Bewusst ÜBER send() und
     * nicht daran vorbei: Test-Doubles und Unterklassen, die send()
     * überschreiben, greifen so weiter.
     */
    private function sendTyped(string $typ, string $to, string $subject, string $html, string $text = ''): bool {
        $vorher = $this->protokollTyp;
        $this->protokollTyp = $typ;
        try {
            return $this->send($to, $subject, $html, $text);
        } finally {
            $this->protokollTyp = $vorher;
        }
    }

    /**
     * Empfänger fürs Protokoll: 'Benutzer #ID', wenn die Adresse zu einem
     * Konto gehört, sonst die pseudonyme externe Referenz. Nie die Adresse
     * selbst (Audit N17): Sie überdauerte im Protokoll jede DSGVO-Löschung.
     */
    private function empfaengerProtokoll(string $email): string {
        $email = trim($email);
        try {
            $stmt = Database::getInstance()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $id = (int)$stmt->fetchColumn();
            if ($id > 0) {
                return 'Benutzer #' . $id;
            }
        } catch (\Throwable $e) {
            // Ohne Datenbank bleibt die pseudonyme Referenz.
        }
        return self::externeEmpfaengerReferenz($email);
    }

    /** Details eines Mail-Protokolleintrags für den laufenden Versand. */
    private function protokollDetails(string $email, array $extra = []): string {
        return self::protokollZeile($this->protokollTyp ?? 'allgemein', $this->empfaengerProtokoll($email), $extra);
    }

    /**
     * Baut die Details eines Mail-Protokolleintrags: 'Typ: …, Empfänger: …'
     * und die Zusätze (Host, Antwort, …). Nie Adresse oder Betreff (Audit
     * N17): Im Betreff stehen Einmalcodes (sendSecondFactorCode()) und bei
     * Addons Namen und Pferde. Zusätze laufen durch die Adressmaskierung und
     * werden gekürzt - Serverantworten zitieren die Empfängeradresse.
     *
     * @param array<int|string, string> $extra Schlüssel => Wert; ohne Schlüssel (int) nur der Wert
     */
    private static function protokollZeile(string $typ, string $empfaenger, array $extra = []): string {
        $teile = ['Typ: ' . $typ, 'Empfänger: ' . $empfaenger];
        foreach ($extra as $schluessel => $wert) {
            $wert = trim((string)preg_replace('/\s+/', ' ', AuditLogger::adressenMaskieren((string)$wert)));
            if (mb_strlen($wert) > 200) {
                $wert = mb_substr($wert, 0, 200) . '…';
            }
            $teile[] = is_int($schluessel) ? $wert : $schluessel . ': ' . $wert;
        }
        return implode(', ', $teile);
    }

    /**
     * Send an email using SMTP (SSL/TLS enforced) or PHP mail()
     */
    public function send(string $toEmail, string $subject, string $htmlBody, string $textBody = ''): bool {
        // Ohne Empfänger gibt es nichts zu versenden - früher lief das bis
        // RCPT TO:<> durch und scheiterte ohne Protokoll (Audit N71). Schützt
        // alle Aufrufer einschließlich der Addons. Eine volle Adressprüfung
        // gehört zu den Aufrufern, die die Adresse kennen.
        if (trim($toEmail) === '') {
            error_log('E-Mail-Versand abgelehnt: kein Empfänger.');
            AuditLogger::log('E-Mail-Versand abgelehnt (kein Empfänger)', 'email', 'Typ: ' . ($this->protokollTyp ?? 'allgemein'), null, 'SYSTEM');
            return false;
        }

        $driver = $this->config['mail_driver'] ?? 'smtp';
        // ?: statt ??, weil updateMailSettings() die Schlüssel auch mit Leerstring
        // schreibt - ein leeres "Absender E-Mail"-Feld muss trotzdem auf smtp_user
        // zurückfallen, sonst geht jede Mail mit leerem MAIL FROM raus (#132).
        $fromEmail = ($this->config['mail_from_email'] ?? '') ?: (($this->config['smtp_user'] ?? '') ?: 'noreply@' . (\App\Security\TrustedHost::resolve() ?: 'localhost'));
        $fromName = ($this->config['mail_from_name'] ?? '') ?: $this->siteName();

        // Defense in depth gegen SMTP-Command-/Header-Injection: Empfänger- und
        // Absenderadresse fließen roh in MAIL FROM/RCPT TO bzw. die To:/From:-Header
        // ein. In den Aufrufpfaden sind sie zwar bereits per FILTER_VALIDATE_EMAIL
        // geprüft, ein hier durchrutschendes CR/LF könnte aber zusätzliche
        // Befehle/Header einschleusen - daher zusätzlich hart ablehnen.
        if (preg_match('/[\r\n]/', $toEmail) || preg_match('/[\r\n]/', $fromEmail)) {
            // Bewusst ohne die Adresse (Audit N17) - sie ist hier kaputt und
            // womöglich präpariert.
            AuditLogger::log("E-Mail-Versand abgelehnt (ungültige Adresse)", "email", 'Typ: ' . ($this->protokollTyp ?? 'allgemein') . ", CR/LF in Empfänger- oder Absenderadresse", null, "SYSTEM");
            return false;
        }

        if (empty($textBody)) {
            $textBody = strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlBody));
        }

        if ($driver === 'mail') {
            return $this->sendViaPhpMail($toEmail, $subject, $htmlBody, $fromEmail, $fromName);
        }

        return $this->sendViaSmtp($toEmail, $subject, $htmlBody, $textBody, $fromEmail, $fromName);
    }

    /**
     * Offene SMTP-Verbindung, solange inEinerSitzung() läuft.
     *
     * @var resource|null
     */
    private $sitzungSocket = null;

    /** Tiefe verschachtelter inEinerSitzung()-Aufrufe; 0 = jede Mail baut ihre eigene Verbindung auf. */
    private int $sitzungTiefe = 0;

    /** In der laufenden Sitzung in Folge gescheiterte Verbindungsaufbauten. */
    private int $sitzungVerbindungsfehler = 0;

    /**
     * Nach so vielen in Folge gescheiterten Verbindungsaufbauten gibt eine
     * Sitzung auf, siehe inEinerSitzung().
     */
    private const SITZUNG_MAX_VERBINDUNGSFEHLER = 2;

    /**
     * Versendet mehrere Mails über EINE SMTP-Verbindung
     * ([Addons #223](https://github.com/Celestial0579/Hengstverzeichnis_Addons/issues/223)).
     *
     *     $mailer->inEinerSitzung(function (Mailer $m) use ($konten): void {
     *         foreach ($konten as $k) {
     *             $m->sendWelcomeEmail($k['email'], $k['name'], $k['passwort']);
     *         }
     *     });
     *
     * WOZU. Ohne die Klammer baut jede Mail ihre eigene Sitzung auf:
     * TCP-Verbindung, STARTTLS mit vollem Handshake, AUTH LOGIN, QUIT - rund
     * elf Wortwechsel mit dem Server je Empfänger. Hundert Zugangsdaten-Mails
     * nach einer Kontenanlage waren hundert Verbindungen in einer Anfrage:
     * gegen einen entfernten Server rund eine Minute, und viele Anbieter
     * begrenzen Verbindungen je Minute weit darunter. Dann lief jeder weitere
     * Aufbau in die Zeitgrenze, und die Anfrage starb, bevor sie melden
     * konnte, welche Mails fehlen.
     *
     * In der Klammer bleibt die Verbindung nach der ersten Mail offen; jede
     * weitere kostet nur noch RSET, MAIL FROM, RCPT TO und DATA. An den Mails
     * selbst ändert sich nichts - alle send…()-Methoden arbeiten wie sonst,
     * auch das Protokoll schreibt je Mail seinen Eintrag.
     *
     * WAS BEI EINEM FEHLER PASSIERT. Lehnt der Server eine einzelne Mail ab
     * (unbekannter Empfänger), bleibt die Verbindung für die nächste
     * bestehen. Reißt sie ab, baut die nächste Mail eine neue auf. Scheitert
     * aber der AUFBAU zweimal hintereinander, gibt die Sitzung auf: Jede
     * weitere Mail schlägt dann sofort fehl, statt je 15 Sekunden auf einen
     * Server zu warten, der nicht antwortet. Der Aufrufer bekommt für jede
     * Mail wie gewohnt true oder false und meldet, was fehlt.
     *
     * Verschachtelt ist unschädlich: Die äußerste Klammer hält die Verbindung
     * und schließt sie. Ohne SMTP (Treiber `mail`) ist die Klammer wirkungslos.
     *
     * @template T
     * @param callable(self): T $versand
     * @return T
     */
    public function inEinerSitzung(callable $versand): mixed {
        $this->sitzungTiefe++;
        try {
            return $versand($this);
        } finally {
            if (--$this->sitzungTiefe === 0) {
                $this->smtpSitzungBeenden();
                $this->sitzungVerbindungsfehler = 0;
            }
        }
    }

    public function __destruct() {
        // Nur für den Fall, dass eine Sitzung nicht über inEinerSitzung()
        // geendet hat - die Verbindung soll nicht bis zum Prozessende hängen.
        $this->smtpSitzungBeenden();
    }

    /** Beendet eine offene Sitzungsverbindung ordentlich. */
    private function smtpSitzungBeenden(): void {
        if (is_resource($this->sitzungSocket)) {
            $this->smtpKommando($this->sitzungSocket, 'QUIT');
            @fclose($this->sitzungSocket);
        }
        $this->sitzungSocket = null;
    }

    /**
     * Liest eine (ggf. mehrzeilige) Serverantwort.
     *
     * @param resource $socket
     */
    private function smtpLesen($socket): string {
        $response = '';
        while ($line = fgets($socket, 512)) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $response;
    }

    /**
     * Sendet ein Kommando und liest die Antwort.
     *
     * @param resource $socket
     */
    private function smtpKommando($socket, string $command): string {
        @fputs($socket, $command . "\r\n");
        return $this->smtpLesen($socket);
    }

    /**
     * Ultra-secure SMTP client with enforced SSL or TLS
     */
    private function sendViaSmtp(string $toEmail, string $subject, string $htmlBody, string $textBody, string $fromEmail, string $fromName): bool {
        $host = trim($this->config['smtp_host'] ?? '');
        $port = (int)($this->config['smtp_port'] ?? 587);
        $encryption = strtolower(trim($this->config['smtp_encryption'] ?? 'tls')); // 'ssl' or 'tls'
        $user = trim($this->config['smtp_user'] ?? '');
        $rawPass = $this->config['smtp_pass'] ?? '';

        // Strict security enforcement: Unencrypted SMTP is prohibited!
        if (!in_array($encryption, ['ssl', 'tls'], true)) {
            $msg = "Unverschlüsselter SMTP-Versand verboten. Modus muss 'ssl' oder 'tls' sein.";
            error_log("Security Policy Violation: " . $msg);
            AuditLogger::log("SMTP Fehler: Unverschlüsselt verboten", "email", $this->protokollDetails($toEmail, ['Host' => "{$host}:{$port}"]), null, "SYSTEM");
            return false;
        }

        if (empty($host) || empty($user)) {
            error_log("SMTP Configuration Incomplete: Missing host or user.");
            AuditLogger::log("SMTP Fehler: Unvollständige Konfiguration", "email", $this->protokollDetails($toEmail, ['Host oder Benutzer fehlt']), null, "SYSTEM");
            return false;
        }

        $inSitzung = $this->sitzungTiefe > 0;

        // Eine offene Sitzungsverbindung wiederverwenden. RSET stellt sicher,
        // dass der Server noch da ist und nichts aus einer abgelehnten Mail
        // nachhängt - antwortet er nicht mit 250, wird neu verbunden.
        $socket = null;
        if ($inSitzung && is_resource($this->sitzungSocket)) {
            if (substr($this->smtpKommando($this->sitzungSocket, 'RSET'), 0, 3) === '250') {
                $socket = $this->sitzungSocket;
            } else {
                @fclose($this->sitzungSocket);
                $this->sitzungSocket = null;
            }
        }

        if ($socket === null) {
            if ($inSitzung && $this->sitzungVerbindungsfehler >= self::SITZUNG_MAX_VERBINDUNGSFEHLER) {
                // Nicht noch einmal 15 Sekunden auf denselben Server warten.
                AuditLogger::log(
                    'SMTP Fehler: Abbruch bei Verbindung',
                    'email',
                    $this->protokollDetails($toEmail, [
                        'Host' => "{$host}:{$port}",
                        'Antwort' => 'nicht versucht - der Verbindungsaufbau ist in dieser Sitzung bereits '
                            . self::SITZUNG_MAX_VERBINDUNGSFEHLER . '-mal gescheitert',
                    ]),
                    null,
                    'SYSTEM'
                );
                return false;
            }

            $socket = $this->smtpVerbinden($host, $port, $encryption, $user, (string)$rawPass, $toEmail);
            if ($socket === null) {
                if ($inSitzung) {
                    $this->sitzungVerbindungsfehler++;
                }
                return false;
            }
            $this->sitzungVerbindungsfehler = 0;
            if ($inSitzung) {
                $this->sitzungSocket = $socket;
            }
        }

        [$success, $verbindungSteht] = $this->smtpNachricht($socket, $toEmail, $subject, $htmlBody, $textBody, $fromEmail, $fromName, $host, $port);

        if (!$inSitzung) {
            if ($verbindungSteht) {
                $this->smtpKommando($socket, 'QUIT');
                fclose($socket);
            }
        } elseif (!$verbindungSteht) {
            // smtpNachricht() hat die Verbindung bereits geschlossen.
            $this->sitzungSocket = null;
        }

        return $success;
    }

    /**
     * Baut die Verbindung auf: Begrüßung, EHLO, bei `tls` STARTTLS mit
     * geprüftem Zertifikat, AUTH LOGIN. Jeder Abbruch steht mit Schritt und
     * Serverantwort im Protokoll (smtpAbbruch()).
     *
     * @return resource|null Die angemeldete Verbindung, null nach einem Abbruch
     */
    private function smtpVerbinden(string $host, int $port, string $encryption, string $user, string $rawPass, string $toEmail) {
        // Decrypt password if encrypted
        $pass = Crypto::decrypt($rawPass);

        $timeout = 15;
        $socket = null;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ]
        ]);

        if ($encryption === 'ssl') {
            $socket = @stream_socket_client("ssl://{$host}:{$port}", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        } else {
            // TLS / STARTTLS
            $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        }

        if (!$socket) {
            $this->smtpAbbruch(null, 'Verbindung', "{$errno}: {$errstr}", $toEmail, $host, $port);
            return null;
        }

        stream_set_timeout($socket, $timeout);

        $greeting = $this->smtpLesen($socket);
        if (substr($greeting, 0, 3) !== '220') {
            $this->smtpAbbruch($socket, 'Begrüßung', $greeting, $toEmail, $host, $port);
            return null;
        }

        // EHLO
        $ehlo = $this->smtpKommando($socket, "EHLO " . gethostname());
        if (substr($ehlo, 0, 3) !== '250') {
            $this->smtpAbbruch($socket, 'EHLO', $ehlo, $toEmail, $host, $port);
            return null;
        }

        // Handle STARTTLS for TLS encryption
        if ($encryption === 'tls') {
            $startTls = $this->smtpKommando($socket, "STARTTLS");
            if (substr($startTls, 0, 3) !== '220') {
                $this->smtpAbbruch($socket, 'STARTTLS', $startTls, $toEmail, $host, $port);
                return null;
            }

            error_clear_last();
            $cryptoResult = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
            if (!$cryptoResult) {
                $this->smtpAbbruch($socket, 'TLS-Handshake', (string)(error_get_last()['message'] ?? 'TLS-Aushandlung fehlgeschlagen'), $toEmail, $host, $port);
                return null;
            }

            // Re-EHLO after TLS handshake
            $this->smtpKommando($socket, "EHLO " . gethostname());
        }

        // AUTH LOGIN
        $authRes = $this->smtpKommando($socket, "AUTH LOGIN");
        if (substr($authRes, 0, 3) !== '334') {
            $this->smtpAbbruch($socket, 'AUTH LOGIN', $authRes, $toEmail, $host, $port);
            return null;
        }

        $userRes = $this->smtpKommando($socket, base64_encode($user));
        if (substr($userRes, 0, 3) !== '334') {
            $this->smtpAbbruch($socket, 'Benutzer', $userRes, $toEmail, $host, $port);
            return null;
        }

        $passRes = $this->smtpKommando($socket, base64_encode((string)$pass));
        if (substr($passRes, 0, 3) !== '235') {
            $this->smtpAbbruch($socket, 'Passwort', $passRes, $toEmail, $host, $port);
            return null;
        }

        return $socket;
    }

    /**
     * Übergibt EINE Nachricht über eine angemeldete Verbindung: MAIL FROM,
     * RCPT TO, DATA.
     *
     * Der zweite Rückgabewert sagt, ob die Verbindung danach noch steht. Sie
     * steht, wenn die Nachricht angenommen wurde - und in einer Sitzung auch
     * dann, wenn der Server sie mit einer ordentlichen Antwort abgelehnt hat
     * (4xx/5xx, etwa ein unbekannter Empfänger): Der Dialog ist dann nicht
     * gestört, die nächste Mail räumt mit RSET auf. In allen anderen Fällen
     * ist sie geschlossen.
     *
     * @param resource $socket
     * @return array{0: bool, 1: bool} Erfolg, Verbindung steht noch
     */
    private function smtpNachricht($socket, string $toEmail, string $subject, string $htmlBody, string $textBody, string $fromEmail, string $fromName, string $host, int $port): array {
        $abbruch = function (string $schritt, string $antwort) use ($socket, $toEmail, $host, $port): array {
            $offenLassen = $this->sitzungTiefe > 0 && preg_match('/^[45]\d\d[ -]/', $antwort) === 1;
            $this->smtpAbbruch($offenLassen ? null : $socket, $schritt, $antwort, $toEmail, $host, $port);
            return [false, $offenLassen];
        };

        // MAIL FROM
        $mailFromRes = $this->smtpKommando($socket, "MAIL FROM:<{$fromEmail}>");
        if (substr($mailFromRes, 0, 3) !== '250') {
            return $abbruch('MAIL FROM', $mailFromRes);
        }

        // RCPT TO
        $rcptToRes = $this->smtpKommando($socket, "RCPT TO:<{$toEmail}>");
        if (substr($rcptToRes, 0, 3) !== '250') {
            return $abbruch('RCPT TO', $rcptToRes);
        }

        // DATA
        $dataRes = $this->smtpKommando($socket, "DATA");
        if (substr($dataRes, 0, 3) !== '354') {
            return $abbruch('DATA', $dataRes);
        }

        // Construct MIME Message
        $boundary = "====_Boundary_" . md5(uniqid(time(), true));
        $headers = [];
        $headers[] = "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <{$fromEmail}>";
        $headers[] = "To: <{$toEmail}>";
        $headers[] = "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=";
        $headers[] = "MIME-Version: 1.0";
        $headers[] = "Content-Type: multipart/alternative; boundary=\"{$boundary}\"";
        $headers[] = "Date: " . date('r');

        $body = implode("\r\n", $headers) . "\r\n\r\n";
        $body .= "--{$boundary}\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($textBody)) . "\r\n";

        $body .= "--{$boundary}\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";

        $body .= "--{$boundary}--\r\n.\r\n";

        @fputs($socket, $body);
        $sendRes = $this->smtpLesen($socket);

        $success = (substr($sendRes, 0, 3) === '250');
        if ($success) {
            AuditLogger::log("E-Mail versendet (SMTP)", "email", $this->protokollDetails($toEmail), null, "SYSTEM");
            return [true, true];
        }

        AuditLogger::log("SMTP Fehler: E-Mail abgelehnt", "email", $this->protokollDetails($toEmail, ['Antwort' => $sendRes]), null, "SYSTEM");

        // Eine ordentliche Ablehnung lässt den Dialog intakt; bleibt die
        // Antwort aus, weiß niemand, in welchem Zustand der Server ist.
        if (preg_match('/^[45]\d\d[ -]/', $sendRes) === 1) {
            return [false, true];
        }
        @fclose($socket);

        return [false, false];
    }

    /**
     * Abbruch des SMTP-Dialogs vor der Übergabe der Nachricht (Audit N71):
     * Socket schließen, Schritt und Serverantwort protokollieren. Früher
     * endete jeder dieser Pfade still mit false - ein falsches Passwort oder
     * ein abgelehnter Absender war im Protokoll nicht zu sehen.
     *
     * Protokolliert wird nur die Antwort des SERVERS, nie das gesendete
     * Kommando (bei AUTH LOGIN wären das Benutzer und Passwort in Base64),
     * und die Antwort ohne Adressen: Server zitieren bei RCPT-TO-Ablehnungen
     * die Empfängeradresse. Auch das error_log bekommt keine Adresse.
     *
     * @param resource|null $socket
     */
    private function smtpAbbruch($socket, string $schritt, string $antwort, string $toEmail, string $host, int $port): bool {
        if (is_resource($socket)) {
            @fclose($socket);
        }
        $antwort = trim((string)preg_replace('/\s+/', ' ', AuditLogger::adressenMaskieren($antwort)));
        if ($antwort === '') {
            $antwort = '(keine Antwort)';
        }
        error_log("SMTP-Abbruch bei {$schritt} ({$host}:{$port}): " . mb_substr($antwort, 0, 200));
        AuditLogger::log(
            'SMTP Fehler: Abbruch bei ' . $schritt,
            'email',
            $this->protokollDetails($toEmail, ['Host' => "{$host}:{$port}", 'Antwort' => $antwort]),
            null,
            'SYSTEM'
        );
        return false;
    }

    private function sendViaPhpMail(string $toEmail, string $subject, string $htmlBody, string $fromEmail, string $fromName): bool {
        $headers = [
            'MIME-Version: 1.0',
            'Content-type: text/html; charset=UTF-8',
            'From: ' . "=?UTF-8?B?" . base64_encode($fromName) . "?= <{$fromEmail}>",
            'Reply-To: ' . $fromEmail,
            'X-Mailer: PHP/' . phpversion()
        ];

        $success = @mail($toEmail, "=?UTF-8?B?" . base64_encode($subject) . "?=", $htmlBody, implode("\r\n", $headers));
        if ($success) {
            AuditLogger::log("E-Mail versendet (mail())", "email", $this->protokollDetails($toEmail), null, "SYSTEM");
        } else {
            AuditLogger::log("E-Mail Fehler (mail() fehlgeschlagen)", "email", $this->protokollDetails($toEmail), null, "SYSTEM");
        }

        return $success;
    }

    // --- High-level Triggers ---

    public function sendWelcomeEmail(string $userEmail, string $userName, string $initialPassword): bool {
        $siteName = $this->siteName();
        $loginUrl = $this->getBaseUrl() . 'login';

        $subject = "Willkommen bei {$siteName} - Ihr Konto wurde erstellt";
        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e0e0e0; border-radius: 8px;'>
                <h2 style='color: #2a52be;'>Willkommen bei {$siteName}!</h2>
                <p>Hallo <strong>" . htmlspecialchars($userName) . "</strong>,</p>
                <p>für Sie wurde ein Benutzerkonto im Portal <strong>{$siteName}</strong> eingerichtet.</p>
                <div style='background: #f8f9fa; padding: 15px; border-radius: 6px; margin: 20px 0;'>
                    <p style='margin: 0 0 10px 0;'><strong>Benutzername / E-Mail:</strong> " . htmlspecialchars($userEmail) . "</p>
                    <p style='margin: 0;'><strong>Passwort:</strong> <code>" . htmlspecialchars($initialPassword) . "</code></p>
                </div>
                <p>Bitte melden Sie sich an und richten Sie umgehend die verpflichtende 2-Faktor-Authentifizierung (2FA) ein.</p>
                <p style='margin-top: 25px;'><a href='{$loginUrl}' style='background: #2a52be; color: #fff; padding: 10px 20px; text-decoration: none; border-radius: 5px; font-weight: bold;'>Jetzt Anmelden</a></p>
            </div>
        ";

        return $this->sendTyped('willkommen', $userEmail, $subject, $html);
    }

    public function sendDsgvoNotification(string $requesterEmail, string $requestType, string $messageDetails = '', ?string $requesterName = null): bool {
        $adminEmail = self::resolveAdminRecipient($this->config);
        if ($adminEmail === null) {
            error_log('DSGVO-Benachrichtigung nicht versendet: kein gültiger Empfänger konfiguriert.');
            AuditLogger::log(
                'DSGVO-Benachrichtigung nicht versendet',
                'email',
                'Kein gültiger Empfänger konfiguriert (admin_notification_email/mail_from_email/smtp_user)',
                null,
                'SYSTEM'
            );
            return false;
        }
        $siteName = $this->siteName();

        $subject = "⚠️ Neue DSGVO-Anfrage ({$requestType}) - {$siteName}";
        $nameText = $requesterName ? htmlspecialchars($requesterName) . " &lt;" . htmlspecialchars($requesterEmail) . "&gt;" : htmlspecialchars($requesterEmail);
        $messageText = !empty($messageDetails) ? htmlspecialchars($messageDetails) : 'Keine zusätzlichen Anmerkungen angegeben.';
        // Anonym auslösbar (öffentliches DSGVO-Formular): Ein Link aus dem
        // Host-Header wäre eine echte Verbandsmail mit einem Link auf eine
        // fremde Domain an privilegierte Konten (Audit M6). Die Mail selbst
        // geht trotzdem raus - DSGVO-Fristen -, der absolute Link nur mit
        // vertrauenswürdiger Basis.
        $basis = BaseUrl::forLinks($this->config['base_url'] ?? null);
        $verwaltenHinweis = $basis !== null
            ? "unter <a href='{$basis}admin/gdpr'>{$basis}admin/gdpr</a>"
            : 'über die Kachel „DSGVO Anfragen“ im Dashboard';

        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e0e0e0; border-radius: 8px;'>
                <h2 style='color: #dc3545;'>Neue DSGVO-Anfrage eingegangen</h2>
                <p>Auf der Website <strong>{$siteName}</strong> wurde eine neue Datenschutzanfrage eingereicht:</p>
                <table style='width: 100%; border-collapse: collapse; margin: 20px 0;'>
                    <tr><td style='padding: 8px; font-weight: bold; width: 140px;'>Anfragender:</td><td style='padding: 8px;'>{$nameText}</td></tr>
                    <tr><td style='padding: 8px; font-weight: bold;'>Art der Anfrage:</td><td style='padding: 8px;'>" . htmlspecialchars($requestType) . "</td></tr>
                </table>
                <p><strong>Nachricht / Details:</strong></p>
                <div style='background: #f8f9fa; padding: 15px; border-radius: 6px; white-space: pre-wrap;'>{$messageText}</div>
                <p style='color: #666; font-size: 0.85rem; margin-top: 25px;'>Sie können diese Anfrage direkt im Admin-Bereich {$verwaltenHinweis} verwalten und verarbeiten.</p>
            </div>
        ";

        return $this->sendTyped('dsgvo_benachrichtigung', $adminEmail, $subject, $html);
    }

    public function sendPasswordResetEmail(string $userEmail, string $resetToken): bool {
        $siteName = $this->siteName();
        $basis = $this->trustedBase('Passwort-Reset');
        if ($basis === null) {
            return false;
        }
        $resetUrl = $basis . "reset-password?token={$resetToken}";

        $subject = "Passwort zurücksetzen - {$siteName}";
        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e0e0e0; border-radius: 8px;'>
                <h2 style='color: #2a52be;'>Passwort zurücksetzen</h2>
                <p>Sie haben das Zurücksetzen Ihres Passworts für <strong>{$siteName}</strong> angefordert.</p>
                <p>Klicken Sie auf den folgenden Link, um ein neues Passwort zu vergeben. Der Link ist <strong>15 Minuten</strong> lang gültig und verfällt sofort nach der Nutzung:</p>
                <p style='margin: 25px 0;'><a href='{$resetUrl}' style='background: #2a52be; color: #fff; padding: 12px 24px; text-decoration: none; border-radius: 5px; font-weight: bold;'>Passwort zurücksetzen</a></p>
                <p style='font-size: 0.85rem; color: #666;'>Falls der Button nicht funktioniert, kopieren Sie diesen Link in Ihren Browser:<br><a href='{$resetUrl}'>{$resetUrl}</a></p>
                <p style='color: #888; font-size: 0.85rem; margin-top: 20px;'>Hinweis: Aus Sicherheitsgründen bleibt Ihre 2-Faktor-Authentifizierung (2FA) weiterhin aktiv.</p>
            </div>
        ";

        return $this->sendTyped('passwort_reset', $userEmail, $subject, $html);
    }

    /**
     * Entsperrlink der kontoweiten Anmeldebremse (Audit T23, siehe
     * App\Security\Entsperrlink). Der Link meldet niemanden an.
     */
    public function sendEntsperrlink(string $userEmail, string $token, int $gueltigStunden): bool {
        $siteName = $this->siteName();
        $basis = $this->trustedBase('Entsperrlink');
        if ($basis === null) {
            return false;
        }
        $url = $basis . "login/entsperren?token={$token}";

        $subject = "Anmeldung freigeben - {$siteName}";
        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e0e0e0; border-radius: 8px;'>
                <h2 style='color: #2a52be;'>Anmeldung freigeben</h2>
                <p>Für Ihr Konto bei <strong>{$siteName}</strong> gab es viele fehlgeschlagene Anmeldeversuche. Zum Schutz ist die Anmeldung deshalb vorübergehend nur mit diesem Link möglich.</p>
                <p><strong>Sie möchten sich gerade anmelden?</strong> Öffnen Sie den Link in dem Browser, in dem Sie sich anmelden, und geben Sie dort Ihr Passwort ein. Der Link ist <strong>{$gueltigStunden} Stunden</strong> gültig:</p>
                <p style='margin: 25px 0;'><a href='{$url}' style='background: #2a52be; color: #fff; padding: 12px 24px; text-decoration: none; border-radius: 5px; font-weight: bold;'>Anmeldung freigeben</a></p>
                <p style='font-size: 0.85rem; color: #666;'>Falls der Button nicht funktioniert, kopieren Sie diesen Link in Ihren Browser:<br><a href='{$url}'>{$url}</a></p>
                <p style='color: #888; font-size: 0.85rem; margin-top: 20px;'><strong>Das waren nicht Sie?</strong> Dann hat jemand versucht, Ihr Passwort zu erraten. Solange Ihr Passwort lang ist und Sie es nur hier verwenden, müssen Sie nichts tun.</p>
            </div>
        ";

        return $this->sendTyped('entsperrlink', $userEmail, $subject, $html);
    }

    /**
     * Verifizierungs-Mail der Selfservice-Registrierung (#83): Der Link
     * bestätigt die E-Mail-Adresse und schaltet damit die Erstanmeldung frei
     * (siehe RegistrationController::verify()).
     */
    public function sendEmailVerification(string $userEmail, string $verificationToken): bool {
        $siteName = $this->siteName();
        $basis = $this->trustedBase('Bestätigung der Registrierung');
        if ($basis === null) {
            return false;
        }
        $verifyUrl = $basis . "verify-email?token={$verificationToken}";
        // Fristen aus EmailVerification, damit Mail und Verhalten nicht
        // auseinanderlaufen (Audit N54).
        $stunden = EmailVerification::TTL_HOURS;
        $tage = EmailVerification::MAX_UNVERIFIED_DAYS;

        $subject = "E-Mail-Adresse bestätigen - {$siteName}";
        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e0e0e0; border-radius: 8px;'>
                <h2 style='color: #2a52be;'>E-Mail-Adresse bestätigen</h2>
                <p>Sie haben sich bei <strong>{$siteName}</strong> registriert.</p>
                <p>Klicken Sie auf den folgenden Link, um Ihre E-Mail-Adresse zu bestätigen und Ihr Konto zu aktivieren. Der Link ist <strong>{$stunden} Stunden</strong> lang gültig. Ist er abgelaufen, erhalten Sie bei der Anmeldung mit Ihrem Passwort automatisch einen neuen.</p>
                <p style='margin: 25px 0;'><a href='{$verifyUrl}' style='background: #2a52be; color: #fff; padding: 12px 24px; text-decoration: none; border-radius: 5px; font-weight: bold;'>E-Mail-Adresse bestätigen</a></p>
                <p style='font-size: 0.85rem; color: #666;'>Falls der Button nicht funktioniert, kopieren Sie diesen Link in Ihren Browser:<br><a href='{$verifyUrl}'>{$verifyUrl}</a></p>
                <p style='color: #888; font-size: 0.85rem; margin-top: 20px;'>Falls Sie sich nicht registriert haben, können Sie diese E-Mail ignorieren - ohne Bestätigung wird das Konto nach spätestens {$tage} Tagen automatisch gelöscht.</p>
            </div>
        ";

        return $this->sendTyped('email_verifizierung', $userEmail, $subject, $html);
    }

    /**
     * Meldet NEU verfügbare Updates (#290, siehe
     * App\Service\UpdateService::runCheckAndNotify()). Wird bewusst nur bei
     * neuen Funden versendet - eine Erinnerung an dieselbe, längst gemeldete
     * Version alle drei Stunden wäre Lärm, den man wegfiltert, und damit
     * genau die Meldung entwertet, auf die es ankommt.
     *
     * @param array<int, array{slug: string, version: string}> $newAddons
     */
    public function sendUpdatesAvailableNotification(
        string $recipientEmail,
        ?string $coreVersion,
        array $newAddons,
        bool $autoInstallEnabled,
        ?bool $coreWirdEingespielt = null
    ): bool {
        $siteName = $this->siteName();
        $updatesUrl = $this->getBaseUrl() . 'admin/updates';

        $subject = "📦 Update verfügbar - {$siteName}";

        $rows = '';
        if ($coreVersion !== null) {
            $rows .= "
                <tr>
                    <td style='padding: 10px; border-bottom: 1px solid #eee;'>Kern (Hengstverzeichnis)</td>
                    <td style='padding: 10px; border-bottom: 1px solid #eee; text-align: right; font-weight: bold;'>"
                        . htmlspecialchars($coreVersion) . "</td>
                </tr>
            ";
        }
        foreach ($newAddons as $addon) {
            $rows .= "
                <tr>
                    <td style='padding: 10px; border-bottom: 1px solid #eee;'>Addon <code>"
                        . htmlspecialchars($addon['slug']) . "</code></td>
                    <td style='padding: 10px; border-bottom: 1px solid #eee; text-align: right; font-weight: bold;'>"
                        . htmlspecialchars($addon['version']) . "</td>
                </tr>
            ";
        }

        // Der Hinweis nennt das konkrete Ergebnis, nicht die Bedingung (#364).
        //
        // Bis v0.8.0-beta.1 stand hier "sofern die Version in den gewählten
        // Rahmen fällt" - eine Bedingung, die der Leser nicht auflösen kann.
        // Wer eine Mail über eine neue Version bekam und "automatische
        // Installation ist aktiviert" las, wartete auf ein Update, das nie
        // kam: Der nächtliche Lauf überspringt eine Version außerhalb der
        // Reichweite bewusst stumm. Jetzt steht in der Mail, was tatsächlich
        // geschehen wird.
        if (!$autoInstallEnabled) {
            $hint = 'Die automatische Installation ist nicht aktiviert - das Update wird erst '
                . 'eingespielt, wenn Sie es im Admin-Bereich anstoßen.';
        } elseif ($coreWirdEingespielt === false) {
            $hint = '<strong>Diese Version wird NICHT automatisch eingespielt.</strong> Sie liegt '
                . 'außerhalb der eingestellten Reichweite - ein Sprung auf eine neue Linie kann '
                . 'Breaking Changes enthalten und gehört unter Aufsicht. Zum Einspielen entweder '
                . 'den Knopf auf der Update-Seite benutzen oder die Reichweite dort auf '
                . '„Jede neue Version" stellen.';
        } elseif ($coreWirdEingespielt === true) {
            $hint = 'Die automatische Installation ist aktiviert - diese Version wird beim nächsten '
                . 'täglichen Lauf eingespielt (mit vorherigem Pflicht-Backup).';
        } else {
            // Keine Kern-Version dabei (reine Addon-Meldung).
            $hint = 'Die automatische Installation ist aktiviert.';
        }

        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e0e0e0; border-radius: 8px;'>
                <h2 style='color: #2a52be;'>Neue Version verfügbar</h2>
                <p>Für <strong>{$siteName}</strong> steht Folgendes bereit:</p>
                <table style='width: 100%; border-collapse: collapse; margin: 20px 0;'>
                    {$rows}
                </table>
                <p>{$hint}</p>
                <p style='margin: 25px 0;'><a href='{$updatesUrl}' style='background: #2a52be; color: #fff; padding: 12px 24px; text-decoration: none; border-radius: 5px; font-weight: bold;'>Zur Update-Seite</a></p>
                <p style='color: #888; font-size: 0.85rem; margin-top: 20px;'>Diese Nachricht wird je Fund nur einmal versendet, nicht bei jeder Prüfung erneut.</p>
            </div>
        ";

        return $this->sendTyped('update_verfuegbar', $recipientEmail, $subject, $html);
    }

    /**
     * Ergebnis eines UNBEAUFSICHTIGTEN Update-Laufs (#290/#85). Anders als
     * bei einem manuell angestoßenen Update sitzt hier niemand davor - ohne
     * diese Nachricht fiele ein fehlgeschlagener nächtlicher Lauf erst beim
     * nächsten zufälligen Blick ins Audit-Log auf.
     *
     * @param array<int, string> $addonFailureReasons
     */
    public function sendAutoUpdateNotification(
        string $recipientEmail,
        bool $success,
        string $fromVersion,
        ?string $toVersion,
        ?string $errorMessage,
        array $addonFailureReasons = []
    ): bool {
        $siteName = $this->siteName();
        $updatesUrl = $this->getBaseUrl() . 'admin/updates';

        if ($success) {
            $subject = "✅ Automatisches Update auf {$toVersion} eingespielt - {$siteName}";
            $heading = "<h2 style='color: #1e7e34;'>Update erfolgreich eingespielt</h2>";
            $body = "<p><strong>{$siteName}</strong> wurde automatisch von Version <strong>"
                . htmlspecialchars($fromVersion) . "</strong> auf <strong>"
                . htmlspecialchars((string)$toVersion) . "</strong> aktualisiert. "
                . "Vor dem Einspielen wurde wie vorgeschrieben ein Backup ausgeführt.</p>";
        } else {
            $subject = "⚠️ Automatisches Update fehlgeschlagen - {$siteName}";
            $heading = "<h2 style='color: #dc3545;'>Automatisches Update fehlgeschlagen</h2>";
            $body = "<p>Der automatische Update-Lauf für <strong>{$siteName}</strong> (installiert: <strong>"
                . htmlspecialchars($fromVersion) . "</strong>) wurde abgebrochen:</p>"
                . "<div style='background: #f8f9fa; padding: 15px; border-radius: 6px; white-space: pre-wrap;'>"
                . htmlspecialchars((string)$errorMessage) . "</div>"
                . "<p>Die Installation läuft unverändert weiter. Bitte prüfen Sie die Ursache - "
                . "solange sie besteht, wird jeder weitere Lauf ebenfalls scheitern.</p>";
        }

        $addonHint = '';
        if ($addonFailureReasons !== []) {
            $items = '';
            foreach ($addonFailureReasons as $reason) {
                $items .= '<li>' . htmlspecialchars($reason) . '</li>';
            }
            $addonHint = "<p><strong>Addons konnten nicht vollständig mitgezogen werden:</strong></p><ul>{$items}</ul>";
        }

        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e0e0e0; border-radius: 8px;'>
                {$heading}
                {$body}
                {$addonHint}
                <p style='margin: 25px 0;'><a href='{$updatesUrl}'>Update-Seite öffnen</a></p>
            </div>
        ";

        return $this->sendTyped('auto_update', $recipientEmail, $subject, $html);
    }

    /**
     * Das automatische Update wurde wegen unverträglicher Addons
     * ZURÜCKGESTELLT (#362) - kein Fehlschlag.
     *
     * WARUM EINE EIGENE NACHRICHT. Der naheliegende Weg wäre gewesen, die
     * Fehlschlag-Variante oben mitzubenutzen. Sie ist aber falsch beschriftet:
     * Es ist nichts fehlgeschlagen. Ein "❌ Automatisches Update
     * fehlgeschlagen" im Postfach lässt einen Betreiber nach einem Defekt
     * suchen, den es nicht gibt - und wer zweimal umsonst gesucht hat, sieht
     * beim dritten Mal nicht mehr hin.
     *
     * WAS DRINSTEHEN MUSS. Nicht nur, DASS zurückgestellt wurde, sondern was
     * zu tun ist. Eine Meldung, die eine Sperre beschreibt, ohne den Ausweg zu
     * nennen, erzeugt genau den Zustand, den sie verhindern soll: Die Instanz
     * aktualisiert sich nicht mehr, und niemand weiß, wie er das ändert.
     * Deshalb stehen alle drei Wege da - aktualisieren, deaktivieren,
     * entfernen -, mit dem, was sie jeweils kosten.
     *
     * @param array<int, string> $blockingAddons Gründe je Addon, wie von
     *                                           UpdateService::addonsBlockingAutoInstall()
     */
    public function sendAutoUpdateBlockedNotification(
        string $recipientEmail,
        string $fromVersion,
        string $toVersion,
        array $blockingAddons
    ): bool {
        $siteName = $this->siteName();
        $updatesUrl = $this->getBaseUrl() . 'admin/updates';
        $storeUrl = $this->getBaseUrl() . 'admin/plugins/store';
        $pluginsUrl = $this->getBaseUrl() . 'admin/plugins';
        $anzahl = count($blockingAddons);

        $subject = "⏸️ Automatisches Update auf {$toVersion} zurückgestellt - {$siteName}";

        $items = '';
        foreach ($blockingAddons as $reason) {
            $items .= '<li>' . htmlspecialchars($reason) . '</li>';
        }

        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e0e0e0; border-radius: 8px;'>
                <h2 style='color: #856404;'>Update zurückgestellt - es wartet auf Sie</h2>

                <p>Für <strong>" . htmlspecialchars($siteName) . "</strong> steht Version
                <strong>" . htmlspecialchars($toVersion) . "</strong> bereit (installiert:
                <strong>" . htmlspecialchars($fromVersion) . "</strong>). Sie wurde
                <strong>nicht</strong> eingespielt, weil sie {$anzahl} aktive(s) Addon(s)
                deaktivieren würde.</p>

                <p><strong>Es ist nichts kaputt.</strong> Die Installation läuft unverändert
                weiter, samt allen Addons. Das Update wartet, bis Sie entschieden haben.</p>

                <p><strong>Betroffen sind:</strong></p>
                <ul>{$items}</ul>

                <h3 style='margin-top: 25px;'>Was Sie tun können</h3>
                <ol style='line-height: 1.6;'>
                    <li>
                        <strong>Addon aktualisieren</strong> — der übliche Weg. Sehen Sie im
                        <a href='{$storeUrl}'>Addon-Store</a> nach, ob es eine Fassung für die
                        neue Kern-Version gibt. Danach läuft das automatische Update beim
                        nächsten Lauf von selbst durch.
                    </li>
                    <li>
                        <strong>Addon deaktivieren</strong> — wenn Sie es nicht mehr brauchen
                        oder eine neue Fassung noch nicht vorliegt. Unter
                        <a href='{$pluginsUrl}'>Addons verwalten</a>. Die Daten des Addons
                        bleiben dabei vollständig erhalten; ein späteres Aktivieren stellt
                        alles wieder her.
                    </li>
                    <li>
                        <strong>Addon entfernen</strong> — wenn es endgültig weg soll. Ebenfalls
                        unter <a href='{$pluginsUrl}'>Addons verwalten</a>; dort werden Sie
                        gefragt, ob die Daten des Addons mitgelöscht werden sollen, und Ihnen
                        wird vorher angezeigt, wie viele Datensätze und Dateien das wären.
                    </li>
                    <li>
                        <strong>Trotzdem jetzt aktualisieren</strong> — wenn Sie den Ausfall der
                        Addons bewusst in Kauf nehmen. Auf der
                        <a href='{$updatesUrl}'>Update-Seite</a> steht der Knopf bereit; die
                        betroffenen Addons werden dort noch einmal namentlich genannt. Sie
                        werden dabei nicht gelöscht, sondern nur unsichtbar, bis eine passende
                        Fassung installiert ist.
                    </li>
                </ol>

                <p style='color: #6c757d; font-size: 0.9em; margin-top: 25px;'>
                    Diese Nachricht kommt <strong>einmal je Version</strong>. Solange Sie nichts
                    unternehmen, bleibt es bei dieser einen Mail - die Instanz aktualisiert sich
                    dann allerdings auch nicht weiter.
                </p>
            </div>
        ";

        return $this->sendTyped('auto_update_blockiert', $recipientEmail, $subject, $html);
    }

    /**
     * Periodischer E-Mail-Digest an Admins/Editoren (#52, siehe
     * App\Service\DigestService): fasst Ereignisse zusammen, für die es
     * keine sofortige Benachrichtigung gibt (offene Blutlinien-Match-
     * Vorschläge, bald ablaufende Papierkorb-Fristen).
     */
    /**
     * @param array<int, array{id: int, username: string, due_at: string}> $pendingDeactivations
     *        Konten, die in Kuerze wegen fehlendem zweiten Faktor UND fehlender
     *        E-Mail deaktiviert werden (#358). Vorgabewerte, damit vorhandene
     *        Aufrufer nicht brechen.
     */
    /**
     * Bestaetigungslink an die NEUE Adresse (#357). Bis er angeklickt ist,
     * gilt weiterhin die alte - eine unbestaetigte Adresse darf den
     * Passwort-Reset-Weg nicht uebernehmen.
     */
    public function sendProfileEmailChangeConfirmation(string $newEmail, string $token): bool {
        $siteName = $this->siteName();
        $basis = $this->trustedBase('Bestätigung der neuen E-Mail-Adresse');
        if ($basis === null) {
            return false;
        }
        $link = $basis . 'profil/email/bestaetigen?token=' . urlencode($token);

        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px;'>
                <h2>E-Mail-Adresse bestätigen</h2>
                <p>Für Ihr Konto bei {$siteName} wurde diese Adresse als neue E-Mail-Adresse hinterlegt.
                   Sie gilt erst, wenn Sie sie hier bestätigen:</p>
                <p><a href='{$link}' style='display:inline-block;padding:10px 18px;background:#2a52be;color:#fff;text-decoration:none;border-radius:4px;'>Adresse bestätigen</a></p>
                <p style='color:#666;font-size:0.9rem;'>Der Link gilt 48 Stunden. Haben Sie das nicht veranlasst,
                   ignorieren Sie diese Nachricht &ndash; ohne Bestätigung ändert sich nichts.</p>
            </div>
        ";

        return $this->sendTyped('adressaenderung_bestaetigung', $newEmail, "E-Mail-Adresse bestätigen - {$siteName}", $html);
    }

    /**
     * Hinweis an die BISHERIGE Adresse (#357).
     *
     * Der eigentliche Schutz gegen eine stille Kontouebernahme: Wer eine
     * fremde Sitzung uebernimmt und die Adresse umtraegt, kann diese Nachricht
     * nicht verhindern - der rechtmaessige Eigentuemer erfaehrt davon, solange
     * die alte Adresse noch gilt.
     */
    public function sendProfileEmailChangeNotice(string $currentEmail, string $newEmail): bool {
        $siteName = $this->siteName();
        $neu = htmlspecialchars($newEmail, ENT_QUOTES, 'UTF-8');

        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px;'>
                <h2>Änderung Ihrer E-Mail-Adresse angefordert</h2>
                <p>Für Ihr Konto bei {$siteName} wurde beantragt, die E-Mail-Adresse auf <strong>{$neu}</strong> zu ändern.</p>
                <p>Solange die neue Adresse nicht bestätigt ist, bleibt diese hier gültig.</p>
                <p style='color:#a00;'><strong>Waren Sie das nicht?</strong> Dann hat jemand Zugriff auf Ihr Konto.
                   Ändern Sie sofort Ihr Passwort &ndash; das bricht den Antrag ab, und der Bestätigungslink wird
                   wertlos. Alternativ lässt er sich unter „Mein Profil“ &rarr; E-Mail-Adresse abbrechen.
                   Melden Sie sich danach beim Verwaltungsteam.</p>
            </div>
        ";

        return $this->sendTyped('adressaenderung_hinweis', $currentEmail, "Änderung Ihrer E-Mail-Adresse - {$siteName}", $html);
    }

    /**
     * Hinweis nach einer sicherheitsrelevanten Kontoänderung (Audit M15, M17,
     * N60) - Passkey hinzugefügt, Mailcode ausgeschaltet, Adresse geändert,
     * 2FA durch die Verwaltung zurückgesetzt.
     *
     * Titel und Text werden hier maskiert: Sie enthalten Werte, die der
     * Benutzer selbst gesetzt hat (Bezeichnung des Passkeys, neue Adresse).
     * Bewusst ohne Link - eine Mail, die zum Klicken einlädt, ist die Vorlage
     * für die Phishing-Nachricht, die genau diesen Hinweis nachahmt.
     */
    public function sendKontoHinweis(string $email, string $titel, string $text): bool {
        $siteName = $this->siteName();
        $titelHtml = htmlspecialchars($titel, ENT_QUOTES, 'UTF-8');
        $textHtml = nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'));

        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px;'>
                <h2>{$titelHtml}</h2>
                <p>{$textHtml}</p>
                <p style='color:#a00;'><strong>Waren Sie das nicht?</strong> Dann hat jemand Zugriff auf Ihr Konto.
                   Ändern Sie sofort Ihr Passwort und melden Sie sich beim Verwaltungsteam.</p>
            </div>
        ";

        $klartext = "{$titel}\n\n{$text}\n\n"
                  . "Waren Sie das nicht? Dann hat jemand Zugriff auf Ihr Konto. "
                  . "Ändern Sie sofort Ihr Passwort und melden Sie sich beim Verwaltungsteam.";

        return $this->sendTyped('konto_hinweis', $email, "{$titel} - {$siteName}", $html, $klartext);
    }

    /**
     * Einmalcode fuer den zweiten Faktor (#354).
     *
     * Bewusst karg: kein Link, kein Knopf, nichts zum Anklicken. Eine Mail,
     * die zum Klicken einlaedt, ist die Vorlage fuer die Phishing-Nachricht,
     * die genau diesen Code abfragt. Hier steht nur der Code, seine
     * Gueltigkeit und der Hinweis, was zu tun ist, wenn man ihn nicht
     * angefordert hat.
     */
    public function sendSecondFactorCode(string $userEmail, string $code, int $gueltigMinuten): bool {
        $siteName = $this->siteName();
        $sicher = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');

        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px;'>
                <h2>Ihr Anmeldecode</h2>
                <p>Code fuer die Anmeldung bei {$siteName}:</p>
                <p style='font-size:2rem;letter-spacing:0.35rem;font-weight:bold;margin:1.5rem 0;'>{$sicher}</p>
                <p>Er gilt {$gueltigMinuten} Minuten und nur ein einziges Mal.</p>
                <p style='color:#a00;'><strong>Haben Sie sich nicht angemeldet?</strong> Dann kennt jemand Ihr
                   Passwort. Aendern Sie es und melden Sie sich beim Verwaltungsteam. Geben Sie diesen Code
                   niemandem &ndash; niemand aus dem Verwaltungsteam wird Sie danach fragen.</p>
            </div>
        ";

        $text = "Ihr Anmeldecode fuer {$siteName}: {$code}\n"
              . "Gueltig {$gueltigMinuten} Minuten, einmalig verwendbar.\n"
              . "Haben Sie sich nicht angemeldet? Dann kennt jemand Ihr Passwort - bitte aendern Sie es.";

        return $this->sendTyped('anmeldecode', $userEmail, "Anmeldecode {$code} - {$siteName}", $html, $text);
    }

    public function sendAdminDigest(
        string $recipientEmail,
        int $matchSuggestionCount,
        int $expiringTrashCount,
        array $pendingDeactivations = []
    ): bool {
        $siteName = $this->siteName();
        $matchesUrl = $this->getBaseUrl() . 'admin/matches';
        $trashUrl = $this->getBaseUrl() . 'admin/trash';

        $subject = "📋 Digest: Offene Aufgaben - {$siteName}";

        $items = '';
        if ($matchSuggestionCount > 0) {
            $items .= "
                <tr>
                    <td style='padding: 10px; border-bottom: 1px solid #eee;'>🔗 Offene Blutlinien-Match-Vorschläge</td>
                    <td style='padding: 10px; border-bottom: 1px solid #eee; text-align: right; font-weight: bold;'>{$matchSuggestionCount}</td>
                    <td style='padding: 10px; border-bottom: 1px solid #eee; text-align: right;'><a href='{$matchesUrl}'>Ansehen</a></td>
                </tr>
            ";
        }
        if ($expiringTrashCount > 0) {
            $items .= "
                <tr>
                    <td style='padding: 10px; border-bottom: 1px solid #eee;'>🗑️ Papierkorb-Einträge nahe der 30-Tage-Frist</td>
                    <td style='padding: 10px; border-bottom: 1px solid #eee; text-align: right; font-weight: bold;'>{$expiringTrashCount}</td>
                    <td style='padding: 10px; border-bottom: 1px solid #eee; text-align: right;'><a href='{$trashUrl}'>Ansehen</a></td>
                </tr>
            ";
        }

        if ($pendingDeactivations !== []) {
            // Die Vorwarnung geht an das Verwaltungsteam, nicht an die
            // Betroffenen: Diese Konten haben definitionsgemaess keine
            // E-Mail-Adresse, ihre Eigentuemer sind ueber dieses System gar
            // nicht erreichbar (#358).
            $usersUrl = $this->getBaseUrl() . 'admin/users';
            $anzahl = count($pendingDeactivations);
            $namen = array_map(
                static fn(array $k): string => htmlspecialchars((string)$k['username'], ENT_QUOTES, 'UTF-8')
                    . ' (' . htmlspecialchars((string)$k['due_at'], ENT_QUOTES, 'UTF-8') . ')',
                array_slice($pendingDeactivations, 0, 20)
            );
            $liste = implode(', ', $namen);
            if ($anzahl > 20) {
                $liste .= ' … und ' . ($anzahl - 20) . ' weitere';
            }

            $items .= "
                <tr>
                    <td style='padding: 10px; border-bottom: 1px solid #eee;'>⛔ Konten ohne zweiten Faktor und ohne E-Mail, bald f&auml;llig zur Deaktivierung<br><span style='color:#666; font-size: 0.85rem;'>{$liste}</span></td>
                    <td style='padding: 10px; border-bottom: 1px solid #eee; text-align: right; font-weight: bold;'>{$anzahl}</td>
                    <td style='padding: 10px; border-bottom: 1px solid #eee; text-align: right;'><a href='{$usersUrl}'>Ansehen</a></td>
                </tr>
            ";
        }

        $html = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e0e0e0; border-radius: 8px;'>
                <h2 style='color: #2a52be;'>Offene Aufgaben bei {$siteName}</h2>
                <p>Dieser periodische Digest fasst Ereignisse zusammen, die aktuell auf Ihre Prüfung warten:</p>
                <table style='width: 100%; border-collapse: collapse; margin: 20px 0;'>
                    {$items}
                </table>
                <p style='color: #888; font-size: 0.85rem; margin-top: 20px;'>Sie erhalten diesen Digest, weil Sie als Admin oder Editor bei {$siteName} registriert sind. Der Digest wird nur versendet, wenn es tatsächlich etwas zu berichten gibt.</p>
            </div>
        ";

        return $this->sendTyped('admin_digest', $recipientEmail, $subject, $html);
    }
}
