<?php
// src/Service/GemeinsameEinstellungen.php

namespace App\Service;

use App\Database;
use PDO;

/**
 * Einstellungen, die config/config.php schon beim Start braucht und die für
 * alle Exemplare der Anwendung gelten: `trusted_proxies`, `tracking_domains`.
 *
 * Sie lagen in config/db_config.php. Diese Datei gehört zu EINEM Exemplar und
 * ist im Container nach einem neuen Image weg. Jetzt stehen sie in `settings`.
 *
 * Rangfolge je Wert:
 *   1. Umgebungsvariable - gewinnt immer, auch leer. Die Datenbank wird für
 *      diesen Wert dann gar nicht gefragt.
 *   2. Zeile in `settings`, auch eine leere.
 *   3. Fehlt die Zeile: der Altwert aus config/db_config.php. Er wird dabei
 *      einmalig in `settings` übernommen und danach nicht mehr beachtet.
 *
 * SICHERHEIT: `trusted_proxies` entscheidet, wessen X-Forwarded-For geglaubt
 * wird. Ist die Datenbank nicht lesbar, sind beide Werte leer, es wird also
 * KEINEM Proxy geglaubt. Bewusst kein Rückfall auf die Datei: Dort kann ein
 * Proxy stehen, dem in der Datenbank das Vertrauen längst entzogen wurde.
 */
final class GemeinsameEinstellungen {

    /** Schlüssel in `settings` und db_config.php => Umgebungsvariable */
    private const WERTE = [
        'trusted_proxies' => 'TRUSTED_PROXIES',
        'tracking_domains' => 'TRACKING_DOMAINS',
    ];

    private function __construct() {}

    /**
     * @param array<string, mixed> $datei Inhalt von config/db_config.php
     * @param bool $datenbankFragen false: nur Umgebungsvariablen (siehe config/config.php)
     * @param (callable(): PDO)|null $verbindung Nur für Tests
     * @return array{trusted_proxies: string, tracking_domains: string}
     */
    public static function laden(array $datei, bool $datenbankFragen, ?callable $verbindung = null): array {
        $werte = [];
        $offen = [];
        foreach (self::WERTE as $schluessel => $variable) {
            $umgebung = getenv($variable);
            $werte[$schluessel] = $umgebung === false ? '' : $umgebung;
            if ($umgebung === false) {
                $offen[] = $schluessel;
            }
        }
        if ($offen === [] || !$datenbankFragen) {
            return $werte;
        }

        // Die Fehlerbehandlung (App\Service\ErrorHandler) steht hier noch nicht:
        // Eine Warnung des Treibers nennt den Datenbankhost und ginge sonst an
        // den Besucher, vor den ersten Kopfzeilen.
        $anzeige = ini_set('display_errors', '0');
        try {
            $db = $verbindung !== null ? $verbindung() : Database::vorabVerbindung();
            return array_merge($werte, self::ausDatenbank($db, $offen, $datei));
        } catch (\Throwable $e) {
            error_log('Trusted Proxies und Tracking-Domains nicht lesbar, es wird keinem Proxy vertraut: ' . $e->getMessage());
            return $werte;
        } finally {
            ini_set('display_errors', (string)$anzeige);
        }
    }

    /**
     * @param list<string> $schluessel
     * @param array<string, mixed> $datei
     * @return array<string, string>
     */
    private static function ausDatenbank(PDO $db, array $schluessel, array $datei): array {
        $gespeichert = self::lesen($db, $schluessel);

        $uebernommen = false;
        foreach (array_diff($schluessel, array_keys($gespeichert)) as $fehlt) {
            $altwert = $datei[$fehlt] ?? '';
            if (!is_string($altwert) || trim($altwert) === '') {
                continue;
            }
            try {
                $db->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)')->execute([$fehlt, $altwert]);
                error_log("Einstellung {$fehlt} aus config/db_config.php in die Datenbank übernommen.");
            } catch (\PDOException $e) {
                // 23000: Ein anderes Exemplar war schneller - dessen Wert gilt.
                if ((string)$e->getCode() !== '23000') {
                    throw $e;
                }
            }
            $uebernommen = true;
        }

        return $uebernommen ? self::lesen($db, $schluessel) : $gespeichert;
    }

    /**
     * @param list<string> $schluessel
     * @return array<string, string>
     */
    private static function lesen(PDO $db, array $schluessel): array {
        $platzhalter = implode(',', array_fill(0, count($schluessel), '?'));
        $stmt = $db->prepare("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ({$platzhalter})");
        $stmt->execute($schluessel);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}
