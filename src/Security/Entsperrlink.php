<?php
// src/Security/Entsperrlink.php

namespace App\Security;

use App\Database;
use App\Service\Mailer;

/**
 * Entsperrlink der kontoweiten Anmeldebremse (Audit T23).
 *
 * Nach gehäuften Fehlversuchen gegen ein Konto verlangte die Anmeldung nur
 * eine Rechenaufgabe, und die löst ein Skript. Konten mit bestätigter Adresse
 * brauchen dann stattdessen einen Link aus einer Mail: Ein Skript hat das
 * Postfach nicht, der Inhaber schon - ausgesperrt wird er damit nie.
 *
 * DER LINK IST NUR EINE FREIGABE, KEIN ZUGANG. Er merkt sich in der Sitzung
 * des Browsers, dass die Bremse für dieses Konto hier nicht gilt. Passwort,
 * zweiter Faktor und der Zähler je Konto und Adresse bleiben.
 *
 * OHNE TABELLE. Das Token ist signiert (HMAC mit dem APP_KEY) über Konto,
 * Ablauf, session_version und Adresse: Ein Passwort- oder Adresswechsel
 * entwertet es von selbst. Mehrfach verwendbar ist es mit Absicht, denn
 * Mailscanner öffnen Links vor dem Empfänger.
 *
 * KEINE AUSSPERRUNG. Verschickt werden höchstens MAIL_MAX Mails je MAIL_FENSTER.
 * Der Link gilt genauso lange - solange keine neue Mail kommt, ist also immer
 * noch eine frühere gültig.
 */
final class Entsperrlink {

    /** Zählertyp der Mails (höchstens 20 Zeichen, RateLimiter::MAX_TYPE_LENGTH). */
    public const MAIL_TYP = 'login_entsperrmail';
    public const MAIL_MAX = 3;
    public const MAIL_FENSTER = 86400;

    /** Gültigkeit des Links - nie kürzer als MAIL_FENSTER, siehe oben. */
    public const LINK_SEKUNDEN = self::MAIL_FENSTER;

    /** So lange gilt die Freigabe in der Sitzung nach dem Öffnen des Links. */
    public const FREIGABE_SEKUNDEN = 3600;

    /**
     * Sitzungsschlüssel der Freigabe. Bewusst nicht unter den
     * identitätsgebundenen Schlüsseln von LoginSession: Er gehört zu einer
     * Anmeldung, die noch bevorsteht, und nennt sein Konto selbst.
     */
    private const SITZUNG = 'login_freigabe';

    private function __construct() {}

    /**
     * Kann diese Installation Entsperrlinks verschicken? Ohne Mailversand,
     * feste Stamm-URL oder APP_KEY bleibt es für alle bei der Rechenaufgabe.
     *
     * @param array<string, mixed> $settings
     */
    public static function moeglich(array $settings): bool {
        return self::schluessel() !== ''
            && Mailer::isDeliverable($settings)
            && BaseUrl::forLinks($settings['base_url'] ?? null) !== null;
    }

    /**
     * Braucht dieses Konto jetzt den Link? Verschickt ihn bei Bedarf.
     *
     * false heißt: Die gelöste Rechenaufgabe genügt - keine bestätigte
     * Adresse, kein Mailversand eingerichtet, oder der Versand ist gerade
     * gescheitert. Ein Link, der nie ankommt, wäre eine Aussperrung.
     *
     * @param array<string, mixed> $konto Zeile aus users mit id, email,
     *        session_version und email_verification_token
     * @param array<string, mixed> $settings
     */
    public static function verlangen(array $konto, array $settings): bool {
        $adresse = trim((string)($konto['email'] ?? ''));
        if ($adresse === '' || !empty($konto['email_verification_token']) || !self::moeglich($settings)) {
            return false;
        }

        $buchung = RateLimiter::reserveAttempt(
            self::mailSchluessel($konto),
            self::MAIL_TYP,
            self::MAIL_MAX,
            self::MAIL_FENSTER
        );
        if ($buchung === null) {
            // Genug Mails verschickt, deren Links noch gelten.
            return true;
        }

        try {
            $versandt = (new Mailer())->sendEntsperrlink(
                $adresse,
                self::token($konto, time() + self::LINK_SEKUNDEN),
                intdiv(self::LINK_SEKUNDEN, 3600)
            );
        } catch (\Throwable $e) {
            error_log('Entsperrlink nicht verschickt: ' . $e->getMessage());
            $versandt = false;
        }
        if (!$versandt) {
            RateLimiter::releaseAttempt($buchung);
        }
        return $versandt;
    }

    /**
     * Zähler je Konto UND Stand: Nach einem Passwort- oder Adresswechsel sind
     * die alten Links wertlos, dann muss sofort ein neuer möglich sein.
     *
     * @param array<string, mixed> $konto
     */
    public static function mailSchluessel(array $konto): string {
        return 'uid:' . (int)$konto['id'] . '|' . substr(hash('sha256', self::stand($konto)), 0, 16);
    }

    /** @param array<string, mixed> $konto */
    public static function token(array $konto, int $ablauf, ?string $schluessel = null): string {
        $id = (int)$konto['id'];
        return "{$id}-{$ablauf}-" . self::signatur($id, $ablauf, self::stand($konto), $schluessel ?? self::schluessel());
    }

    /**
     * Das Konto zu einem gültigen Token, sonst null.
     *
     * @return array{id: int, session_version: int}|null
     */
    public static function konto(string $token): ?array {
        if (self::schluessel() === '' || preg_match('/^(\d{1,10})-(\d{1,12})-([0-9a-f]{64})$/D', $token, $t) !== 1) {
            return null;
        }
        $ablauf = (int)$t[2];
        if ($ablauf < time()) {
            return null;
        }

        $stmt = Database::getInstance()->prepare(
            'SELECT id, email, session_version FROM users
             WHERE id = ? AND deleted_at IS NULL AND deactivated_at IS NULL'
        );
        $stmt->execute([(int)$t[1]]);
        $konto = $stmt->fetch();
        if (!is_array($konto)
            || !hash_equals(self::signatur((int)$konto['id'], $ablauf, self::stand($konto), self::schluessel()), $t[3])) {
            return null;
        }
        return ['id' => (int)$konto['id'], 'session_version' => (int)$konto['session_version']];
    }

    /** Merkt sich die Freigabe für diesen Browser. */
    public static function freigeben(int $userId, int $sessionVersion): void {
        $_SESSION[self::SITZUNG] = [
            'konto' => $userId,
            'stand' => $sessionVersion,
            'bis' => time() + self::FREIGABE_SEKUNDEN,
        ];
    }

    /**
     * Ist dieses Konto in diesem Browser freigegeben?
     *
     * @param array<string, mixed> $konto
     */
    public static function freigegeben(array $konto): bool {
        $freigabe = $_SESSION[self::SITZUNG] ?? null;
        return is_array($freigabe)
            && ($freigabe['konto'] ?? null) === (int)$konto['id']
            && ($freigabe['stand'] ?? null) === (int)$konto['session_version']
            && (int)($freigabe['bis'] ?? 0) >= time();
    }

    /** @param array<string, mixed> $konto */
    private static function stand(array $konto): string {
        return (int)$konto['session_version'] . '|' . mb_strtolower(trim((string)$konto['email']), 'UTF-8');
    }

    private static function signatur(int $id, int $ablauf, string $stand, string $schluessel): string {
        // Vorangestellter Zweck: Der APP_KEY signiert auch anderes.
        return hash_hmac('sha256', "entsperrlink|{$id}|{$ablauf}|{$stand}", $schluessel);
    }

    private static function schluessel(): string {
        return defined('APP_KEY') ? (string)constant('APP_KEY') : '';
    }
}
